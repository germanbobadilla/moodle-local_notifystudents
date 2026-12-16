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

use local_notifystudents\local\course_config;
use local_notifystudents\local\notifier;

/**
 * Sends the automatic notification for every course that is due.
 *
 * A course is due once its effective "Send automatically" setting is on (its own settings, its
 * nearest category schedule, or the site default), it has not started yet, and the current time
 * is at or past its due time (the "Send at" hour, N days before the start).
 *
 * Every run from then until the course starts sends only to students not yet notified for the
 * current start date, so students enrolled late still get it and nobody gets it twice.
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_scheduled extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_sendscheduled', 'local_notifystudents');
    }

    /**
     * Run the task.
     *
     * @return void
     */
    public function execute(): void {
        global $DB;

        if (!get_config('local_notifystudents', 'enabled')) {
            return;
        }
        // Cron can run this task several times in one process: read the schedules afresh.
        course_config::reset_cache();
        $now = time();
        $maxdays = course_config::max_days_before();
        $courses = $DB->get_records_select(
            'course',
            'id <> :siteid AND startdate > :now AND startdate <= :until',
            ['siteid' => SITEID, 'now' => $now, 'until' => $now + ($maxdays + 1) * DAYSECS],
            'startdate ASC'
        );

        foreach ($courses as $course) {
            $config = course_config::get((int) $course->id, (int) $course->category);
            if (empty($config->autosend)) {
                continue;
            }
            if ($now < course_config::due_time((int) $course->startdate, (int) $config->daysbefore)) {
                continue;
            }
            try {
                $counts = notifier::send_course($course, (bool) $config->sendemail, (bool) $config->sendpush,
                    (bool) $config->activate, 'auto', 0);
            } catch (\moodle_exception $e) {
                if ($e->errorcode !== 'sendbusy') {
                    throw $e;
                }
                // Another send of this course is running; the next run picks up who is left.
                mtrace("  {$course->shortname} (id {$course->id}): another send is running, skipped this time.");
                continue;
            }
            if ($counts['email'] || $counts['push'] || $counts['failed'] || $counts['activated']) {
                mtrace("  {$course->shortname} (id {$course->id}, {$config->source} settings): " .
                    "{$counts['email']} emails, {$counts['push']} push, {$counts['skipped']} already notified, " .
                    "{$counts['failed']} failed, {$counts['activated']} activated");
            }
        }
    }
}
