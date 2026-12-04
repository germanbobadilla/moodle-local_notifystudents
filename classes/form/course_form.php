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
 * A course's notification settings, with "Save" and "Send now" buttons. The course message is
 * plain text; the email layout adds the course, its start date and a button. Custom data:
 * readonly (no manage permission: shown frozen, no buttons), cansend (show "Send now"),
 * previewurl (link to the email preview).
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_form extends \moodleform {
    /**
     * Form definition.
     *
     * @return void
     */
    protected function definition(): void {
        $mform = $this->_form;

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        $mform->addElement('header', 'whenheader', get_string('whenheader', 'local_notifystudents'));
        $mform->setExpanded('whenheader');

        $mform->addElement('advcheckbox', 'autosend', get_string('autosend', 'local_notifystudents'),
            get_string('autosend_label', 'local_notifystudents'));
        $mform->addHelpButton('autosend', 'autosend', 'local_notifystudents');

        $mform->addElement('text', 'daysbefore', get_string('daysbefore', 'local_notifystudents'), ['size' => 4]);
        $mform->setType('daysbefore', PARAM_INT);
        $mform->addRule('daysbefore', null, 'numeric', null, 'client');
        $mform->addHelpButton('daysbefore', 'daysbefore', 'local_notifystudents');

        $mform->addElement('header', 'howheader', get_string('howheader', 'local_notifystudents'));
        $mform->setExpanded('howheader');

        $mform->addElement('advcheckbox', 'sendemail', get_string('sendemail', 'local_notifystudents'));
        $mform->addElement('advcheckbox', 'sendpush', get_string('sendpush', 'local_notifystudents'));
        $mform->addHelpButton('sendpush', 'sendpush', 'local_notifystudents');
        $mform->addElement('advcheckbox', 'activate', get_string('activate', 'local_notifystudents'),
            get_string('activate_label', 'local_notifystudents'));
        $mform->addHelpButton('activate', 'activate', 'local_notifystudents');

        $mform->addElement('header', 'messageheader', get_string('messageheader', 'local_notifystudents'));
        $mform->addElement('static', 'placeholders', '', get_string('placeholders_desc', 'local_notifystudents'));
        $mform->addElement('text', 'subject', get_string('emailsubject', 'local_notifystudents'), ['size' => 60]);
        $mform->setType('subject', PARAM_TEXT);
        $mform->addHelpButton('subject', 'courseoverride', 'local_notifystudents');
        $mform->addElement('textarea', 'message', get_string('coursemessage', 'local_notifystudents'),
            ['rows' => 8, 'cols' => 60, 'placeholder' => get_string('coursemessage_placeholder', 'local_notifystudents')]);
        $mform->setType('message', PARAM_RAW);
        $mform->addHelpButton('message', 'coursemessage', 'local_notifystudents');
        if (!empty($this->_customdata['previewurl'])) {
            $mform->addElement('static', 'previewlink', '', \html_writer::link($this->_customdata['previewurl'],
                \html_writer::tag('i', '', ['class' => 'fa-solid fa-eye me-2 mr-2', 'aria-hidden' => 'true']) .
                get_string('emailpreview', 'local_notifystudents'), ['class' => 'btn btn-outline-secondary btn-sm']));
        }

        // Without the manage permission the settings are shown but cannot be changed.
        if (!empty($this->_customdata['readonly'])) {
            $mform->hardFreezeAllVisibleExcept([]);
            return;
        }
        $buttons = [$mform->createElement('submit', 'savebutton', get_string('savechanges'))];
        if (!empty($this->_customdata['cansend'])) {
            $buttons[] = $mform->createElement('submit', 'sendnow', get_string('sendnow', 'local_notifystudents'));
        }
        $buttons[] = $mform->createElement('cancel');
        $mform->addGroup($buttons, 'buttonar', '', ' ', false);
        $mform->closeHeaderBefore('buttonar');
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
