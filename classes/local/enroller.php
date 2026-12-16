<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_notifystudents\local;

/**
 * Enrolling students from the course page: reading a pasted list of emails, matching it to
 * existing accounts, and enrolling them with the course's manual enrolment.
 *
 * Only existing accounts are used, matched by email alone (case-insensitive). Nothing here
 * creates accounts.
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class enroller {
    /** Most emails in one paste. */
    const MAX_EMAILS = 100;

    /** Groups of the preview, in the order they are shown. */
    const GROUPS = ['ready', 'suspended', 'enrolled', 'notfound', 'ambiguous', 'accountsuspended', 'invalid', 'duplicate'];

    /**
     * Pull the emails out of pasted text: one per line or separated by commas, semicolons or
     * spaces, also "Name <email>" as copied from a mail client and "mailto:" links. Words
     * without an @ are ignored.
     *
     * @param string $text The pasted text.
     * @return array [emails (lower case, unique, in order), invalid entries, duplicate emails]
     */
    public static function parse(string $text): array {
        $emails = $invalid = $duplicates = [];
        foreach (preg_split('/[\s,;<>"\'()\[\]]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) as $token) {
            if (strpos($token, '@') === false) {
                continue;
            }
            $email = \core_text::strtolower(trim(preg_replace('/^mailto:/i', '', $token), '.:'));
            if (!validate_email($email)) {
                $invalid[] = $token;
            } else if (isset($emails[$email])) {
                $duplicates[$email] = $email;
            } else {
                $emails[$email] = $email;
            }
        }
        return [array_values($emails), array_values(array_unique($invalid)), array_values($duplicates)];
    }

    /**
     * Sort pasted emails into the preview groups.
     *
     * - ready: an account, not enrolled: will be enrolled.
     * - suspended: enrolled, but every enrolment is suspended, ended or disabled: will be
     *   enrolled again (an active manual enrolment).
     * - enrolled: already enrolled and active: only notified, if not yet.
     * - notfound: no account with this email.
     * - ambiguous: more than one account with this email: skipped.
     * - accountsuspended: the account is suspended: skipped.
     * - invalid, duplicate: from parse().
     *
     * @param \stdClass $course The course.
     * @param string $text The pasted text.
     * @return array group => list of entries; each entry has email and, when found, user.
     */
    public static function preview(\stdClass $course, string $text): array {
        global $DB, $CFG;

        [$emails, $invalid, $duplicates] = self::parse($text);
        $groups = array_fill_keys(self::GROUPS, []);
        foreach ($invalid as $entry) {
            $groups['invalid'][] = (object) ['email' => $entry];
        }
        foreach ($duplicates as $email) {
            $groups['duplicate'][] = (object) ['email' => $email];
        }
        if (!$emails) {
            return $groups;
        }

        [$insql, $params] = $DB->get_in_or_equal($emails, SQL_PARAMS_NAMED);
        $fields = \core_user\fields::for_name()->get_sql('', false, '', '', false)->selects;
        $users = $DB->get_records_sql("SELECT id, email, suspended, auth $fields
                                         FROM {user}
                                        WHERE LOWER(email) $insql AND deleted = 0 AND id <> :guest",
            $params + ['guest' => $CFG->siteguest]);
        $byemail = [];
        foreach ($users as $user) {
            $byemail[\core_text::strtolower($user->email)][] = $user;
        }

        $states = $users ? self::enrolment_states($course, array_keys($users)) : [];
        foreach ($emails as $email) {
            $matches = $byemail[$email] ?? [];
            $entry = (object) ['email' => $email, 'user' => $matches ? reset($matches) : null];
            if (!$matches) {
                $group = 'notfound';
            } else if (count($matches) > 1) {
                $group = 'ambiguous';
            } else if ($entry->user->suspended || $entry->user->auth === 'nologin') {
                $group = 'accountsuspended';
            } else {
                $group = $states[$entry->user->id] ?? 'ready';
            }
            $groups[$group][] = $entry;
        }
        return $groups;
    }

    /**
     * Each user's enrolment in the course: enrolled (active now or later) or suspended (only
     * suspended, ended or disabled enrolments). Users with no enrolment are left out.
     *
     * @param \stdClass $course The course.
     * @param int[] $userids The users.
     * @return array userid => enrolled|suspended
     */
    protected static function enrolment_states(\stdClass $course, array $userids): array {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $rows = $DB->get_records_sql("SELECT ue.id, ue.userid, ue.status, ue.timeend, e.status AS enrolstatus
                                        FROM {user_enrolments} ue
                                        JOIN {enrol} e ON e.id = ue.enrolid AND e.courseid = :courseid
                                       WHERE ue.userid $insql", $params + ['courseid' => $course->id]);
        $now = time();
        $states = [];
        foreach ($rows as $row) {
            $active = (int) $row->status === ENROL_USER_ACTIVE && (int) $row->enrolstatus === ENROL_INSTANCE_ENABLED
                && (!$row->timeend || $row->timeend > $now);
            if ($active) {
                $states[$row->userid] = 'enrolled';
            } else if (!isset($states[$row->userid])) {
                $states[$row->userid] = 'suspended';
            }
        }
        return $states;
    }

    /**
     * Enrol users with the manual enrolment, active from now, and with the role. A user who
     * already has a manual enrolment gets it made active again.
     *
     * @param \stdClass $instance The manual enrolment instance.
     * @param int[] $userids The users.
     * @param int $roleid The role.
     * @return void
     */
    public static function enrol(\stdClass $instance, array $userids, int $roleid): void {
        $manual = enrol_get_plugin('manual');
        foreach ($userids as $userid) {
            $manual->enrol_user($instance, $userid, $roleid, 0, 0, ENROL_USER_ACTIVE);
        }
    }
}
