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
 * Upcoming courses: every course that has not started yet, soonest first, with whether and when
 * its students will be notified. Filtered by window, category (with its subcategories) and name,
 * 25 to a page so the status is only worked out for the courses shown.
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_notifystudents\local\ui;
use local_notifystudents\local\upcoming;

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$windows = [7, 14, 30, 60, 90, 0];
$days = optional_param('days', 30, PARAM_INT);
$days = in_array($days, $windows) ? $days : 30;
$categoryid = optional_param('categoryid', 0, PARAM_INT);
$q = trim(optional_param('q', '', PARAM_TEXT));
$page = optional_param('page', 0, PARAM_INT);
$perpage = 25;

$params = array_filter(['days' => $days, 'categoryid' => $categoryid, 'q' => $q]);
admin_externalpage_setup('local_notifystudents_upcoming', '', $params);
ui::setup_page();
$url = new moodle_url('/local/notifystudents/upcoming.php', $params);
$now = time();

[$courses, $total] = upcoming::courses($now, $days, $categoryid, $q, $page * $perpage, $perpage);

echo $OUTPUT->header();
echo ui::header('upcoming', get_string('upcoming_desc', 'local_notifystudents'));

// Filters.
$windowoptions = [];
foreach ($windows as $window) {
    $windowoptions[$window] = $window ? get_string('upcoming_days', 'local_notifystudents', $window)
        : get_string('upcoming_all', 'local_notifystudents');
}
$field = fn(string $id, string $label, string $control) => html_writer::div(
    html_writer::label($label, $id, true, ['class' => 'form-label small fw-bold font-weight-bold mb-1']) . $control,
    'col-md-4 col-lg-3 mb-3');
$filters = html_writer::div(
    $field('ns-days', get_string('upcoming_window', 'local_notifystudents'),
        html_writer::select($windowoptions, 'days', $days, false,
            ['id' => 'ns-days', 'class' => 'form-select custom-select w-100'])) .
    $field('ns-categoryid', get_string('category'),
        html_writer::select([0 => get_string('all')] + core_course_category::make_categories_list(), 'categoryid', $categoryid,
            false, ['id' => 'ns-categoryid', 'class' => 'form-select custom-select w-100'])) .
    $field('ns-q', get_string('course'),
        html_writer::empty_tag('input', ['type' => 'search', 'name' => 'q', 'id' => 'ns-q', 'value' => $q,
            'class' => 'form-control'])) .
    html_writer::div(
        html_writer::empty_tag('input', ['type' => 'submit', 'value' => get_string('filter'),
            'class' => 'btn btn-primary me-2 mr-2']) .
        html_writer::link(new moodle_url('/local/notifystudents/upcoming.php'), get_string('clear'),
            ['class' => 'btn btn-secondary']),
        'col-md-12 col-lg-3 mb-3 d-flex align-items-end'),
    'row');
echo html_writer::div(html_writer::div(
    html_writer::tag('form', $filters,
        ['method' => 'get', 'action' => (new moodle_url('/local/notifystudents/upcoming.php'))->out(false)]),
    'card-body pb-0'), 'card mb-4');

$count = get_string('upcoming_count', 'local_notifystudents', $total);
$body = $courses ? upcoming::table($courses, $now) : ui::empty(get_string('upcoming_none', 'local_notifystudents'));
echo ui::card($count, $body, '', (bool) $courses);
echo $OUTPUT->paging_bar($total, $page, $perpage, $url);

echo ui::footer();
echo $OUTPUT->footer();
