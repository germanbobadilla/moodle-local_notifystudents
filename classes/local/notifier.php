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
 * Finds a course's recipients and sends them the "your course starts soon" notification.
 *
 * Recipients are users with one of the "Student roles" in the course whose enrolment is not
 * suspended and has not ended. Each is either:
 *  - active: at least one enrolment is current (started, and its enrolment method is enabled);
 *  - not current: enrolled, but the enrolment starts in the future or its method is disabled.
 *
 * Email goes out with email_to_user(). Push goes through the Message API (web notification and
 * mobile app), with email turned off for that provider so nobody gets two emails.
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notifier {
    /** @var int Failed attempts on a channel after which the scheduled task stops retrying a student. */
    const MAX_AUTO_ATTEMPTS = 3;

    /** @var int Seconds to wait for another send of the same course to finish. */
    const LOCK_TIMEOUT = 10;

    /** @var string Placeholders, in the order they are documented. */
    const PLACEHOLDERS = [
        'firstname', 'lastname', 'fullname', 'email',
        'coursename', 'courseshortname', 'courseurl', 'startdate', 'enddate', 'daysuntilstart',
        'teachers', 'sitename', 'siteurl',
    ];

    /**
     * The course's recipients, keyed by user id.
     *
     * Each entry has: user (full user record), current (bool), activatable (enrolment rows
     * that start in the future and can be made current).
     *
     * Accounts that cannot log in (suspended, or the "No login" authentication) are left out.
     *
     * @param \stdClass $course The course.
     * @param int[]|null $userids Only these users, whatever the recipient status setting; null for all.
     * @param bool $activating Not-current enrolments will be made current, so with "Active only"
     *     a student whose enrolment can be activated counts as active.
     * @return \stdClass[]
     */
    public static function get_recipients(\stdClass $course, ?array $userids = null, bool $activating = false): array {
        global $DB;

        $roleids = access::role_ids('studentroles');
        if (empty($roleids)) {
            return [];
        }
        $now = time();
        $context = \context_course::instance($course->id);
        [$rolesql, $params] = $DB->get_in_or_equal($roleids, SQL_PARAMS_NAMED, 'role');
        $params += [
            'courseid' => $course->id,
            'contextid' => $context->id,
            'active' => ENROL_USER_ACTIVE,
            'now' => $now,
            'nologin' => 'nologin',
        ];

        $sql = "SELECT ue.id, ue.userid, ue.timestart, ue.timeend, e.id AS enrolid, e.status AS enrolstatus
                  FROM {user_enrolments} ue
                  JOIN {enrol} e ON e.id = ue.enrolid AND e.courseid = :courseid
                  JOIN {user} u ON u.id = ue.userid AND u.deleted = 0 AND u.suspended = 0 AND u.auth <> :nologin
                 WHERE ue.status = :active
                   AND (ue.timeend = 0 OR ue.timeend > :now)
                   AND EXISTS (SELECT 1
                                 FROM {role_assignments} ra
                                WHERE ra.userid = ue.userid
                                  AND ra.contextid = :contextid
                                  AND ra.roleid $rolesql)";
        if ($userids !== null) {
            if (!$userids) {
                return [];
            }
            [$usersql, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'uid');
            $sql .= " AND ue.userid $usersql";
            $params += $userparams;
        }
        $rows = $DB->get_records_sql($sql, $params);
        if (!$rows) {
            return [];
        }

        $byuser = [];
        foreach ($rows as $row) {
            $uid = (int) $row->userid;
            $byuser[$uid] = $byuser[$uid] ?? (object) ['current' => false, 'activatable' => []];
            $enabled = (int) $row->enrolstatus === ENROL_INSTANCE_ENABLED;
            if ($enabled && (int) $row->timestart <= $now) {
                $byuser[$uid]->current = true;
            } else if ($enabled) {
                $byuser[$uid]->activatable[] = $row;
            }
        }

        $status = get_config('local_notifystudents', 'recipientstatus') ?: 'both';
        $users = $DB->get_records_list('user', 'id', array_keys($byuser));
        $recipients = [];
        foreach ($byuser as $uid => $entry) {
            if (!isset($users[$uid])) {
                continue;
            }
            $active = $entry->current || ($activating && $entry->activatable);
            if ($userids === null && (($status === 'active' && !$active)
                    || ($status === 'notcurrent' && $entry->current))) {
                continue;
            }
            $entry->user = $users[$uid];
            $recipients[$uid] = $entry;
        }
        uasort($recipients, fn($a, $b) => strcasecmp(fullname($a->user), fullname($b->user)));
        return $recipients;
    }

    /**
     * Who has already been notified about the course's current start date, per channel.
     *
     * A student counts as notified on a channel once a successful send is logged for this
     * course, user and channel with the course's current start date. Moving the start date
     * makes everyone due again.
     *
     * @param \stdClass $course The course.
     * @return array userid => [channel => true]
     */
    public static function already_notified(\stdClass $course): array {
        global $DB;

        $rs = $DB->get_recordset_select('local_notifystudents_log',
            'courseid = :courseid AND startdate = :startdate AND success = 1 AND channel <> :none',
            ['courseid' => $course->id, 'startdate' => (int) $course->startdate, 'none' => 'none'],
            '', 'id, userid, channel');
        $notified = [];
        foreach ($rs as $row) {
            $notified[(int) $row->userid][$row->channel] = true;
        }
        $rs->close();
        return $notified;
    }

    /**
     * Students the scheduled task has given up on for the course's current start date: those
     * with MAX_AUTO_ATTEMPTS or more failed sends on a channel.
     *
     * @param \stdClass $course The course.
     * @return array userid => [channel => true]
     */
    public static function given_up(\stdClass $course): array {
        global $DB;

        $rows = $DB->get_recordset_sql("SELECT userid, channel, COUNT(1) AS attempts
                                          FROM {local_notifystudents_log}
                                         WHERE courseid = :courseid AND startdate = :startdate AND success = 0
                                      GROUP BY userid, channel",
            ['courseid' => $course->id, 'startdate' => (int) $course->startdate]);
        $givenup = [];
        foreach ($rows as $row) {
            if ((int) $row->attempts >= self::MAX_AUTO_ATTEMPTS) {
                $givenup[(int) $row->userid][$row->channel] = true;
            }
        }
        $rows->close();
        return $givenup;
    }

    /**
     * Send the notification to the recipients of a course.
     *
     * Unless $resend is true, a student is skipped on each channel they were already notified
     * on for this course and start date, whichever way it was sent (scheduled, Send now or by
     * category). So the three ways never duplicate each other: only one send per course runs at a
     * time, and each student's sends are logged as soon as they go out, so a send that stops
     * half way is picked up where it left off.
     *
     * The scheduled task (source auto) stops retrying a channel for a student after
     * MAX_AUTO_ATTEMPTS failures; sending by hand still tries.
     *
     * @param \stdClass $course The course.
     * @param bool $email Send email.
     * @param bool $push Send push (web and mobile notification).
     * @param bool $activate Make not-current enrolments current first.
     * @param string $source auto, course, category or enrol (for the log).
     * @param int $actorid Who triggered it; 0 = scheduled task.
     * @param bool $resend Also send to students already notified.
     * @param int[]|null $userids Only these students (just enrolled); null for all.
     * @return array Counts: recipients, email, push, skipped, failed, activated.
     * @throws \moodle_exception sendbusy, when another send of this course is still running.
     */
    public static function send_course(\stdClass $course, bool $email, bool $push, bool $activate,
            string $source, int $actorid, bool $resend = false, ?array $userids = null): array {
        $counts = ['recipients' => 0, 'email' => 0, 'push' => 0, 'skipped' => 0, 'failed' => 0, 'activated' => 0];
        if (!$email && !$push && !$activate) {
            $counts['recipients'] = count(self::get_recipients($course, $userids));
            return $counts;
        }

        // One send per course at a time, so two ways of sending cannot both pick the same
        // students as not yet notified.
        $factory = \core\lock\lock_config::get_lock_factory('local_notifystudents');
        $lock = $factory->get_lock('course_' . (int) $course->id, self::LOCK_TIMEOUT);
        if (!$lock) {
            throw new \moodle_exception('sendbusy', 'local_notifystudents');
        }
        try {
            return self::send_locked($course, $email, $push, $activate, $source, $actorid, $resend, $userids, $counts);
        } finally {
            $lock->release();
        }
    }

    /**
     * The body of send_course(), run while holding the course's lock.
     *
     * @param \stdClass $course The course.
     * @param bool $email Send email.
     * @param bool $push Send push.
     * @param bool $activate Make not-current enrolments current first.
     * @param string $source auto, course, category or enrol.
     * @param int $actorid Who triggered it; 0 = scheduled task.
     * @param bool $resend Also send to students already notified.
     * @param int[]|null $userids Only these students; null for all.
     * @param array $counts The counts, all zero.
     * @return array The counts.
     */
    protected static function send_locked(\stdClass $course, bool $email, bool $push, bool $activate,
            string $source, int $actorid, bool $resend, ?array $userids, array $counts): array {
        global $DB;

        $recipients = self::get_recipients($course, $userids, $activate);
        $counts['recipients'] = count($recipients);
        if (!$recipients) {
            return $counts;
        }

        $config = course_config::get((int) $course->id, (int) $course->category);
        // Read after taking the lock, so sends that just finished are seen.
        $notified = $resend ? [] : self::already_notified($course);
        $givenup = !$resend && $source === 'auto' ? self::given_up($course) : [];
        $teachers = self::teacher_names($course);
        $from = \core_user::get_noreply_user();
        $now = time();

        foreach ($recipients as $uid => $recipient) {
            $activated = 0;
            if ($activate && !$recipient->current && $recipient->activatable) {
                $activated = (int) self::activate($recipient->activatable, $now);
                $counts['activated'] += $activated;
            }
            $sendemail = $email && empty($notified[$uid]['email']) && empty($givenup[$uid]['email']);
            $sendpush = $push && empty($notified[$uid]['push']) && empty($givenup[$uid]['push']);
            if (($email || $push) && !$sendemail && !$sendpush) {
                $counts['skipped']++;
            }
            $logs = [];

            $message = self::compose($course, $recipient->user, $config, $teachers);
            $log = ['courseid' => $course->id, 'userid' => $uid, 'email' => \core_text::substr($recipient->user->email, 0, 100),
                'startdate' => (int) $course->startdate, 'source' => $source, 'activated' => $activated,
                'actorid' => $actorid, 'timecreated' => $now];

            if ($sendemail) {
                $ok = email_to_user($recipient->user, $from, $message->subject, $message->text, $message->html);
                $counts[$ok ? 'email' : 'failed']++;
                $logs[] = (object) ($log + ['channel' => 'email', 'success' => (int) (bool) $ok]);
            }
            if ($sendpush) {
                $ok = self::send_push($course, $recipient->user, $from, $message->subject, $message->push);
                $counts[$ok ? 'push' : 'failed']++;
                $logs[] = (object) ($log + ['channel' => 'push', 'success' => (int) $ok]);
            }
            if (!$sendemail && !$sendpush && $activated) {
                $logs[] = (object) ($log + ['channel' => 'none', 'success' => 1]);
            }
            // Logged straight away: if the run stops after this student, they are not sent again.
            if ($logs) {
                $DB->insert_records('local_notifystudents_log', $logs);
            }
        }
        return $counts;
    }

    /**
     * Make a user's future enrolments in the course start now, through each enrolment plugin
     * so the usual events fire.
     *
     * @param \stdClass[] $rows Enrolment rows from get_recipients().
     * @param int $now The new start time.
     * @return bool Whether any enrolment was changed.
     */
    protected static function activate(array $rows, int $now): bool {
        global $DB;

        $changed = false;
        foreach ($rows as $row) {
            $instance = $DB->get_record('enrol', ['id' => $row->enrolid]);
            $plugin = $instance ? enrol_get_plugin($instance->enrol) : null;
            if (!$plugin) {
                continue;
            }
            $plugin->update_user_enrol($instance, (int) $row->userid, null, $now, null);
            $changed = true;
        }
        return $changed;
    }

    /**
     * Send the push notification (web popup and mobile app) through the Message API.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $user The recipient.
     * @param \stdClass $from The sender.
     * @param string $subject The subject.
     * @param string $text The short message.
     * @return bool
     */
    protected static function send_push(\stdClass $course, \stdClass $user, \stdClass $from,
            string $subject, string $text): bool {
        $message = new \core\message\message();
        $message->component = 'local_notifystudents';
        $message->name = 'coursestart';
        $message->userfrom = $from;
        $message->userto = $user;
        $message->subject = $subject;
        $message->fullmessage = $text;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '';
        $message->smallmessage = $text;
        $message->notification = 1;
        $message->contexturl = (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false);
        $message->contexturlname = format_string($course->fullname, true, ['context' => \context_course::instance($course->id)]);
        $message->courseid = $course->id;
        return (bool) message_send($message);
    }

    /**
     * Placeholder values for one recipient, as plain text: render() and the email template
     * escape them for HTML, so they are not escaped here (that would show "&amp;" for "&").
     * Dates are in the current language; compose() switches to the recipient's.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $user The recipient.
     * @param string $teachers The course contacts' names.
     * @return array name => value
     */
    public static function tokens(\stdClass $course, \stdClass $user, string $teachers): array {
        global $SITE, $CFG;

        $context = \context_course::instance($course->id);
        $format = get_string('strftimedaydate', 'langconfig');
        $tz = \core_date::get_user_timezone($user);
        $start = (int) $course->startdate;
        return [
            'firstname' => $user->firstname,
            'lastname' => $user->lastname,
            'fullname' => fullname($user),
            'email' => $user->email,
            'coursename' => self::plain_string($course->fullname, $context),
            'courseshortname' => self::plain_string($course->shortname, $context),
            'courseurl' => (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
            'startdate' => $start ? userdate($start, $format, $tz) : '',
            'enddate' => !empty($course->enddate) ? userdate($course->enddate, $format, $tz) : '',
            'daysuntilstart' => (string) max(0, (int) ceil(($start - time()) / DAYSECS)),
            'teachers' => $teachers,
            'sitename' => self::plain_string($SITE->fullname, \context_system::instance()),
            'siteurl' => $CFG->wwwroot,
        ];
    }

    /**
     * A name run through format_string() (filters, multilang) but returned as plain text.
     *
     * @param string $text The name.
     * @param \context $context Its context.
     * @return string
     */
    protected static function plain_string(string $text, \context $context): string {
        return html_entity_decode(format_string($text, true, ['context' => $context]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Build one student's notification: the subject, the email (HTML in the email layout, and
     * plain text) and the push message. An empty template falls back to the built-in default,
     * so a notification is never sent blank.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $user The student.
     * @param \stdClass $config The course settings from course_config::get().
     * @param string $teachers The instructors' names.
     * @return \stdClass subject, html, text, push
     */
    public static function compose(\stdClass $course, \stdClass $user, \stdClass $config, string $teachers): \stdClass {
        // Everything in the recipient's language, dates included.
        $lang = (string) ($user->lang ?? '');
        $previous = null;
        if ($lang !== '' && $lang !== current_language() && get_string_manager()->translation_exists($lang, false)) {
            $previous = force_current_language($lang);
        }
        try {
            return self::compose_in_language($course, $user, $config, $teachers);
        } finally {
            if ($previous !== null) {
                force_current_language($previous);
            }
        }
    }

    /**
     * The body of compose(), in the current language.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $user The student.
     * @param \stdClass $config The course settings from course_config::get().
     * @param string $teachers The instructors' names.
     * @return \stdClass subject, html, text, push
     */
    protected static function compose_in_language(\stdClass $course, \stdClass $user, \stdClass $config,
            string $teachers): \stdClass {
        global $OUTPUT;

        $tokens = self::tokens($course, $user, $teachers);
        $str = function (string $id, $a = null): string {
            return get_string($id, 'local_notifystudents', $a);
        };

        $subject = trim($config->subject) !== '' ? $config->subject : $str('emailsubject_default');
        $body = trim(strip_tags($config->body)) !== '' ? $config->body : $str('emailbody_default');
        $push = trim((string) get_config('local_notifystudents', 'pushbody'));
        $push = $push !== '' ? $push : $str('pushbody_default');
        $message = self::render($body, $tokens, true);

        $color = (string) get_config('theme_boost', 'brandcolor');
        $html = $OUTPUT->render_from_template('local_notifystudents/email', [
            'color' => preg_match('/^#[0-9a-f]{3}([0-9a-f]{3})?$/i', $color) ? $color : '#0f6cbf',
            'sitename' => $tokens['sitename'],
            'siteurl' => $tokens['siteurl'],
            'coursename' => $tokens['coursename'],
            'courseurl' => $tokens['courseurl'],
            'starts' => $tokens['startdate'] !== '' ? $str('email_starts', $tokens['startdate']) : '',
            'message' => $message,
            'button' => $str('email_button'),
            'teacherlabel' => $str('email_teachers'),
            'teachers' => $tokens['teachers'],
            'footer' => $str('email_footer', (object) ['course' => $tokens['coursename'], 'site' => $tokens['sitename']]),
        ]);
        $text = self::html_to_plain($message) . "\n\n" . $str('email_button') . ': ' . $tokens['courseurl'] . "\n";

        return (object) [
            'subject' => self::render($subject, $tokens, false),
            'html' => $html,
            'text' => $text,
            'push' => self::render($push, $tokens, false),
        ];
    }

    /**
     * Turn a plain-text course message into HTML paragraphs: a blank line starts a paragraph.
     *
     * @param string $text The message.
     * @return string HTML, or '' when the message is empty.
     */
    public static function text_to_html(string $text): string {
        $paragraphs = preg_split('/\R\s*\R/u', trim(str_replace("\r", '', $text)), -1, PREG_SPLIT_NO_EMPTY);
        $html = '';
        foreach ($paragraphs as $paragraph) {
            $html .= '<p>' . nl2br(s(trim($paragraph)), false) . '</p>';
        }
        return $html;
    }

    /**
     * The other way: the course message as plain text for its text box.
     *
     * @param string $html The stored message.
     * @return string
     */
    public static function html_to_plain(string $html): string {
        if (trim(strip_tags($html)) === '') {
            return '';
        }
        $html = preg_replace('~<br\s*/?>\s*~i', "\n", $html);
        $html = preg_replace('~</p>\s*~i', "\n\n", $html);
        $html = preg_replace('~<a\s[^>]*href="([^"]*)"[^>]*>(.*?)</a>~is', '$2 ($1)', $html);
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * Replace {placeholders} in a template.
     *
     * @param string $template The template.
     * @param array $tokens name => value.
     * @param bool $html Escape the values for HTML.
     * @return string
     */
    public static function render(string $template, array $tokens, bool $html): string {
        $replace = [];
        foreach ($tokens as $name => $value) {
            $replace['{' . $name . '}'] = $html ? s($value) : $value;
        }
        return strtr($template, $replace);
    }

    /**
     * The names of the course contacts (Site administration > Appearance > Courses > Course
     * contacts), comma separated.
     *
     * @param \stdClass $course The course.
     * @return string
     */
    public static function teacher_names(\stdClass $course): string {
        $names = [];
        foreach ((new \core_course_list_element($course))->get_course_contacts() as $contact) {
            $names[] = $contact['username'];
        }
        return implode(', ', array_unique($names));
    }
}
