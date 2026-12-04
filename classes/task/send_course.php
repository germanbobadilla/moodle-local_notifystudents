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

namespace local_notifystudents\task;

use local_notifystudents\local\notifier;

/**
 * Sends one course's notification in the background. Queued by "Run by category".
 *
 * Custom data: courseid, email, push, activate, resend, actorid.
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_course extends \core\task\adhoc_task {
    /**
     * Run the task.
     *
     * @return void
     */
    public function execute(): void {
        global $DB;

        $data = $this->get_custom_data();
        $course = $DB->get_record('course', ['id' => (int) $data->courseid]);
        if (!$course) {
            mtrace('  Course ' . (int) $data->courseid . ' no longer exists.');
            return;
        }
        $counts = notifier::send_course($course, !empty($data->email), !empty($data->push),
            !empty($data->activate), 'category', (int) $data->actorid, !empty($data->resend));
        mtrace("  {$course->shortname} (id {$course->id}): {$counts['recipients']} recipients, " .
            "{$counts['email']} emails, {$counts['push']} push, {$counts['skipped']} already notified, " .
            "{$counts['failed']} failed, " .
            "{$counts['activated']} activated");
    }
}
