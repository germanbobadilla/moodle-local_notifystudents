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
 * Enrol students in the course with its manual enrolment and notify them straight away.
 * Users are searched with Moodle's own potential-user selector, as on the Participants page.
 *
 * Custom data: course, instance (the manual enrolment), context, roles (id => name), defaultrole.
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class enrol_form extends \moodleform {
    /**
     * Form definition.
     *
     * @return void
     */
    protected function definition(): void {
        global $CFG;
        $mform = $this->_form;
        $course = $this->_customdata['course'];

        $mform->addElement('hidden', 'id', $course->id);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'action', 'enrol');
        $mform->setType('action', PARAM_ALPHA);

        $mform->addElement('autocomplete', 'userlist', get_string('selectusers', 'enrol_manual'), [], [
            'ajax' => 'enrol_manual/form-potential-user-selector',
            'multiple' => true,
            'courseid' => $course->id,
            'enrolid' => $this->_customdata['instance']->id,
            'perpage' => $CFG->maxusersperpage,
            'userfields' => implode(',', \core_user\fields::get_identity_fields($this->_customdata['context'], true)),
        ]);
        $mform->addRule('userlist', null, 'required', null, 'client');

        $mform->addElement('select', 'roleid', get_string('assignrole', 'enrol_manual'), $this->_customdata['roles']);
        $mform->setDefault('roleid', $this->_customdata['defaultrole']);

        $mform->addElement('advcheckbox', 'notify', get_string('enrol_notify', 'local_notifystudents'),
            get_string('enrol_notify_label', 'local_notifystudents', $this->_customdata['channels']));
        $mform->setDefault('notify', 1);

        $this->add_action_buttons(true, get_string('enrol_submit', 'local_notifystudents'));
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
        if (empty($data['userlist'])) {
            $errors['userlist'] = get_string('required');
        }
        if (!isset($this->_customdata['roles'][$data['roleid'] ?? 0])) {
            $errors['roleid'] = get_string('required');
        }
        return $errors;
    }
}
