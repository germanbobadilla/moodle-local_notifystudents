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
 * Global settings for the Notify Students plugin. Site administrators only.
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// One visible entry under Users > Accounts: the dashboard. The other pages are hidden from the
// admin tree and reached through the plugin's own tab bar (see \local_notifystudents\local\ui).
$canviewreport = $hassiteconfig || has_capability('local/notifystudents:viewreport', context_system::instance());
if ($canviewreport) {
    $ADMIN->add('accounts', new admin_externalpage(
        'local_notifystudents',
        get_string('pluginname', 'local_notifystudents'),
        new moodle_url('/local/notifystudents/index.php'),
        'local/notifystudents:viewreport'
    ));
    $ADMIN->add('accounts', new admin_externalpage(
        'local_notifystudents_report',
        get_string('pagetitle', 'local_notifystudents', get_string('report', 'local_notifystudents')),
        new moodle_url('/local/notifystudents/report.php'),
        'local/notifystudents:viewreport',
        true
    ));
    $ADMIN->add('accounts', new admin_externalpage(
        'local_notifystudents_upcoming',
        get_string('pagetitle', 'local_notifystudents', get_string('upcomingcourses', 'local_notifystudents')),
        new moodle_url('/local/notifystudents/upcoming.php'),
        'local/notifystudents:viewreport',
        true
    ));
}

if ($hassiteconfig) {
    $settings = new admin_settingpage(
        'local_notifystudents_settings',
        get_string('pagetitle', 'local_notifystudents', get_string('settings', 'local_notifystudents')),
        'moodle/site:config',
        true
    );
    $ADMIN->add('accounts', $settings);

    $ADMIN->add('accounts', new admin_externalpage(
        'local_notifystudents_schedules',
        get_string('pagetitle', 'local_notifystudents', get_string('schedules', 'local_notifystudents')),
        new moodle_url('/local/notifystudents/schedules.php'),
        'moodle/site:config',
        true
    ));

    $ADMIN->add('accounts', new admin_externalpage(
        'local_notifystudents_category',
        get_string('pagetitle', 'local_notifystudents', get_string('runbycategory', 'local_notifystudents')),
        new moodle_url('/local/notifystudents/category.php'),
        'moodle/site:config',
        true
    ));

    if ($ADMIN->fulltree) {
        // The plugin's tab bar on top of the settings form.
        $settings->add(new admin_setting_heading(
            'local_notifystudents/nav',
            '',
            \local_notifystudents\local\ui::nav_only('settings')
        ));

        // Access.
        $settings->add(new admin_setting_heading(
            'local_notifystudents/accessheading',
            get_string('accessheading', 'local_notifystudents'),
            ''
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_notifystudents/enabled',
            get_string('enabled', 'local_notifystudents'),
            get_string('enabled_desc', 'local_notifystudents'),
            1
        ));
        $settings->add(new admin_setting_pickroles(
            'local_notifystudents/allowedroles',
            get_string('allowedroles', 'local_notifystudents'),
            get_string('allowedroles_desc', 'local_notifystudents'),
            ['editingteacher', 'manager']
        ));
        $settings->add(new admin_setting_pickroles(
            'local_notifystudents/enrolroles',
            get_string('enrolroles', 'local_notifystudents'),
            get_string('enrolroles_desc', 'local_notifystudents'),
            ['manager']
        ));

        // Recipients.
        $settings->add(new admin_setting_heading(
            'local_notifystudents/recipientsheading',
            get_string('recipientsheading', 'local_notifystudents'),
            ''
        ));
        $settings->add(new admin_setting_pickroles(
            'local_notifystudents/studentroles',
            get_string('studentroles', 'local_notifystudents'),
            get_string('studentroles_desc', 'local_notifystudents'),
            ['student']
        ));
        $settings->add(new admin_setting_configselect(
            'local_notifystudents/recipientstatus',
            get_string('recipientstatus', 'local_notifystudents'),
            get_string('recipientstatus_desc', 'local_notifystudents'),
            'both',
            [
                'both' => get_string('status_both', 'local_notifystudents'),
                'active' => get_string('status_activeonly', 'local_notifystudents'),
                'notcurrent' => get_string('status_notcurrentonly', 'local_notifystudents'),
            ]
        ));

        // Schedule.
        $settings->add(new admin_setting_heading(
            'local_notifystudents/scheduleheading',
            get_string('scheduleheading', 'local_notifystudents'),
            get_string('scheduleheading_desc', 'local_notifystudents')
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_notifystudents/autodefault',
            get_string('autodefault', 'local_notifystudents'),
            get_string('autodefault_desc', 'local_notifystudents'),
            0
        ));
        $settings->add(new admin_setting_configtext(
            'local_notifystudents/daysbefore',
            get_string('daysbefore', 'local_notifystudents'),
            get_string('daysbefore_desc', 'local_notifystudents'),
            7,
            // 0 to 365, as on the course and category schedule forms.
            '/^(36[0-5]|3[0-5][0-9]|[12]?[0-9]?[0-9])$/'
        ));
        $hours = [];
        for ($h = 0; $h < 24; $h++) {
            $hours[$h] = sprintf('%02d:00', $h);
        }
        $settings->add(new admin_setting_configselect(
            'local_notifystudents/sendhour',
            get_string('sendhour', 'local_notifystudents'),
            get_string('sendhour_desc', 'local_notifystudents'),
            0,
            $hours
        ));

        // Default channels and options for new courses.
        $settings->add(new admin_setting_heading(
            'local_notifystudents/defaultsheading',
            get_string('defaultsheading', 'local_notifystudents'),
            get_string('defaultsheading_desc', 'local_notifystudents')
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_notifystudents/defaultemail',
            get_string('sendemail', 'local_notifystudents'),
            '',
            1
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_notifystudents/defaultpush',
            get_string('sendpush', 'local_notifystudents'),
            get_string('sendpush_desc', 'local_notifystudents'),
            1
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_notifystudents/defaultactivate',
            get_string('activate', 'local_notifystudents'),
            get_string('activate_desc', 'local_notifystudents'),
            0
        ));

        // Templates.
        $settings->add(new admin_setting_heading(
            'local_notifystudents/templatesheading',
            get_string('templatesheading', 'local_notifystudents'),
            get_string('placeholders_desc', 'local_notifystudents')
        ));
        $settings->add(new admin_setting_configtext(
            'local_notifystudents/emailsubject',
            get_string('emailsubject', 'local_notifystudents'),
            '',
            get_string('emailsubject_default', 'local_notifystudents'),
            PARAM_TEXT
        ));
        $settings->add(new admin_setting_confightmleditor(
            'local_notifystudents/emailbody',
            get_string('emailbody', 'local_notifystudents'),
            get_string('emailbody_desc', 'local_notifystudents'),
            get_string('emailbody_default', 'local_notifystudents'),
            PARAM_RAW
        ));
        $settings->add(new admin_setting_configtextarea(
            'local_notifystudents/pushbody',
            get_string('pushbody', 'local_notifystudents'),
            get_string('pushbody_desc', 'local_notifystudents'),
            get_string('pushbody_default', 'local_notifystudents'),
            PARAM_TEXT
        ));
    }
}
