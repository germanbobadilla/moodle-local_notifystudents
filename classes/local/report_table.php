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
 * The "Sent notifications" dashboard table: one row per student and send (course, moment, source
 * and sender), with the channels of that send together, e.g. "Email, Push". Filtered by category
 * (with subcategories), course, student, channel, source, result and date.
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_table extends \core_table\sql_table {
    /** @var array Category id => full path name. */
    protected $categories;

    /** @var string Date-time format. */
    protected $format;

    /**
     * Build the table.
     *
     * @param array $filters The filters (see where()).
     * @param \moodle_url $baseurl The page URL with the filters.
     */
    public function __construct(array $filters, \moodle_url $baseurl) {
        global $DB;
        parent::__construct('local_notifystudents_report');

        $this->categories = \core_course_category::make_categories_list();
        $this->format = get_string('strftimedatetimeshort', 'langconfig');

        $columns = [
            'timecreated' => get_string('time'),
            'student' => get_string('user'),
            'email' => get_string('email'),
            'coursename' => get_string('course'),
            'category' => get_string('category'),
            'startdate' => get_string('startdate'),
            'channel' => get_string('channel', 'local_notifystudents'),
            'source' => get_string('source', 'local_notifystudents'),
            'success' => get_string('status'),
            'actor' => get_string('sentby', 'local_notifystudents'),
        ];
        $this->define_columns(array_keys($columns));
        $this->define_headers(array_values($columns));
        $this->define_baseurl($baseurl);
        $this->sortable(true, 'timecreated', SORT_DESC);
        $this->no_sorting('category');
        $this->no_sorting('actor');
        $this->no_sorting('channel');
        $this->no_sorting('success');
        $this->set_attribute('class', 'generaltable table-sm');

        $student = \core_user\fields::for_name()->get_sql('u', false, '', '', false);
        $actor = \core_user\fields::for_name()->get_sql('a', false, 'actor', '', false);
        [$grouped, $params] = self::grouped($filters);
        [$outer, $outerparams] = self::outer($filters);
        $sortname = $DB->sql_concat('u.firstname', "' '", 'u.lastname');
        $this->set_sql(
            "g.*, c.fullname AS coursename, c.category, {$sortname} AS student, {$student->selects}, {$actor->selects}",
            "($grouped) g
             JOIN {course} c ON c.id = g.courseid
             LEFT JOIN {user} u ON u.id = g.userid
             LEFT JOIN {user} a ON a.id = g.actorid",
            $outer,
            $params + $outerparams
        );
        $this->set_count_sql("SELECT COUNT(1) FROM ($grouped) g WHERE $outer", $params + $outerparams);
    }

    /**
     * The log grouped into one row per student and send, with per-channel counts.
     *
     * @param array $filters The filters; channel and result are applied by outer().
     * @return array [sql, params]
     */
    protected static function grouped(array $filters): array {
        [$where, $params] = self::where(array_diff_key($filters, ['channel' => 1, 'status' => 1]));
        $sum = fn(string $condition) => "SUM(CASE WHEN $condition THEN 1 ELSE 0 END)";
        $sql = "SELECT MIN(l.id) AS id, l.courseid, l.userid, l.timecreated, l.source, l.actorid, l.startdate,
                       MAX(l.email) AS email, MAX(l.activated) AS activated,
                       {$sum("l.channel = 'email' AND l.success = 1")} AS emailsent,
                       {$sum("l.channel = 'email' AND l.success = 0")} AS emailfailed,
                       {$sum("l.channel = 'push' AND l.success = 1")} AS pushsent,
                       {$sum("l.channel = 'push' AND l.success = 0")} AS pushfailed,
                       {$sum("l.success = 0")} AS failed
                  FROM {local_notifystudents_log} l
                  JOIN {course} c ON c.id = l.courseid
             LEFT JOIN {user} u ON u.id = l.userid
                 WHERE $where
              GROUP BY l.courseid, l.userid, l.timecreated, l.source, l.actorid, l.startdate";
        return [$sql, $params];
    }

    /**
     * Channel and result filters on the grouped rows: a send matches the channel when it used it,
     * and counts as failed when any of its channels failed.
     *
     * @param array $filters The filters.
     * @return array [sql, params]
     */
    protected static function outer(array $filters): array {
        $where = ['1 = 1'];
        $channel = $filters['channel'] ?? '';
        if ($channel === 'email' || $channel === 'push') {
            $where[] = "(g.{$channel}sent + g.{$channel}failed) > 0";
        } else if ($channel === 'none') {
            $where[] = '(g.emailsent + g.emailfailed + g.pushsent + g.pushfailed) = 0';
        }
        if (($filters['status'] ?? '') !== '') {
            $where[] = $filters['status'] === 'sent' ? 'g.failed = 0' : 'g.failed > 0';
        }
        return [implode(' AND ', $where), []];
    }

    /**
     * SQL WHERE for the filters. The log is aliased l, its course c and the student u.
     *
     * @param array $filters categoryid, courseid, q, channel, source, status, from, to.
     * @return array [sql, params]
     */
    public static function where(array $filters): array {
        global $DB;

        $where = ['1 = 1'];
        $params = [];
        if (!empty($filters['categoryid'])) {
            $category = \core_course_category::get((int) $filters['categoryid'], IGNORE_MISSING, true);
            $ids = $category ? array_merge([$category->id], $category->get_all_children_ids()) : [0];
            [$insql, $inparams] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'cat');
            $where[] = "c.category $insql";
            $params += $inparams;
        }
        if (!empty($filters['courseid'])) {
            $where[] = 'l.courseid = :courseid';
            $params['courseid'] = (int) $filters['courseid'];
        }
        if (!empty($filters['q'])) {
            $like = '%' . $DB->sql_like_escape($filters['q']) . '%';
            $fullname = $DB->sql_concat('u.firstname', "' '", 'u.lastname');
            $where[] = '(' . $DB->sql_like('l.email', ':q1', false) . ' OR ' . $DB->sql_like($fullname, ':q2', false) . ')';
            $params['q1'] = $like;
            $params['q2'] = $like;
        }
        if (!empty($filters['channel'])) {
            $where[] = 'l.channel = :channel';
            $params['channel'] = $filters['channel'];
        }
        if (!empty($filters['source'])) {
            $where[] = 'l.source = :source';
            $params['source'] = $filters['source'];
        }
        if (($filters['status'] ?? '') !== '') {
            $where[] = 'l.success = :success';
            $params['success'] = $filters['status'] === 'sent' ? 1 : 0;
        }
        if (!empty($filters['from'])) {
            $where[] = 'l.timecreated >= :from';
            $params['from'] = (int) $filters['from'];
        }
        if (!empty($filters['to'])) {
            $where[] = 'l.timecreated < :to';
            $params['to'] = (int) $filters['to'] + DAYSECS;
        }
        return [implode(' AND ', $where), $params];
    }

    /**
     * Time column.
     *
     * @param \stdClass $row The row.
     * @return string
     */
    public function col_timecreated($row): string {
        return userdate($row->timecreated, $this->format);
    }

    /**
     * Student column.
     *
     * @param \stdClass $row The row.
     * @return string
     */
    public function col_student($row): string {
        $name = fullname($row);
        if ($this->is_downloading()) {
            return $name;
        }
        return \html_writer::link(new \moodle_url('/user/view.php', ['id' => $row->userid, 'course' => $row->courseid]), $name);
    }

    /**
     * Course column.
     *
     * @param \stdClass $row The row.
     * @return string
     */
    public function col_coursename($row): string {
        $name = format_string($row->coursename);
        if ($this->is_downloading()) {
            return $name;
        }
        return \html_writer::link(new \moodle_url('/local/notifystudents/course.php', ['id' => $row->courseid]), $name);
    }

    /**
     * Category column (full path).
     *
     * @param \stdClass $row The row.
     * @return string
     */
    public function col_category($row): string {
        return s($this->categories[$row->category] ?? '');
    }

    /**
     * Course start date the notice was about.
     *
     * @param \stdClass $row The row.
     * @return string
     */
    public function col_startdate($row): string {
        return $row->startdate ? userdate($row->startdate, get_string('strftimedatefullshort', 'langconfig')) : '-';
    }

    /**
     * Channel column: every channel of the send, e.g. "Email, Push".
     *
     * @param \stdClass $row The row.
     * @return string
     */
    public function col_channel($row): string {
        $channels = [];
        foreach (['email', 'push'] as $channel) {
            if ($row->{$channel . 'sent'} || $row->{$channel . 'failed'}) {
                $channels[] = get_string('channel_' . $channel, 'local_notifystudents');
            }
        }
        return $channels ? implode(', ', $channels) : get_string('channel_none', 'local_notifystudents');
    }

    /**
     * Source column.
     *
     * @param \stdClass $row The row.
     * @return string
     */
    public function col_source($row): string {
        return get_string('source_' . $row->source, 'local_notifystudents');
    }

    /**
     * Result column.
     *
     * @param \stdClass $row The row.
     * @return string
     */
    public function col_success($row): string {
        $failed = [];
        foreach (['email', 'push'] as $channel) {
            if ($row->{$channel . 'failed'}) {
                $failed[] = get_string('channel_' . $channel, 'local_notifystudents');
            }
        }
        $parts = [];
        if (!$failed || $row->emailsent || $row->pushsent) {
            $parts[] = [get_string('sent', 'local_notifystudents'), 'success'];
        }
        if ($failed) {
            $parts[] = [get_string('failedon', 'local_notifystudents', implode(', ', $failed)), 'danger'];
        }
        if ($row->activated) {
            $parts[] = [get_string('activated', 'local_notifystudents'), 'info'];
        }
        if ($this->is_downloading()) {
            return implode(' · ', array_column($parts, 0));
        }
        return implode(' ', array_map(fn($part) => ui::badge($part[0], $part[1]), $parts));
    }

    /**
     * Sent by column.
     *
     * @param \stdClass $row The row.
     * @return string
     */
    public function col_actor($row): string {
        if (!$row->actorid) {
            return get_string('source_auto', 'local_notifystudents');
        }
        $actor = username_load_fields_from_object(new \stdClass(), $row, 'actor');
        return fullname($actor);
    }
}
