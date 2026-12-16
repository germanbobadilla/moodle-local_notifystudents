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
 * Dashboard: the last 30 days at a glance, a summary of the courses starting soon with the next
 * few, sends per day, recent sends and the category schedules. The full list of upcoming courses
 * is on upcoming.php.
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_notifystudents\local\ui;
use local_notifystudents\local\upcoming;

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_notifystudents');
ui::setup_page();

$now = time();
$days = 30;
$since = $now - $days * DAYSECS;
$config = get_config('local_notifystudents');
$isadmin = has_capability('moodle/site:config', context_system::instance());
$categories = core_course_category::make_categories_list();
$datetime = get_string('strftimedatetimeshort', 'langconfig');
$reporturl = new moodle_url('/local/notifystudents/report.php');
$upcomingurl = new moodle_url('/local/notifystudents/upcoming.php');

// Totals for the last 30 days.
$totals = $DB->get_record_sql("
    SELECT COUNT(DISTINCT CASE WHEN success = 1 AND channel <> 'none' THEN userid END) AS students,
           SUM(CASE WHEN channel = 'email' AND success = 1 THEN 1 ELSE 0 END) AS emails,
           SUM(CASE WHEN channel = 'push' AND success = 1 THEN 1 ELSE 0 END) AS push,
           SUM(CASE WHEN success = 0 THEN 1 ELSE 0 END) AS failed,
           SUM(activated) AS activated
      FROM {local_notifystudents_log}
     WHERE timecreated >= :since", ['since' => $since]);
$queued = $DB->count_records('task_adhoc', ['classname' => '\\local_notifystudents\\task\\send_course']);

// Courses starting soon: counts for all of them, details for the next few only.
$summary = upcoming::summary($now, $days);
[$soon] = upcoming::courses($now, $days, 0, '', 0, 8);

// Sends per day and channel for the chart, in the server time zone.
$offset = (new DateTime('now', core_date::get_server_timezone_object()))->getOffset();
// The day is worked out in a subquery so the GROUP BY names a column: Postgres does not match two
// copies of an expression that use different parameters.
$perday = $DB->get_recordset_sql("
    SELECT d.day, d.channel, COUNT(1) AS sends
      FROM (SELECT FLOOR((timecreated + :offset) / 86400) AS day, channel
              FROM {local_notifystudents_log}
             WHERE timecreated >= :since AND success = 1 AND channel <> 'none') d
  GROUP BY d.day, d.channel", ['offset' => $offset, 'since' => $since]);
$counts = ['email' => [], 'push' => []];
$anysends = false;
foreach ($perday as $row) {
    $counts[$row->channel][(int) $row->day] = (int) $row->sends;
    $anysends = true;
}
$perday->close();

// Recent runs: one row per course, source, sender and moment.
$recent = $DB->get_records_sql("
    SELECT MIN(l.id) AS id, l.courseid, l.source, l.actorid, l.timecreated, c.fullname, c.category,
           COUNT(DISTINCT l.userid) AS students,
           SUM(CASE WHEN l.channel = 'email' AND l.success = 1 THEN 1 ELSE 0 END) AS emails,
           SUM(CASE WHEN l.channel = 'push' AND l.success = 1 THEN 1 ELSE 0 END) AS push,
           SUM(CASE WHEN l.success = 0 THEN 1 ELSE 0 END) AS failed
      FROM {local_notifystudents_log} l
      JOIN {course} c ON c.id = l.courseid
  GROUP BY l.courseid, l.source, l.actorid, l.timecreated, c.fullname, c.category
  ORDER BY l.timecreated DESC", [], 0, 6);

echo $OUTPUT->header();

// Status line: enabled, send hour, task runs.
$task = \core\task\manager::get_scheduled_task('\\local_notifystudents\\task\\send_scheduled');
$status = [];
$status[] = empty($config->enabled)
    ? ui::badge(get_string('dash_disabled', 'local_notifystudents'), 'danger')
    : ui::badge(get_string('dash_enabled', 'local_notifystudents'), 'success');
$status[] = ui::icon('fa-regular fa-clock') . get_string('dash_sendhour', 'local_notifystudents',
    sprintf('%02d:00', (int) ($config->sendhour ?? 0)));
if ($task) {
    $last = $task->get_last_run_time();
    $status[] = get_string('dash_lastrun', 'local_notifystudents', $last ? userdate($last, $datetime) : get_string('never'));
    $status[] = get_string('dash_nextrun', 'local_notifystudents', userdate($task->get_next_run_time(), $datetime));
}
$actions = $isadmin ? html_writer::link(new moodle_url('/local/notifystudents/category.php'),
    ui::icon('fa-solid fa-paper-plane') . get_string('runbycategory', 'local_notifystudents'),
    ['class' => 'btn btn-primary']) : '';
echo ui::header('dashboard', implode(' <span class="ns-sep" aria-hidden="true">·</span> ', $status), $actions);

// Stat cards.
echo html_writer::tag('h2', get_string('dash_last30', 'local_notifystudents'), ['class' => 'h6 text-muted mb-3']);
echo ui::stats([
    ui::stat(get_string('dash_students', 'local_notifystudents'), (int) $totals->students, 'fa-solid fa-user-graduate', 'info',
        $reporturl),
    ui::stat(get_string('total_emails', 'local_notifystudents'), (int) $totals->emails, 'fa-solid fa-envelope', 'info',
        new moodle_url($reporturl, ['channel' => 'email'])),
    ui::stat(get_string('total_push', 'local_notifystudents'), (int) $totals->push, 'fa-solid fa-bell', 'info',
        new moodle_url($reporturl, ['channel' => 'push'])),
    ui::stat(get_string('total_failed', 'local_notifystudents'), (int) $totals->failed, 'fa-solid fa-triangle-exclamation',
        $totals->failed ? 'danger' : 'neutral', new moodle_url($reporturl, ['status' => 'failed'])),
    ui::stat(get_string('total_activated', 'local_notifystudents'), (int) $totals->activated, 'fa-solid fa-user-check',
        'success'),
    ui::stat(get_string('dash_queued', 'local_notifystudents'), $queued, 'fa-solid fa-hourglass-half',
        $queued ? 'warning' : 'neutral'),
]);

// Starting soon: the summary, then the next few courses.
$sumitem = fn(string $key, int $value) => html_writer::div(
    html_writer::div($value, 'ns-sum-value') . html_writer::div(get_string('dash_sum_' . $key, 'local_notifystudents'),
        'text-muted small'), 'ns-sum-item');
$soonhtml = html_writer::div(
    $sumitem('total', $summary->total) . $sumitem('auto', $summary->auto) . $sumitem('manual', $summary->manual) .
    $sumitem('started', $summary->started), 'ns-summary');
if (!$soon) {
    $soonhtml .= ui::empty(get_string('dash_noupcoming', 'local_notifystudents'));
} else {
    $soonhtml .= upcoming::table($soon, $now);
}

// Chart: sends per day, with Moodle's own chart (and its accessible data table).
if (!$anysends) {
    $charthtml = ui::empty(get_string('dash_norecent', 'local_notifystudents'));
} else {
    $labels = [];
    $series = ['email' => [], 'push' => []];
    $today = (int) floor(($now + $offset) / DAYSECS);
    for ($d = $today - $days + 1; $d <= $today; $d++) {
        $labels[] = userdate($d * DAYSECS - $offset + 12 * HOURSECS, get_string('strftimedateshortmonthabbr', 'langconfig'));
        foreach ($series as $channel => $unused) {
            $series[$channel][] = $counts[$channel][$d] ?? 0;
        }
    }
    $chart = new \core\chart_bar();
    $chart->set_stacked(true);
    $chart->set_labels($labels);
    $chart->add_series(new \core\chart_series(get_string('channel_email', 'local_notifystudents'), $series['email']));
    $chart->add_series(new \core\chart_series(get_string('channel_push', 'local_notifystudents'), $series['push']));
    $chart->get_yaxis(0, true)->set_stepsize(1);
    $charthtml = $OUTPUT->render($chart);
}

// Recent sends.
if (!$recent) {
    $recenthtml = ui::empty(get_string('dash_norecent', 'local_notifystudents'));
} else {
    $actorids = array_filter(array_column($recent, 'actorid'));
    $actors = $actorids ? $DB->get_records_list('user', 'id', $actorids) : [];
    $items = '';
    foreach ($recent as $run) {
        $who = $run->actorid && isset($actors[$run->actorid]) ? ' · ' . s(fullname($actors[$run->actorid])) : '';
        $runcounts = get_string('dash_runcounts', 'local_notifystudents', $run);
        if ($run->failed) {
            $runcounts .= ' ' . ui::badge(get_string('dash_runfailed', 'local_notifystudents', $run->failed), 'danger');
        }
        $items .= html_writer::link(new moodle_url($reporturl, ['courseid' => $run->courseid]),
            html_writer::div(format_string($run->fullname), 'fw-bold font-weight-bold') .
            html_writer::div(get_string('source_' . $run->source, 'local_notifystudents') . $who . ' · ' .
                userdate($run->timecreated, $datetime), 'text-muted small') .
            html_writer::div($runcounts, 'small mt-1'),
            ['class' => 'list-group-item list-group-item-action']);
    }
    $recenthtml = html_writer::div($items, 'list-group list-group-flush');
}

// Category schedules.
$rules = $DB->get_records('local_notifystudents_cat', null, 'categoryid');
if (!$rules) {
    $ruleshtml = ui::empty(get_string('noschedules', 'local_notifystudents'));
} else {
    $items = '';
    foreach ($rules as $rule) {
        $channels = [];
        if ($rule->sendemail) {
            $channels[] = get_string('channel_email', 'local_notifystudents');
        }
        if ($rule->sendpush) {
            $channels[] = get_string('channel_push', 'local_notifystudents');
        }
        $detail = $rule->autosend
            ? get_string('dash_ruledetail', 'local_notifystudents', (object) [
                'days' => (int) $rule->daysbefore, 'channels' => implode(' + ', $channels) ?: '-'])
            : get_string('dash_auto_off', 'local_notifystudents');
        $items .= html_writer::div(
            html_writer::div(s($categories[$rule->categoryid] ?? $rule->categoryid), 'fw-bold font-weight-bold') .
            html_writer::div($detail, 'text-muted small'), 'list-group-item');
    }
    $ruleshtml = html_writer::div($items, 'list-group list-group-flush');
}

echo html_writer::div(
    html_writer::div(
        ui::card(get_string('dash_upcoming', 'local_notifystudents'), $soonhtml,
            ui::cardlink(new moodle_url($upcomingurl), get_string('dash_allupcoming', 'local_notifystudents')), true) .
        ui::card(get_string('dash_chart', 'local_notifystudents'), $charthtml),
        'col-lg-8'
    ) .
    html_writer::div(
        ui::card(get_string('dash_recent', 'local_notifystudents'), $recenthtml,
            ui::cardlink($reporturl, get_string('dash_viewall', 'local_notifystudents')), (bool) $recent) .
        ui::card(get_string('schedules', 'local_notifystudents'), $ruleshtml,
            $isadmin ? ui::cardlink(new moodle_url('/local/notifystudents/schedules.php'),
                get_string('dash_manage', 'local_notifystudents')) : '', (bool) $rules),
        'col-lg-4'
    ),
    'row'
);

echo ui::footer();
echo $OUTPUT->footer();
