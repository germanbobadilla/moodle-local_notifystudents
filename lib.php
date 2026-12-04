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
 * Callbacks for the Notify Students plugin.
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Add "Notify students" to the course's "More" menu for users who can use it.
 *
 * @param navigation_node $navigation The course settings node.
 * @param stdClass $course The course.
 * @param context_course $context The course context.
 * @return void
 */
function local_notifystudents_extend_navigation_course(navigation_node $navigation, stdClass $course,
        context_course $context): void {
    if (!\local_notifystudents\local\access::can_use($context)) {
        return;
    }
    $navigation->add(
        get_string('pluginname', 'local_notifystudents'),
        new moodle_url('/local/notifystudents/course.php', ['id' => $course->id]),
        navigation_node::TYPE_SETTING,
        null,
        'local_notifystudents',
        new pix_icon('i/email', '')
    );
}

/**
 * Put the plugin's inner admin pages under the dashboard in the breadcrumb, so it reads
 * "Accounts › Notify students › Sent notifications" instead of skipping the dashboard.
 *
 * Only the page being viewed is moved; the pages are hidden in the admin tree either way.
 *
 * @param settings_navigation $settingsnav The settings navigation.
 * @param context $context The page context.
 * @return void
 */
function local_notifystudents_extend_settings_navigation(settings_navigation $settingsnav, context $context): void {
    global $PAGE;
    $dashboard = $settingsnav->find('local_notifystudents', navigation_node::TYPE_SETTING);
    if (!$dashboard) {
        return;
    }
    $pages = [
        'local_notifystudents_upcoming' => 'upcomingcourses',
        'local_notifystudents_report' => 'report',
        'local_notifystudents_schedules' => 'schedules',
        'local_notifystudents_category' => 'runbycategory',
        'local_notifystudents_settings' => 'settings',
    ];
    foreach ($pages as $key => $string) {
        $node = $settingsnav->find($key, navigation_node::TYPE_SETTING);
        if (!$node || $node->parent === $dashboard) {
            continue;
        }
        // Filtered or paged views carry query parameters, so compare the bare URL too.
        $current = $node->isactive || ($node->action instanceof moodle_url && !$node->action->params()
            && $node->action->out_omit_querystring() === $PAGE->url->out_omit_querystring());
        if (!$current) {
            continue;
        }
        $node->remove();
        $node->text = get_string($string, 'local_notifystudents');
        $dashboard->add_node($node);
    }
}
