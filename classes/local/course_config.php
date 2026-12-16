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
 * A course's effective notification settings.
 *
 * The first that exists wins:
 *  1. the course's own settings (saved on its Notify students page);
 *  2. the schedule of the nearest category above the course (its own category, then the
 *     parent, then the grandparent, ...);
 *  3. the site defaults.
 *
 * The email subject and body fall back the same way, field by field: an empty course message
 * uses the category schedule's, and an empty one there uses the site template.
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_config {
    /** @var string Course settings table. */
    const TABLE = 'local_notifystudents_course';

    /** @var string Category schedules table. */
    const CATTABLE = 'local_notifystudents_cat';

    /** @var string[] The settings fields shared by courses and category schedules. */
    const FIELDS = ['autosend', 'daysbefore', 'sendemail', 'sendpush', 'activate'];

    /** @var array|null Category schedules keyed by category id, loaded once per request. */
    protected static $rules = null;

    /** @var array Category path cache, keyed by category id. */
    protected static $paths = [];

    /**
     * The effective settings for a course.
     *
     * Besides the settings fields, the result has: source (course, category or site),
     * rule (the category schedule that applies, or null), courserow (the course's own row, or
     * null), subject and body (the effective email templates).
     *
     * @param int $courseid The course id.
     * @param int|null $categoryid The course's category, if known (saves a query).
     * @return \stdClass
     */
    public static function get(int $courseid, ?int $categoryid = null): \stdClass {
        global $DB;

        $categoryid = $categoryid ?? (int) $DB->get_field('course', 'category', ['id' => $courseid]);
        $courserow = $DB->get_record(self::TABLE, ['courseid' => $courseid]) ?: null;
        return self::build($courseid, $categoryid, $courserow);
    }

    /**
     * The settings a course would have without its own: its nearest category schedule, or the
     * site defaults.
     *
     * @param int $courseid The course id.
     * @param int $categoryid The course's category.
     * @return \stdClass As get(), with courserow null.
     */
    public static function inherited(int $courseid, int $categoryid): \stdClass {
        return self::build($courseid, $categoryid, null);
    }

    /**
     * Whether saving these values would change nothing for a course that has no settings of its
     * own: the same settings as it inherits and no message of its own.
     *
     * @param \stdClass $inherited From inherited().
     * @param array $fields The values to save: FIELDS, subject and body.
     * @return bool
     */
    public static function same_as_inherited(\stdClass $inherited, array $fields): bool {
        foreach (self::FIELDS as $field) {
            if ((int) $fields[$field] !== (int) $inherited->{$field}) {
                return false;
            }
        }
        return trim((string) $fields['subject']) === '' && trim(strip_tags((string) $fields['body'])) === '';
    }

    /**
     * Work out the effective settings from the site, the category schedule and the course row.
     *
     * @param int $courseid The course id.
     * @param int $categoryid The course's category.
     * @param \stdClass|null $courserow The course's own row, if any.
     * @return \stdClass See get().
     */
    protected static function build(int $courseid, int $categoryid, ?\stdClass $courserow): \stdClass {
        $site = get_config('local_notifystudents');
        $rule = self::rule_for_category($categoryid);

        $config = (object) [
            'courseid' => $courseid,
            'autosend' => (int) !empty($site->autodefault),
            'daysbefore' => (int) ($site->daysbefore ?? 7),
            'sendemail' => (int) !empty($site->defaultemail),
            'sendpush' => (int) !empty($site->defaultpush),
            'activate' => (int) !empty($site->defaultactivate),
            'source' => 'site',
            'rule' => $rule,
            'courserow' => $courserow,
        ];
        foreach ([$rule, $courserow] as $level => $row) {
            if ($row) {
                foreach (self::FIELDS as $field) {
                    $config->{$field} = (int) $row->{$field};
                }
                $config->source = $level ? 'course' : 'category';
            }
        }

        $config->subject = (string) ($site->emailsubject ?? '');
        $config->body = (string) ($site->emailbody ?? '');
        foreach ([$rule, $courserow] as $row) {
            if ($row && trim((string) $row->subject) !== '') {
                $config->subject = $row->subject;
            }
            if ($row && trim(strip_tags((string) $row->body)) !== '') {
                $config->body = $row->body;
            }
        }
        return $config;
    }

    /**
     * Save a course's own settings, creating its row if needed.
     *
     * @param int $courseid The course id.
     * @param array $fields Field => value pairs to set.
     * @return void
     */
    public static function save(int $courseid, array $fields): void {
        global $DB, $USER;

        $record = $DB->get_record(self::TABLE, ['courseid' => $courseid]) ?: (object) ['courseid' => $courseid];
        foreach ($fields as $name => $value) {
            $record->{$name} = $value;
        }
        $record->usermodified = (int) ($USER->id ?? 0);
        $record->timemodified = time();
        if (empty($record->id)) {
            $DB->insert_record(self::TABLE, $record);
        } else {
            $DB->update_record(self::TABLE, $record);
        }
    }

    /**
     * Remove a course's own settings, so it follows its category schedule or the site defaults.
     *
     * @param int $courseid The course id.
     * @return void
     */
    public static function reset(int $courseid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['courseid' => $courseid]);
    }

    /**
     * The schedule of the nearest category at or above a category, or null.
     *
     * @param int $categoryid The category.
     * @return \stdClass|null
     */
    public static function rule_for_category(int $categoryid): ?\stdClass {
        global $DB;

        if (self::$rules === null) {
            self::$rules = $DB->get_records(self::CATTABLE, null, '', '*');
            self::$rules = array_column(self::$rules, null, 'categoryid');
        }
        if (!self::$rules || !$categoryid) {
            return null;
        }
        if (!isset(self::$paths[$categoryid])) {
            self::$paths[$categoryid] = (string) $DB->get_field('course_categories', 'path', ['id' => $categoryid]);
        }
        $ids = array_reverse(array_filter(explode('/', self::$paths[$categoryid])));
        foreach ($ids as $id) {
            if (isset(self::$rules[(int) $id])) {
                return self::$rules[(int) $id];
            }
        }
        return null;
    }

    /**
     * Forget the cached category schedules (after one is added, changed or deleted).
     *
     * @return void
     */
    public static function reset_cache(): void {
        self::$rules = null;
        self::$paths = [];
    }

    /**
     * The largest "days before" in use anywhere, so the scheduled task knows how far ahead to look.
     *
     * @return int
     */
    public static function max_days_before(): int {
        global $DB;
        return max(
            (int) get_config('local_notifystudents', 'daysbefore'),
            (int) $DB->get_field_sql('SELECT MAX(daysbefore) FROM {' . self::TABLE . '}'),
            (int) $DB->get_field_sql('SELECT MAX(daysbefore) FROM {' . self::CATTABLE . '}')
        );
    }

    /**
     * When the automatic notification for a course is due, in the server's time zone: the
     * "Send at" hour of the day that is daysbefore days before the start date, but never later
     * than an hour before the start.
     *
     * @param int $startdate The course start date.
     * @param int $daysbefore Days before the start.
     * @return int Timestamp.
     */
    public static function due_time(int $startdate, int $daysbefore): int {
        $hour = (int) get_config('local_notifystudents', 'sendhour');
        $date = new \DateTime('@' . $startdate);
        $date->setTimezone(\core_date::get_server_timezone_object());
        $date->modify('-' . max(0, $daysbefore) . ' days');
        $date->setTime($hour, 0);
        // With few days before and a late "Send at", the hour can fall after the start (e.g. 0 days,
        // 09:00, a course starting at 00:00), and the task only sends before a course starts. Send
        // in the hour before the start instead.
        return min($date->getTimestamp(), $startdate - HOURSECS);
    }
}
