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

/**
 * Upgrade steps for the Notify Students plugin.
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin.
 *
 * @param int $oldversion The version being upgraded from.
 * @return bool
 */
function xmldb_local_notifystudents_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026120203) {
        // Log: the student's email at send time and the start date the notice was about.
        $table = new xmldb_table('local_notifystudents_log');
        $field = new xmldb_field('email', XMLDB_TYPE_CHAR, '100', null, null, null, null, 'userid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('startdate', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'email');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        foreach ([
            new xmldb_index('dedupe', XMLDB_INDEX_NOTUNIQUE, ['courseid', 'userid', 'channel', 'startdate']),
            new xmldb_index('timecreated', XMLDB_INDEX_NOTUNIQUE, ['timecreated']),
        ] as $index) {
            if (!$dbman->index_exists($table, $index)) {
                $dbman->add_index($table, $index);
            }
        }
        // Fill both for rows sent before this version.
        $DB->execute("UPDATE {local_notifystudents_log}
                         SET startdate = COALESCE((SELECT c.startdate FROM {course} c WHERE c.id = courseid), 0)
                       WHERE startdate = 0");
        $DB->execute("UPDATE {local_notifystudents_log}
                         SET email = (SELECT u.email FROM {user} u WHERE u.id = userid)
                       WHERE email IS NULL");

        // Course: the automatic send is now tracked per student in the log.
        $table = new xmldb_table('local_notifystudents_course');
        foreach (['autosentstart', 'timeautosent'] as $name) {
            $field = new xmldb_field($name);
            if ($dbman->field_exists($table, $field)) {
                $dbman->drop_field($table, $field);
            }
        }

        // Category schedules.
        $table = new xmldb_table('local_notifystudents_cat');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('categoryid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('autosend', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
        $table->add_field('daysbefore', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '7');
        $table->add_field('sendemail', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
        $table->add_field('sendpush', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
        $table->add_field('activate', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('subject', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('body', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('categoryid', XMLDB_KEY_FOREIGN_UNIQUE, ['categoryid'], 'course_categories', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026120203, 'local', 'notifystudents');
    }

    if ($oldversion < 2026120207) {
        // The email now has a layout with the course, its start date and a button, so the default
        // message no longer repeats them. Replace the old default only if it was never changed.
        $olddefault = '<p>Hello {firstname},</p>
<p>Your course <strong>{coursename}</strong> starts on <strong>{startdate}</strong>, in {daysuntilstart} days.</p>
<p>Your instructor: {teachers}</p>
<p>You can open the course here: <a href="{courseurl}">{courseurl}</a></p>
<p>{sitename}</p>';
        $normalise = function (string $html): string {
            return preg_replace('/\s+/', ' ', trim($html));
        };
        $current = (string) get_config('local_notifystudents', 'emailbody');
        if ($normalise($current) === $normalise($olddefault)) {
            set_config('emailbody', get_string('emailbody_default', 'local_notifystudents'), 'local_notifystudents');
        }
        upgrade_plugin_savepoint(true, 2026120207, 'local', 'notifystudents');
    }

    return true;
}
