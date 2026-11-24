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
use enrol_event\local\registration_manager;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Registration form of an event.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class registration_form extends \moodleform {
    /** @var string Prefix of the answer elements, followed by the question id. */
    public const ANSWER_PREFIX = 'q_';

    /** @var string Bootstrap line break for the flex-wrap container of a group: one option per row. */
    private const OPTION_BREAK = '<div class="w-100"></div>';

    /**
     * Form definition.
     *
     * Custom data: landing (instance, event and course, see {@see \enrol_event\local\landing_locator::find()})
     * and user (the logged-in user).
     *
     * @return void
     */
    protected function definition() {
        $mform = $this->_form;
        $landing = $this->_customdata['landing'];
        $user = $this->_customdata['user'];
        $event = $landing->event;
        $context = \context_course::instance($landing->course->id);

        $mform->addElement('hidden', 'enrolid', $landing->instance->id);
        $mform->setType('enrolid', PARAM_INT);

        $mform->addElement('header', 'details', get_string('yourdetails', 'enrol_event'));
        $mform->addElement('static', 'fullname', get_string('fullnameuser'), s(fullname($user)));
        $mform->addElement('static', 'email', get_string('email'), s($user->email));

        $questions = question_manager::get_questions((int) $landing->instance->id);
        if ($questions) {
            $mform->addElement('header', 'questionsheader', get_string('registrationquestions', 'enrol_event'));
        }
        foreach ($questions as $question) {
            $this->add_question($question, $context);
        }

        $mform->addElement('header', 'privacyheader', get_string('privacynotice', 'enrol_event'));
        $notice = trim((string) $event->privacynotice);
        if ($notice !== '') {
            $notice = file_rewrite_pluginfile_urls(
                $notice,
                'pluginfile.php',
                $context->id,
                'enrol_event',
                'privacynotice',
                (int) $landing->instance->id
            );
            $text = format_text($notice, $event->privacynoticeformat, ['context' => $context]);
            $mform->addElement('static', 'privacytext', '', $text);
        }
        $mform->addElement('advcheckbox', 'consent', '', get_string('consent', 'enrol_event'), null, [0, 1]);
        $mform->setType('consent', PARAM_BOOL);

        $this->add_action_buttons(true, get_string('registerbutton', 'enrol_event'));
    }

    /**
     * Adds the element of a question.
     *
     * Radio buttons and checkboxes are groups named question_group_<id>, errors are reported on the group.
     *
     * @param \stdClass $question
     * @param \context $context
     * @return void
     */
    private function add_question(\stdClass $question, \context $context): void {
        $name = self::ANSWER_PREFIX . $question->id;
        $label = question_manager::format_text($question->label, $context);
        $options = question_manager::parse_options($question->options);

        match ($question->qtype) {
            question_manager::TYPE_TEXT => $this->add_text($name, $label),
            question_manager::TYPE_TEXTAREA => $this->add_textarea($name, $label),
            question_manager::TYPE_SELECT => $this->add_select($name, $label, $options, $context),
            question_manager::TYPE_COUNTRY => $this->add_country($name, $label),
            question_manager::TYPE_RADIO => $this->add_radios($question, $label, $options, $context),
            question_manager::TYPE_CHECKBOX => $this->add_checkboxes($question, $label, $options, $context),
            default => null,
        };
        $this->add_required_rule($question, $name);
    }

    /**
     * Adds a short text element.
     *
     * @param string $name
     * @param string $label
     * @return void
     */
    private function add_text(string $name, string $label): void {
        $this->_form->addElement('text', $name, $label, ['size' => 60, 'maxlength' => registration_manager::MAXTEXT]);
        $this->_form->setType($name, PARAM_RAW_TRIMMED);
    }

    /**
     * Adds a long text element.
     *
     * @param string $name
     * @param string $label
     * @return void
     */
    private function add_textarea(string $name, string $label): void {
        $this->_form->addElement('textarea', $name, $label, ['rows' => 5, 'cols' => 60]);
        $this->_form->setType($name, PARAM_RAW_TRIMMED);
    }

    /**
     * Adds a drop down with the options of the question.
     *
     * @param string $name
     * @param string $label
     * @param string[] $options
     * @param \context $context
     * @return void
     */
    private function add_select(string $name, string $label, array $options, \context $context): void {
        $choices = ['' => get_string('choosedots')];
        foreach ($options as $option) {
            $choices[$option] = question_manager::format_text($option, $context);
        }
        $this->_form->addElement('select', $name, $label, $choices);
        $this->_form->setType($name, PARAM_RAW);
    }

    /**
     * Adds a drop down with the countries.
     *
     * @param string $name
     * @param string $label
     * @return void
     */
    private function add_country(string $name, string $label): void {
        $choices = ['' => get_string('selectacountry')] + get_string_manager()->get_list_of_countries(false);
        $this->_form->addElement('select', $name, $label, $choices);
        $this->_form->setType($name, PARAM_RAW);
    }

    /**
     * Adds a group of radio buttons.
     *
     * @param \stdClass $question
     * @param string $label
     * @param string[] $options
     * @param \context $context
     * @return void
     */
    private function add_radios(\stdClass $question, string $label, array $options, \context $context): void {
        $name = self::ANSWER_PREFIX . $question->id;
        $radios = [];
        foreach ($options as $option) {
            $optionlabel = question_manager::format_text($option, $context);
            $radios[] = $this->_form->createElement('radio', $name, '', $optionlabel, $option);
        }
        $this->_form->addGroup($radios, self::group_name((int) $question->id), $label, [self::OPTION_BREAK], false);
        $this->_form->setType($name, PARAM_RAW);
    }

    /**
     * Adds a group of checkboxes.
     *
     * @param \stdClass $question
     * @param string $label
     * @param string[] $options
     * @param \context $context
     * @return void
     */
    private function add_checkboxes(\stdClass $question, string $label, array $options, \context $context): void {
        $name = self::ANSWER_PREFIX . $question->id;
        $boxes = [];
        foreach ($options as $index => $option) {
            $boxes[] = $this->_form->createElement(
                'advcheckbox',
                $name . '[' . $index . ']',
                '',
                question_manager::format_text($option, $context),
                null,
                ['', $option]
            );
        }
        $this->_form->addGroup($boxes, self::group_name((int) $question->id), $label, [self::OPTION_BREAK], false);
        $this->_form->setType($name, PARAM_RAW);
    }

    /**
     * Adds the client side required rule of a single element question.
     *
     * @param \stdClass $question
     * @param string $name element name
     * @return void
     */
    private function add_required_rule(\stdClass $question, string $name): void {
        $single = [
            question_manager::TYPE_TEXT,
            question_manager::TYPE_TEXTAREA,
            question_manager::TYPE_SELECT,
            question_manager::TYPE_COUNTRY,
        ];
        if (!empty($question->required) && in_array($question->qtype, $single, true)) {
            $this->_form->addRule($name, get_string('errorrequiredanswer', 'enrol_event'), 'required', null, 'client');
        }
    }

    /**
     * Name of the group element of a radio or checkboxes question.
     *
     * @param int $questionid
     * @return string
     */
    private static function group_name(int $questionid): string {
        return 'question_group_' . $questionid;
    }

    /**
     * Returns the answers of the submitted data.
     *
     * @param \stdClass $data
     * @return array question id => submitted value
     */
    public static function extract_answers(\stdClass $data): array {
        $answers = [];
        foreach ((array) $data as $key => $value) {
            if (strpos($key, self::ANSWER_PREFIX) === 0 && ctype_digit(substr($key, strlen(self::ANSWER_PREFIX)))) {
                $answers[(int) substr($key, strlen(self::ANSWER_PREFIX))] = $value;
            }
        }
        return $answers;
    }

    /**
     * Validates the consent and the answers with the same rules as the registration.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $landing = $this->_customdata['landing'];
        $answers = self::extract_answers((object) $data);
        $questions = question_manager::get_questions((int) $landing->instance->id);

        $problems = registration_manager::validate_answers((int) $landing->instance->id, $answers, !empty($data['consent']));
        foreach ($problems as $key => $error) {
            if ($key === 'consent') {
                $element = 'consent';
            } else {
                $qtype = $questions[$key]->qtype;
                $grouped = in_array($qtype, [question_manager::TYPE_RADIO, question_manager::TYPE_CHECKBOX], true);
                $element = $grouped ? self::group_name($key) : self::ANSWER_PREFIX . $key;
            }
            $errors[$element] = get_string($error[0], 'enrol_event', $error[1]);
        }
        return $errors;
    }
}
