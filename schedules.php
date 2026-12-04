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
 * Category schedules (site administrators): saved settings that the hourly task applies to every
 * course in a category and its subcategories. A course's own settings win over them, and the
 * nearest category wins when several apply.
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_notifystudents\form\schedule_form;
use local_notifystudents\local\course_config;
use local_notifystudents\local\ui;

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_notifystudents_schedules');
ui::setup_page();

$id = optional_param('id', 0, PARAM_INT);
$edit = optional_param('edit', 0, PARAM_BOOL);
$delete = optional_param('delete', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

$url = new moodle_url('/local/notifystudents/schedules.php');
$table = course_config::CATTABLE;

if ($delete) {
    $rule = $DB->get_record($table, ['id' => $delete], '*', MUST_EXIST);
    if ($confirm && confirm_sesskey()) {
        $DB->delete_records($table, ['id' => $rule->id]);
        redirect($url, get_string('scheduledeleted', 'local_notifystudents'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    $category = core_course_category::get($rule->categoryid, IGNORE_MISSING, true);
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('scheduledelete_confirm', 'local_notifystudents',
            $category ? $category->get_formatted_name() : $rule->categoryid),
        new moodle_url($url, ['delete' => $rule->id, 'confirm' => 1, 'sesskey' => sesskey()]),
        $url
    );
    echo $OUTPUT->footer();
    exit;
}

if ($edit) {
    $rule = $id ? $DB->get_record($table, ['id' => $id], '*', MUST_EXIST) : null;
    $form = new schedule_form(new moodle_url($url, ['edit' => 1, 'id' => $id]), ['id' => $id]);
    if ($rule) {
        $data = clone $rule;
        $data->body = ['text' => (string) $rule->body, 'format' => FORMAT_HTML];
        $form->set_data($data);
    }
    if ($form->is_cancelled()) {
        redirect($url);
    } else if ($data = $form->get_data()) {
        $record = (object) [
            'categoryid' => (int) $data->categoryid,
            'autosend' => (int) $data->autosend,
            'daysbefore' => (int) $data->daysbefore,
            'sendemail' => (int) $data->sendemail,
            'sendpush' => (int) $data->sendpush,
            'activate' => (int) $data->activate,
            'subject' => trim($data->subject),
            'body' => trim(strip_tags($data->body['text'])) === '' ? '' : $data->body['text'],
            'usermodified' => (int) $USER->id,
            'timemodified' => time(),
        ];
        if ($rule) {
            $record->id = $rule->id;
            $DB->update_record($table, $record);
        } else {
            $DB->insert_record($table, $record);
        }
        redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    echo ui::header('schedules');
    echo ui::card(get_string($rule ? 'scheduleedit' : 'scheduleadd', 'local_notifystudents'), $form->render());
    echo ui::footer();
    echo $OUTPUT->footer();
    exit;
}

echo $OUTPUT->header();
echo ui::header('schedules', get_string('schedules_desc', 'local_notifystudents'),
    html_writer::link(new moodle_url($url, ['edit' => 1]),
        ui::icon('fa-solid fa-plus') . ' ' . get_string('scheduleadd', 'local_notifystudents'), ['class' => 'btn btn-primary']));

$rules = $DB->get_records($table);
$categories = core_course_category::make_categories_list();
if (!$rules) {
    echo ui::card(get_string('schedules', 'local_notifystudents'), ui::empty(get_string('noschedules', 'local_notifystudents')));
} else {
    $html = new html_table();
    $html->head = [
        get_string('category'), get_string('autosend', 'local_notifystudents'), get_string('daysbefore', 'local_notifystudents'),
        get_string('channel', 'local_notifystudents'), get_string('activate', 'local_notifystudents'),
        get_string('upcomingcourses', 'local_notifystudents'), get_string('actions'),
    ];
    $html->attributes['class'] = 'table table-hover ns-table mb-0';
    foreach ($rules as $rule) {
        $channels = [];
        if ($rule->sendemail) {
            $channels[] = get_string('channel_email', 'local_notifystudents');
        }
        if ($rule->sendpush) {
            $channels[] = get_string('channel_push', 'local_notifystudents');
        }
        // Upcoming courses this schedule actually governs: below it, no own settings, no nearer schedule.
        $governed = 0;
        $owned = 0;
        $category = core_course_category::get($rule->categoryid, IGNORE_MISSING, true);
        if ($category) {
            $ids = array_merge([$category->id], $category->get_all_children_ids());
            [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
            $params['now'] = time();
            $courses = $DB->get_records_select('course', "category $insql AND startdate > :now", $params, '', 'id, category');
            $own = $courses ? $DB->get_fieldset_select(course_config::TABLE, 'courseid', 'courseid IN (' .
                implode(',', array_map('intval', array_keys($courses))) . ')') : [];
            foreach ($courses as $course) {
                if (in_array($course->id, $own)) {
                    $owned++;
                } else if ((int) (course_config::rule_for_category((int) $course->category)->id ?? 0) === (int) $rule->id) {
                    $governed++;
                }
            }
        }
        $html->data[] = [
            s($categories[$rule->categoryid] ?? $rule->categoryid),
            $rule->autosend ? ui::badge(get_string('yes'), 'success') : ui::badge(get_string('no')),
            (int) $rule->daysbefore,
            $channels ? implode(', ', $channels) : '-',
            $rule->activate ? get_string('yes') : get_string('no'),
            get_string('governed', 'local_notifystudents', (object) ['governed' => $governed, 'own' => $owned]),
            html_writer::link(new moodle_url($url, ['edit' => 1, 'id' => $rule->id]), get_string('edit')) . ' · ' .
            html_writer::link(new moodle_url($url, ['delete' => $rule->id]), get_string('delete')),
        ];
    }
    echo ui::card(get_string('schedules', 'local_notifystudents'),
        html_writer::div(html_writer::table($html), 'table-responsive'), '', true);
}

echo ui::footer();
echo $OUTPUT->footer();
