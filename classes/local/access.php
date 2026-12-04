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
 * Who may see and use the plugin in a course.
 *
 * Site admins always can. Anyone else needs the capability for the action and, when the
 * "Allowed roles" setting is not empty, one of those roles in the course (or in a category or
 * system context above it):
 *
 * - view: open the course page (local/notifystudents:view).
 * - manage: change the course's settings (local/notifystudents:manage).
 * - send: Send now (local/notifystudents:send).
 * - enrol: enrol students and notify them (local/notifystudents:enrol), which also needs one of
 *   the "Roles that can enrol" when that setting is not empty.
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class access {
    /**
     * Whether a user may do something with the plugin in a course.
     *
     * @param string $action view, manage, send or enrol.
     * @param \context_course $context The course context.
     * @param int|null $userid The user; null = current user.
     * @return bool
     */
    public static function can(string $action, \context_course $context, ?int $userid = null): bool {
        global $USER;

        $userid = $userid ?? (int) $USER->id;
        if (!get_config('local_notifystudents', 'enabled') || $context->instanceid == SITEID) {
            return false;
        }
        if (is_siteadmin($userid)) {
            return true;
        }
        if (!has_capability('local/notifystudents:view', $context, $userid)
                || !has_capability('local/notifystudents:' . $action, $context, $userid)
                || !self::has_role('allowedroles', $context, $userid)) {
            return false;
        }
        return $action !== 'enrol' || self::has_role('enrolroles', $context, $userid);
    }

    /**
     * Whether a user can open the plugin's course page.
     *
     * @param \context_course $context The course context.
     * @param int|null $userid The user; null = current user.
     * @return bool
     */
    public static function can_use(\context_course $context, ?int $userid = null): bool {
        return self::can('view', $context, $userid);
    }

    /**
     * Throw if the current user may not do something in the course.
     *
     * @param \context_course $context The course context.
     * @param string $action view, manage, send or enrol.
     * @return void
     * @throws \required_capability_exception
     */
    public static function require_use(\context_course $context, string $action = 'view'): void {
        if (!self::can($action, $context)) {
            throw new \required_capability_exception($context, 'local/notifystudents:' . $action, 'nopermissions', '');
        }
    }

    /**
     * Whether the user holds one of the roles in a role setting, in the course or above it.
     * An empty setting allows everyone.
     *
     * @param string $setting allowedroles or enrolroles.
     * @param \context_course $context The course context.
     * @param int $userid The user.
     * @return bool
     */
    protected static function has_role(string $setting, \context_course $context, int $userid): bool {
        $allowed = self::role_ids($setting);
        if (empty($allowed)) {
            return true;
        }
        foreach (get_user_roles($context, $userid, true) as $assignment) {
            if (in_array((int) $assignment->roleid, $allowed, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Role ids stored in a multiselect setting.
     *
     * @param string $name The setting name.
     * @return int[]
     */
    public static function role_ids(string $name): array {
        $value = (string) get_config('local_notifystudents', $name);
        if ($value === '') {
            return [];
        }
        return array_values(array_filter(array_map('intval', explode(',', $value))));
    }
}
