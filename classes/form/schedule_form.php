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
 * A saved category schedule: the settings every course in the category (and its subcategories)
 * uses, unless the course has its own.
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class schedule_form extends \moodleform {
    /**
     * Form definition.
     *
     * @return void
     */
    protected function definition(): void {
        global $DB;

        $mform = $this->_form;
        $id = (int) ($this->_customdata['id'] ?? 0);

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        // A category can have one schedule: leave out those already taken (except this one's).
        $taken = $DB->get_fieldset_select('local_notifystudents_cat', 'categoryid', 'id <> :id', ['id' => $id]);
        $categories = array_diff_key(\core_course_category::make_categories_list(), array_flip($taken));
        $mform->addElement('autocomplete', 'categoryid', get_string('category'), $categories);
        $mform->addRule('categoryid', null, 'required', null, 'client');
        $mform->addHelpButton('categoryid', 'schedulecategory', 'local_notifystudents');

        $mform->addElement('advcheckbox', 'autosend', get_string('autosend', 'local_notifystudents'),
            get_string('autosend_label', 'local_notifystudents'));
        $mform->setDefault('autosend', 1);
        $mform->addElement('text', 'daysbefore', get_string('daysbefore', 'local_notifystudents'), ['size' => 4]);
        $mform->setType('daysbefore', PARAM_INT);
        $mform->setDefault('daysbefore', (int) get_config('local_notifystudents', 'daysbefore'));
        $mform->addHelpButton('daysbefore', 'daysbefore', 'local_notifystudents');

        $mform->addElement('advcheckbox', 'sendemail', get_string('sendemail', 'local_notifystudents'));
        $mform->setDefault('sendemail', 1);
        $mform->addElement('advcheckbox', 'sendpush', get_string('sendpush', 'local_notifystudents'));
        $mform->setDefault('sendpush', 1);
        $mform->addElement('advcheckbox', 'activate', get_string('activate', 'local_notifystudents'),
            get_string('activate_label', 'local_notifystudents'));
        $mform->addHelpButton('activate', 'activate', 'local_notifystudents');

        $mform->addElement('header', 'messageheader', get_string('messageheader', 'local_notifystudents'));
        $mform->addElement('static', 'placeholders', '', get_string('placeholders_desc', 'local_notifystudents'));
        $mform->addElement('text', 'subject', get_string('emailsubject', 'local_notifystudents'), ['size' => 60]);
        $mform->setType('subject', PARAM_TEXT);
        $mform->addHelpButton('subject', 'categoryoverride', 'local_notifystudents');
        $mform->addElement('editor', 'body', get_string('emailbody', 'local_notifystudents'), ['rows' => 12],
            ['maxfiles' => 0]);
        $mform->setType('body', PARAM_RAW);
        $mform->addHelpButton('body', 'categoryoverride', 'local_notifystudents');

        $this->add_action_buttons();
    }

    /**
     * Validation.
     *
     * @param array $data Submitted data.
     * @param array $files Files.
     * @return array Errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if ((int) $data['daysbefore'] < 0 || (int) $data['daysbefore'] > 365) {
            $errors['daysbefore'] = get_string('daysbefore_error', 'local_notifystudents');
        }
        return $errors;
    }
}
