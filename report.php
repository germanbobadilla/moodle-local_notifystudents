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
 * Sent notifications dashboard: totals and every notification sent, filtered by category
 * (with its subcategories), course, student, channel, source, result and date. Downloadable.
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_notifystudents\local\report_table;
use local_notifystudents\local\ui;

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$filters = [
    'categoryid' => optional_param('categoryid', 0, PARAM_INT),
    'courseid' => optional_param('courseid', 0, PARAM_INT),
    'q' => trim(optional_param('q', '', PARAM_TEXT)),
    'channel' => optional_param('channel', '', PARAM_ALPHA),
    'source' => optional_param('source', '', PARAM_ALPHA),
    'status' => optional_param('status', '', PARAM_ALPHA),
    'from' => optional_param('from', '', PARAM_RAW_TRIMMED),
    'to' => optional_param('to', '', PARAM_RAW_TRIMMED),
];
$download = optional_param('download', '', PARAM_ALPHA);

admin_externalpage_setup('local_notifystudents_report', '', array_filter($filters));
ui::setup_page();

// Dates come in as YYYY-MM-DD from the date inputs; read them in the viewer's time zone.
$timefilters = $filters;
foreach (['from', 'to'] as $key) {
    $timefilters[$key] = 0;
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $filters[$key], $m)) {
        $timefilters[$key] = make_timestamp((int) $m[1], (int) $m[2], (int) $m[3]);
    } else {
        $filters[$key] = '';
    }
}

$url = new moodle_url('/local/notifystudents/report.php', array_filter($filters));
$table = new report_table($timefilters, $url);
$table->is_downloading($download, 'notify-students-' . date('Ymd'), get_string('report', 'local_notifystudents'));
if ($table->is_downloading()) {
    $table->out(0, false);
    die();
}

echo $OUTPUT->header();
echo ui::header('report', get_string('report_desc', 'local_notifystudents'));

// Filters.
$categories = [0 => get_string('all')] + core_course_category::make_categories_list();
$courseids = $DB->get_fieldset_sql('SELECT DISTINCT courseid FROM {local_notifystudents_log}');
$courses = [0 => get_string('all')];
if ($courseids) {
    foreach ($DB->get_records_list('course', 'id', $courseids, 'fullname', 'id, fullname, shortname') as $course) {
        $courses[$course->id] = format_string($course->fullname) . ' (' . format_string($course->shortname) . ')';
    }
}
$select = function (string $name, array $options) use ($filters): string {
    return html_writer::div(
        html_writer::label(get_string('filter_' . $name, 'local_notifystudents'), 'ns-' . $name) .
        html_writer::select($options, $name, $filters[$name], false,
            ['id' => 'ns-' . $name, 'class' => 'form-select custom-select']),
        'ns-filter'
    );
};
$input = function (string $name, string $type) use ($filters): string {
    return html_writer::div(
        html_writer::label(get_string('filter_' . $name, 'local_notifystudents'), 'ns-' . $name) .
        html_writer::empty_tag('input', ['type' => $type, 'name' => $name, 'id' => 'ns-' . $name,
            'value' => $filters[$name], 'class' => 'form-control']),
        'ns-filter'
    );
};
$fields = $select('categoryid', $categories) . $select('courseid', $courses) . $input('q', 'search') .
    $select('channel', ['' => get_string('all'), 'email' => get_string('channel_email', 'local_notifystudents'),
        'push' => get_string('channel_push', 'local_notifystudents'),
        'none' => get_string('channel_none', 'local_notifystudents')]) .
    $select('source', ['' => get_string('all'), 'auto' => get_string('source_auto', 'local_notifystudents'),
        'course' => get_string('source_course', 'local_notifystudents'),
        'category' => get_string('source_category', 'local_notifystudents'),
        'enrol' => get_string('source_enrol', 'local_notifystudents')]) .
    $select('status', ['' => get_string('all'), 'sent' => get_string('sent', 'local_notifystudents'),
        'failed' => get_string('failed', 'local_notifystudents')]) .
    $input('from', 'date') . $input('to', 'date') .
    html_writer::div(
        html_writer::empty_tag('input', ['type' => 'submit', 'value' => get_string('filter'), 'class' => 'btn btn-primary']) .
        html_writer::link(new moodle_url('/local/notifystudents/report.php'), get_string('clear'),
            ['class' => 'btn btn-secondary']),
        'ns-filter ns-filter-buttons'
    );
echo html_writer::div(html_writer::div(
    html_writer::tag('form', html_writer::div($fields, 'ns-filters'),
        ['method' => 'get', 'action' => (new moodle_url('/local/notifystudents/report.php'))->out(false)]),
    'card-body'), 'card mb-4');

// Totals for the filtered rows.
[$where, $params] = report_table::where($timefilters);
$totals = $DB->get_record_sql("
    SELECT SUM(CASE WHEN l.channel = 'email' AND l.success = 1 THEN 1 ELSE 0 END) AS emails,
           SUM(CASE WHEN l.channel = 'push' AND l.success = 1 THEN 1 ELSE 0 END) AS push,
           SUM(CASE WHEN l.success = 0 THEN 1 ELSE 0 END) AS failed,
           SUM(l.activated) AS activated,
           COUNT(DISTINCT l.userid) AS students,
           COUNT(DISTINCT l.courseid) AS courses
      FROM {local_notifystudents_log} l
      JOIN {course} c ON c.id = l.courseid
 LEFT JOIN {user} u ON u.id = l.userid
     WHERE $where", $params);
$icons = ['students' => 'fa-solid fa-user-graduate', 'courses' => 'fa-solid fa-book', 'emails' => 'fa-solid fa-envelope',
    'push' => 'fa-solid fa-bell', 'failed' => 'fa-solid fa-triangle-exclamation', 'activated' => 'fa-solid fa-user-check'];
$cards = [];
foreach ($icons as $key => $icon) {
    $tone = $key === 'failed' ? ($totals->failed ? 'danger' : 'neutral') : ($key === 'activated' ? 'success' : 'info');
    $cards[] = ui::stat(get_string('total_' . $key, 'local_notifystudents'), (int) $totals->{$key}, $icon, $tone);
}
echo ui::stats($cards);

echo html_writer::start_div('card mb-4');
echo html_writer::start_div('card-body');
$table->out(50, false);
echo html_writer::end_div();
echo html_writer::end_div();

echo ui::footer();
echo $OUTPUT->footer();
