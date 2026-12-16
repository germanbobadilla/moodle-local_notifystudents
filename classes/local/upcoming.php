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

namespace local_notifystudents\local;

/**
 * Courses that have not started yet and where each stands: whether automatic sending is on,
 * when it sends, and how many students are still to be notified.
 *
 * Listing and counting are single queries; the per-course status costs a few queries per course,
 * so callers only work it out for the page of courses they show.
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upcoming {
    /**
     * The WHERE clause for courses starting within the window.
     *
     * @param int $now Now.
     * @param int $days Window in days; 0 for every course that has not started.
     * @param int $categoryid Category, with its subcategories; 0 for all.
     * @param string $q Text in the course's full or short name.
     * @return array [sql, params]
     */
    protected static function where(int $now, int $days, int $categoryid = 0, string $q = ''): array {
        global $DB;
        $where = ['c.id <> :siteid', 'c.startdate > :now'];
        $params = ['siteid' => SITEID, 'now' => $now];
        if ($days > 0) {
            $where[] = 'c.startdate <= :until';
            $params['until'] = $now + $days * DAYSECS;
        }
        if ($categoryid) {
            $where[] = '(cc.id = :catid OR ' . $DB->sql_like('cc.path', ':catpath') . ')';
            $params['catid'] = $categoryid;
            $params['catpath'] = '%/' . $categoryid . '/%';
        }
        if ($q !== '') {
            $where[] = '(' . $DB->sql_like('c.fullname', ':q1', false) . ' OR ' . $DB->sql_like('c.shortname', ':q2', false) . ')';
            $params['q1'] = $params['q2'] = '%' . $DB->sql_like_escape($q) . '%';
        }
        return [implode(' AND ', $where), $params];
    }

    /**
     * One page of courses, soonest first.
     *
     * @param int $now Now.
     * @param int $days Window in days; 0 for every course that has not started.
     * @param int $categoryid Category, with its subcategories; 0 for all.
     * @param string $q Text in the course name.
     * @param int $from First row.
     * @param int $limit Rows.
     * @return array [courses, total]
     */
    public static function courses(int $now, int $days, int $categoryid = 0, string $q = '', int $from = 0,
            int $limit = 25): array {
        global $DB;
        [$where, $params] = self::where($now, $days, $categoryid, $q);
        $sql = "FROM {course} c JOIN {course_categories} cc ON cc.id = c.category WHERE $where";
        $total = $DB->count_records_sql("SELECT COUNT(1) $sql", $params);
        $courses = $DB->get_records_sql("SELECT c.* $sql ORDER BY c.startdate ASC, c.id ASC", $params, $from, $limit);
        return [$courses, $total];
    }

    /**
     * Counts for the dashboard, without working out each course's recipients: courses in the
     * window, how many have automatic sending on, and how many already have notifications for
     * their current start date.
     *
     * @param int $now Now.
     * @param int $days Window in days.
     * @return \stdClass total, auto, manual, started (some students notified)
     */
    public static function summary(int $now, int $days): \stdClass {
        global $DB;
        [$where, $params] = self::where($now, $days);
        $courses = $DB->get_records_sql("SELECT c.id, c.category FROM {course} c
            JOIN {course_categories} cc ON cc.id = c.category WHERE $where", $params);
        $summary = (object) ['total' => count($courses), 'auto' => 0, 'manual' => 0, 'started' => 0];
        if (!$courses) {
            return $summary;
        }
        foreach ($courses as $course) {
            $summary->{course_config::get((int) $course->id, (int) $course->category)->autosend ? 'auto' : 'manual'}++;
        }
        $summary->started = (int) $DB->count_records_sql("SELECT COUNT(DISTINCT c.id)
            FROM {course} c
            JOIN {course_categories} cc ON cc.id = c.category
            JOIN {local_notifystudents_log} l ON l.courseid = c.id AND l.startdate = c.startdate AND l.success = 1
           WHERE $where", $params);
        return $summary;
    }

    /**
     * Where one course stands.
     *
     * @param \stdClass $course The course record.
     * @param int $now Now.
     * @return \stdClass config, recipients (count), pending, state (off, nostudents, done, sending,
     *     scheduled), due, badge (HTML)
     */
    public static function status(\stdClass $course, int $now): \stdClass {
        $cfg = course_config::get((int) $course->id, (int) $course->category);
        $recipients = notifier::get_recipients($course, null, (bool) $cfg->activate);
        $notified = notifier::already_notified($course);
        $pending = 0;
        foreach (array_keys($recipients) as $uid) {
            if (($cfg->sendemail && empty($notified[$uid]['email'])) || ($cfg->sendpush && empty($notified[$uid]['push']))) {
                $pending++;
            }
        }
        $due = course_config::due_time((int) $course->startdate, (int) $cfg->daysbefore);
        $datetime = get_string('strftimedatetimeshort', 'langconfig');
        if (!$cfg->autosend) {
            $state = 'off';
            $badge = ui::badge(get_string('dash_auto_off', 'local_notifystudents'));
        } else if (!$recipients) {
            $state = 'nostudents';
            $badge = ui::badge(get_string('dash_auto_nostudents', 'local_notifystudents'), 'warning');
        } else if (!$pending) {
            $state = 'done';
            $badge = ui::badge(get_string('dash_auto_done', 'local_notifystudents'), 'success');
        } else if ($due <= $now) {
            $state = 'sending';
            $badge = ui::badge(get_string('dash_auto_sending', 'local_notifystudents', userdate($due, $datetime)), 'info');
        } else {
            $state = 'scheduled';
            $badge = ui::badge(get_string('dash_auto_from', 'local_notifystudents', userdate($due, $datetime)), 'info');
        }
        return (object) [
            'config' => $cfg,
            'recipients' => count($recipients),
            'pending' => $pending,
            'state' => $state,
            'due' => $due,
            'badge' => $badge,
        ];
    }

    /**
     * A table of courses with their status, for the dashboard and the Upcoming courses page.
     *
     * @param array $courses Course records.
     * @param int $now Now.
     * @return string HTML.
     */
    public static function table(array $courses, int $now): string {
        $categories = \core_course_category::make_categories_list();
        $dateonly = get_string('strftimedatefullshort', 'langconfig');
        $table = new \html_table();
        $table->head = [get_string('course'), get_string('startdate'), get_string('dash_automatic', 'local_notifystudents'),
            get_string('dash_settings', 'local_notifystudents'), get_string('dash_tonotify', 'local_notifystudents')];
        $table->attributes['class'] = 'table table-hover mb-0 ns-table';
        $table->colclasses = ['', 'text-nowrap', '', '', 'text-nowrap'];
        foreach ($courses as $course) {
            $status = self::status($course, $now);
            $table->data[] = [
                \html_writer::link(new \moodle_url('/local/notifystudents/course.php', ['id' => $course->id]),
                    format_string($course->fullname), ['class' => 'fw-bold font-weight-bold']) .
                    \html_writer::div(s($categories[$course->category] ?? ''), 'text-muted small'),
                userdate($course->startdate, $dateonly),
                $status->badge,
                ui::badge(get_string('source_' . $status->config->source . 'settings', 'local_notifystudents')),
                get_string('dash_pending', 'local_notifystudents', (object) [
                    'pending' => $status->pending, 'total' => $status->recipients]),
            ];
        }
        return \html_writer::div(\html_writer::table($table), 'table-responsive');
    }
}
