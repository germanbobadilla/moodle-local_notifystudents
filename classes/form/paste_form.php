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

use local_notifystudents\local\enroller;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Paste a list of emails to enrol. Submitting shows a preview; nothing is enrolled until it is
 * confirmed there.
 *
 * Custom data: course, roles (id => name), defaultrole, channels.
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class paste_form extends \moodleform {
    /**
     * Form definition.
     *
     * @return void
     */
    protected function definition(): void {
        $mform = $this->_form;

        $mform->addElement('hidden', 'id', $this->_customdata['course']->id);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'action', 'enrol');
        $mform->setType('action', PARAM_ALPHA);
        $mform->addElement('hidden', 'mode', 'paste');
        $mform->setType('mode', PARAM_ALPHA);

        $mform->addElement('textarea', 'emails', get_string('paste_emails', 'local_notifystudents'),
            ['rows' => 10, 'cols' => 60, 'placeholder' => get_string('paste_placeholder', 'local_notifystudents')]);
        $mform->setType('emails', PARAM_RAW);
        $mform->addHelpButton('emails', 'paste_emails', 'local_notifystudents');
        $mform->addRule('emails', null, 'required', null, 'client');

        $mform->addElement('select', 'roleid', get_string('assignrole', 'enrol_manual'), $this->_customdata['roles']);
        $mform->setDefault('roleid', $this->_customdata['defaultrole']);

        $mform->addElement('advcheckbox', 'notify', get_string('enrol_notify', 'local_notifystudents'),
            get_string('enrol_notify_label', 'local_notifystudents', $this->_customdata['channels']));
        $mform->setDefault('notify', 1);

        $this->add_action_buttons(true, get_string('paste_preview', 'local_notifystudents'));
    }

    /**
     * Validation: at least one email and no more than the limit.
     *
     * @param array $data Submitted data.
     * @param array $files Files.
     * @return array Errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        [$emails, $invalid] = enroller::parse((string) ($data['emails'] ?? ''));
        if (!$emails && !$invalid) {
            $errors['emails'] = get_string('paste_noemails', 'local_notifystudents');
        } else if (count($emails) > enroller::MAX_EMAILS) {
            $errors['emails'] = get_string('paste_toomany', 'local_notifystudents',
                (object) ['count' => count($emails), 'max' => enroller::MAX_EMAILS]);
        }
        if (!isset($this->_customdata['roles'][$data['roleid'] ?? 0])) {
            $errors['roleid'] = get_string('required');
        }
        return $errors;
    }
}
