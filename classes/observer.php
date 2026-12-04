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

namespace local_notifystudents;

/**
 * Event observers.
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * Remove a deleted course's settings and log.
     *
     * @param \core\event\course_deleted $event The event.
     * @return void
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        global $DB;

        $DB->delete_records('local_notifystudents_course', ['courseid' => $event->objectid]);
        $DB->delete_records('local_notifystudents_log', ['courseid' => $event->objectid]);
    }

    /**
     * Remove a deleted category's schedule.
     *
     * @param \core\event\course_category_deleted $event The event.
     * @return void
     */
    public static function course_category_deleted(\core\event\course_category_deleted $event): void {
        global $DB;

        $DB->delete_records('local_notifystudents_cat', ['categoryid' => $event->objectid]);
    }
}
