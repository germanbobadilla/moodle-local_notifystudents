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
 * Run by category (site administrators): notify every matching course in a category and all of
 * its subcategories. "Preview" lists the courses; "Queue" sends them in the background, one
 * ad hoc task per course, on the next cron run.
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_notifystudents\form\category_form;
use local_notifystudents\local\notifier;
use local_notifystudents\local\ui;

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_notifystudents_category');
ui::setup_page();

$url = new moodle_url('/local/notifystudents/category.php');
$form = new category_form($url);

$courses = null;
if ($data = $form->get_data()) {
    $category = core_course_category::get((int) $data->categoryid, MUST_EXIST, true);
    $categoryids = array_merge([$category->id], $category->get_all_children_ids());
    [$insql, $params] = $DB->get_in_or_equal($categoryids, SQL_PARAMS_NAMED, 'cat');
    $params['now'] = time();
    $where = "category $insql AND startdate > :now";
    if ($data->scope === 'window') {
        $where .= ' AND startdate <= :until';
        $params['until'] = time() + max(0, (int) $data->days) * DAYSECS;
    }
    $courses = $DB->get_records_select('course', $where, $params, 'startdate ASC, fullname ASC');

    if (!empty($data->queue)) {
        foreach ($courses as $course) {
            $task = new \local_notifystudents\task\send_course();
            $task->set_custom_data([
                'courseid' => (int) $course->id,
                'email' => (int) $data->sendemail,
                'push' => (int) $data->sendpush,
                'activate' => (int) $data->activate,
                'resend' => (int) $data->resend,
                'actorid' => (int) $USER->id,
            ]);
            \core\task\manager::queue_adhoc_task($task);
        }
        redirect($url, get_string('queued', 'local_notifystudents', count($courses)), null,
            \core\output\notification::NOTIFY_SUCCESS);
    }
}

echo $OUTPUT->header();
echo ui::header('category', get_string('runbycategory_desc', 'local_notifystudents'));
echo html_writer::start_div('card mb-4');
echo html_writer::start_div('card-body');
$form->display();
echo html_writer::end_div();
echo html_writer::end_div();

if ($courses !== null) {
    $title = get_string('previewcourses', 'local_notifystudents', count($courses));
    if (!$courses) {
        echo ui::card($title, ui::empty(get_string('nocourses', 'local_notifystudents')));
    } else {
        $format = get_string('strftimedatetime', 'langconfig');
        $table = new html_table();
        $table->head = [
            get_string('course'), get_string('category'), get_string('startdate'),
            get_string('status_active', 'local_notifystudents'), get_string('status_notcurrent', 'local_notifystudents'),
            get_string('tonotify', 'local_notifystudents'),
        ];
        $table->attributes['class'] = 'table table-hover ns-table';
        $categories = core_course_category::make_categories_list();
        foreach ($courses as $course) {
            $recipients = notifier::get_recipients($course, null, !empty($data->activate));
            $active = count(array_filter($recipients, fn($r) => $r->current));
            $notified = notifier::already_notified($course);
            $pending = 0;
            foreach (array_keys($recipients) as $uid) {
                if (!empty($data->resend) || ($data->sendemail && empty($notified[$uid]['email']))
                        || ($data->sendpush && empty($notified[$uid]['push']))) {
                    $pending++;
                }
            }
            $table->data[] = [
                html_writer::link(new moodle_url('/local/notifystudents/course.php', ['id' => $course->id]),
                    format_string($course->fullname)),
                s($categories[$course->category] ?? ''),
                userdate($course->startdate, $format),
                $active,
                count($recipients) - $active,
                $pending,
            ];
        }
        echo ui::card($title, html_writer::div(html_writer::table($table), 'table-responsive'), '', true);
    }
}

echo ui::footer();
echo $OUTPUT->footer();
