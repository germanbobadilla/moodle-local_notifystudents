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

namespace local_notifystudents\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Run by category: pick a category (its subcategories are included), which courses, and how.
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class category_form extends \moodleform {
    /**
     * Form definition.
     *
     * @return void
     */
    protected function definition(): void {
        $mform = $this->_form;
        $config = get_config('local_notifystudents');

        $mform->addElement('autocomplete', 'categoryid', get_string('category'),
            \core_course_category::make_categories_list());
        $mform->addRule('categoryid', null, 'required', null, 'client');
        $mform->addHelpButton('categoryid', 'categoryid', 'local_notifystudents');

        $mform->addElement('select', 'scope', get_string('scope', 'local_notifystudents'), [
            'window' => get_string('scope_window', 'local_notifystudents'),
            'upcoming' => get_string('scope_upcoming', 'local_notifystudents'),
        ]);

        $mform->addElement('text', 'days', get_string('scope_days', 'local_notifystudents'), ['size' => 4]);
        $mform->setType('days', PARAM_INT);
        $mform->setDefault('days', (int) ($config->daysbefore ?? 7));
        $mform->hideIf('days', 'scope', 'neq', 'window');

        $mform->addElement('advcheckbox', 'sendemail', get_string('sendemail', 'local_notifystudents'));
        $mform->setDefault('sendemail', (int) !empty($config->defaultemail));
        $mform->addElement('advcheckbox', 'sendpush', get_string('sendpush', 'local_notifystudents'));
        $mform->setDefault('sendpush', (int) !empty($config->defaultpush));
        $mform->addElement('advcheckbox', 'activate', get_string('activate', 'local_notifystudents'),
            get_string('activate_label', 'local_notifystudents'));
        $mform->setDefault('activate', (int) !empty($config->defaultactivate));
        $mform->addElement('advcheckbox', 'resend', get_string('resend', 'local_notifystudents'),
            get_string('resend_label', 'local_notifystudents'));
        $mform->addHelpButton('resend', 'resend', 'local_notifystudents');

        $buttons = [
            $mform->createElement('submit', 'preview', get_string('preview', 'local_notifystudents')),
            $mform->createElement('submit', 'queue', get_string('queue', 'local_notifystudents')),
        ];
        $mform->addGroup($buttons, 'buttonar', '', ' ', false);
    }
}
