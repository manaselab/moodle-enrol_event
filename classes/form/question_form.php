<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace enrol_event\form;

use enrol_event\local\question_manager;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Add and edit form of a registration question.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_form extends \moodleform {
    /**
     * Form definition.
     *
     * Custom data: enrolid, and questionid (0 when adding). When editing, also qtype and options
     * of the saved question and answercount, the number of answers it has.
     *
     * @return void
     */
    protected function definition() {
        $mform = $this->_form;
        $questionid = (int) ($this->_customdata['questionid'] ?? 0);

        $mform->addElement('hidden', 'enrolid', $this->_customdata['enrolid']);
        $mform->setType('enrolid', PARAM_INT);
        $mform->addElement('hidden', 'q', $questionid);
        $mform->setType('q', PARAM_INT);
        $mform->addElement('hidden', 'action', $questionid ? 'edit' : 'add');
        $mform->setType('action', PARAM_ALPHA);

        $types = [];
        foreach (question_manager::get_types() as $type => $identifier) {
            $types[$type] = get_string($identifier, 'enrol_event');
        }
        $mform->addElement('select', 'qtype', get_string('questiontype', 'enrol_event'), $types);
        $mform->addHelpButton('qtype', 'questiontype', 'enrol_event');
        if ($questionid && $this->get_answer_count()) {
            $mform->hardFreeze('qtype');
        }

        $mform->addElement('text', 'label', get_string('questionlabel', 'enrol_event'), [
            'size' => '60',
            'maxlength' => question_manager::MAXLABEL,
        ]);
        $mform->setType('label', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('label', 'questionlabel', 'enrol_event');

        $mform->addElement('textarea', 'options', get_string('questionoptions', 'enrol_event'), ['rows' => 6, 'cols' => 60]);
        $mform->setType('options', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('options', 'questionoptions', 'enrol_event');

        $mform->addElement('advcheckbox', 'required', get_string('questionrequired', 'enrol_event'));

        $this->add_action_buttons(true, $questionid ? get_string('savechanges') : get_string('questionadd', 'enrol_event'));
    }

    /**
     * Validates the submitted data.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $questionid = (int) ($this->_customdata['questionid'] ?? 0);
        $answered = $questionid && $this->get_answer_count();
        if ($answered) {
            // The type is frozen, so it is not submitted: take it from the stored question.
            $data['qtype'] = $this->_customdata['qtype'] ?? $data['qtype'] ?? '';
        }
        foreach (question_manager::check_values($data) as $element => [$identifier, $a]) {
            $errors[$element] = get_string($identifier, 'enrol_event', $a);
        }
        $optiontypes = question_manager::get_option_types();
        if (
            $answered
            && !isset($errors['options'])
            && in_array($this->_customdata['qtype'] ?? null, $optiontypes, true)
            && in_array($data['qtype'], $optiontypes, true)
        ) {
            $removed = question_manager::find_removed_options($this->_customdata['options'] ?? null, $data['options'] ?? null);
            if ($removed) {
                // The error is printed as HTML and the options are free text.
                $errors['options'] = get_string('errorquestionoptionslocked', 'enrol_event', s(implode(', ', $removed)));
            }
        }
        return $errors;
    }

    /**
     * Returns the number of answers of the question being edited.
     *
     * @return int
     */
    private function get_answer_count(): int {
        return (int) ($this->_customdata['answercount'] ?? 0);
    }
}
