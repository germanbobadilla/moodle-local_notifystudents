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

namespace local_notifystudents\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider: the send log holds who was notified, when and by whom.
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
        \core_privacy\local\metadata\provider,
        \core_privacy\local\request\core_userlist_provider,
        \core_privacy\local\request\plugin\provider {

    /** @var string The log table. */
    const LOG = 'local_notifystudents_log';

    /** @var string Course settings. */
    const COURSE = 'local_notifystudents_course';

    /** @var string Category schedules. */
    const CAT = 'local_notifystudents_cat';

    /**
     * Describe the stored data.
     *
     * @param collection $collection The collection.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(self::LOG, [
            'courseid' => 'privacy:metadata:log:courseid',
            'userid' => 'privacy:metadata:log:userid',
            'email' => 'privacy:metadata:log:email',
            'startdate' => 'privacy:metadata:log:startdate',
            'channel' => 'privacy:metadata:log:channel',
            'activated' => 'privacy:metadata:log:activated',
            'actorid' => 'privacy:metadata:log:actorid',
            'timecreated' => 'privacy:metadata:log:timecreated',
        ], 'privacy:metadata:log');
        $collection->add_database_table('local_notifystudents_course', [
            'usermodified' => 'privacy:metadata:course:usermodified',
            'timemodified' => 'privacy:metadata:course:timemodified',
        ], 'privacy:metadata:course');
        $collection->add_database_table('local_notifystudents_cat', [
            'usermodified' => 'privacy:metadata:course:usermodified',
            'timemodified' => 'privacy:metadata:course:timemodified',
        ], 'privacy:metadata:cat');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
        $collection->add_external_location_link('email', [
            'email' => 'privacy:metadata:email:email',
            'fullname' => 'privacy:metadata:email:fullname',
        ], 'privacy:metadata:email');
        return $collection;
    }

    /**
     * Course contexts with log rows about or by the user, or settings they last changed, and
     * category contexts with schedules they last changed.
     *
     * @param int $userid The user.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {" . self::LOG . "} l ON l.courseid = ctx.instanceid AND ctx.contextlevel = :level
                 WHERE l.userid = :userid OR l.actorid = :actorid";
        $contextlist->add_from_sql($sql, ['level' => CONTEXT_COURSE, 'userid' => $userid, 'actorid' => $userid]);
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {" . self::COURSE . "} s ON s.courseid = ctx.instanceid AND ctx.contextlevel = :level
                 WHERE s.usermodified = :userid";
        $contextlist->add_from_sql($sql, ['level' => CONTEXT_COURSE, 'userid' => $userid]);
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {" . self::CAT . "} s ON s.categoryid = ctx.instanceid AND ctx.contextlevel = :level
                 WHERE s.usermodified = :userid";
        $contextlist->add_from_sql($sql, ['level' => CONTEXT_COURSECAT, 'userid' => $userid]);
        return $contextlist;
    }

    /**
     * Users with log rows in a course.
     *
     * @param userlist $userlist The userlist.
     * @return void
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof \context_coursecat) {
            $userlist->add_from_sql('usermodified', "SELECT usermodified FROM {" . self::CAT . "}
                WHERE categoryid = :categoryid AND usermodified > 0", ['categoryid' => $context->instanceid]);
            return;
        }
        if (!$context instanceof \context_course) {
            return;
        }
        $params = ['courseid' => $context->instanceid];
        $userlist->add_from_sql('usermodified', "SELECT usermodified FROM {" . self::COURSE . "}
            WHERE courseid = :courseid AND usermodified > 0", $params);
        $userlist->add_from_sql('userid', "SELECT userid FROM {" . self::LOG . "} WHERE courseid = :courseid", $params);
        $userlist->add_from_sql('actorid',
            "SELECT actorid FROM {" . self::LOG . "} WHERE courseid = :courseid AND actorid > 0", $params);
    }

    /**
     * Export the notifications a user received in each course, and the course settings and
     * category schedules they last changed.
     *
     * @param approved_contextlist $contextlist The contexts.
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;

        $userid = $contextlist->get_user()->id;
        $path = [get_string('pluginname', 'local_notifystudents')];
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_coursecat) {
                if ($DB->record_exists(self::CAT, ['categoryid' => $context->instanceid, 'usermodified' => $userid])) {
                    $row = $DB->get_record(self::CAT, ['categoryid' => $context->instanceid]);
                    writer::with_context($context)->export_related_data($path, 'schedule',
                        (object) ['timemodified' => transform::datetime($row->timemodified)]);
                }
                continue;
            }
            if (!$context instanceof \context_course) {
                continue;
            }
            $settings = $DB->get_record(self::COURSE, ['courseid' => $context->instanceid, 'usermodified' => $userid]);
            if ($settings) {
                writer::with_context($context)->export_related_data($path, 'settings',
                    (object) ['timemodified' => transform::datetime($settings->timemodified)]);
            }
            $rows = $DB->get_records(self::LOG, ['courseid' => $context->instanceid, 'userid' => $userid], 'timecreated');
            if (!$rows) {
                continue;
            }
            $data = [];
            foreach ($rows as $row) {
                $data[] = [
                    'channel' => $row->channel,
                    'email' => $row->email,
                    'coursestartdate' => transform::datetime($row->startdate),
                    'success' => transform::yesno($row->success),
                    'activated' => transform::yesno($row->activated),
                    'timecreated' => transform::datetime($row->timecreated),
                ];
            }
            writer::with_context($context)->export_data($path, (object) ['notifications' => $data]);
        }
    }

    /**
     * Delete all log rows in a course. Course settings and category schedules stay, without who
     * changed them.
     *
     * @param \context $context The context.
     * @return void
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;

        if ($context instanceof \context_course) {
            $DB->delete_records(self::LOG, ['courseid' => $context->instanceid]);
            $DB->set_field(self::COURSE, 'usermodified', 0, ['courseid' => $context->instanceid]);
        } else if ($context instanceof \context_coursecat) {
            $DB->set_field(self::CAT, 'usermodified', 0, ['categoryid' => $context->instanceid]);
        }
    }

    /**
     * Delete a user's log rows; rows they sent to others keep the row but lose the sender.
     *
     * @param approved_contextlist $contextlist The contexts.
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;

        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_coursecat) {
                $DB->set_field(self::CAT, 'usermodified', 0, ['categoryid' => $context->instanceid, 'usermodified' => $userid]);
                continue;
            }
            if (!$context instanceof \context_course) {
                continue;
            }
            $DB->delete_records(self::LOG, ['courseid' => $context->instanceid, 'userid' => $userid]);
            $DB->set_field(self::LOG, 'actorid', 0, ['courseid' => $context->instanceid, 'actorid' => $userid]);
            $DB->set_field(self::COURSE, 'usermodified', 0, ['courseid' => $context->instanceid, 'usermodified' => $userid]);
        }
    }

    /**
     * Delete several users' log rows in a course.
     *
     * @param approved_userlist $userlist The users.
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;

        $context = $userlist->get_context();
        if (!$userlist->get_userids()) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED);
        if ($context instanceof \context_coursecat) {
            $params['categoryid'] = $context->instanceid;
            $DB->set_field_select(self::CAT, 'usermodified', 0, "categoryid = :categoryid AND usermodified $insql", $params);
            return;
        }
        if (!$context instanceof \context_course) {
            return;
        }
        $params['courseid'] = $context->instanceid;
        $DB->delete_records_select(self::LOG, "courseid = :courseid AND userid $insql", $params);
        $DB->set_field_select(self::LOG, 'actorid', 0, "courseid = :courseid AND actorid $insql", $params);
        $DB->set_field_select(self::COURSE, 'usermodified', 0, "courseid = :courseid AND usermodified $insql", $params);
    }
}
