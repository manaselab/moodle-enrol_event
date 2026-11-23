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

/**
 * Tests for the registration question form.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \enrol_event\form\question_form
 */
final class question_form_test extends \advanced_testcase {
    /**
     * Creates an instance and a question, the way questions.php does before it builds the form.
     *
     * @param string $qtype
     * @param string|null $options
     * @param bool $answered whether the question has an answer
     * @return array enrol instance, question, custom data of the form
     */
    private function create_question(string $qtype = 'radio', ?string $options = "A\nB", bool $answered = false): array {
        global $DB;

        $generator = $this->getDataGenerator()->get_plugin_generator('enrol_event');
        // Other questions first, so the question id differs from the instance id.
        $other = $generator->create_instance(['courseid' => $this->getDataGenerator()->create_course()->id]);
        for ($i = 0; $i < 3; $i++) {
            $generator->create_question(['enrolid' => $other->id]);
        }
        $instance = $generator->create_instance(['courseid' => $this->getDataGenerator()->create_course()->id]);
        $question = $generator->create_question(['enrolid' => $instance->id, 'qtype' => $qtype, 'options' => $options]);

        if ($answered) {
            $user = $this->getDataGenerator()->create_user();
            $regid = $DB->insert_record('enrol_event_reg', [
                'enrolid' => $instance->id, 'userid' => $user->id, 'status' => 0, 'source' => 0,
                'timeregistered' => time(), 'timecreated' => time(), 'timemodified' => time(),
            ]);
            $DB->insert_record('enrol_event_answer', ['regid' => $regid, 'questionid' => $question->id, 'value' => 'A']);
        }

        $customdata = [
            'enrolid' => $instance->id,
            'questionid' => $question->id,
            'qtype' => $question->qtype,
            'options' => $question->options,
            'answercount' => question_manager::count_answers($question->id),
        ];
        return [$instance, $question, $customdata];
    }

    /**
     * Returns the value of a form element.
     *
     * @param question_form $form
     * @param string $name
     * @return mixed
     */
    private function element_value(question_form $form, string $name) {
        $mform = (new \ReflectionProperty(\moodleform::class, '_form'))->getValue($form);
        return $mform->getElement($name)->getValue();
    }

    /**
     * Submits the form with the given values and returns what get_data() gives.
     *
     * @param array $customdata
     * @param array $values
     * @return array form, data or null
     */
    private function submit(array $customdata, array $values): array {
        $_POST = [];
        question_form::mock_submit($values + [
            'enrolid' => $customdata['enrolid'],
            'q' => $customdata['questionid'],
            'action' => $customdata['questionid'] ? 'edit' : 'add',
            'required' => 0,
        ]);
        $form = new question_form(new \moodle_url('/enrol/event/questions.php'), $customdata);
        return [$form, $form->get_data()];
    }

    public function test_the_hidden_enrol_id_survives_set_data(): void {
        $this->resetAfterTest();
        [$instance, $question, $customdata] = $this->create_question();
        $this->assertNotEquals($instance->id, $question->id);

        $_POST = [];
        $form = new question_form(new \moodle_url('/enrol/event/questions.php'), $customdata);
        $form->set_data($question);

        $this->assertEquals($instance->id, $this->element_value($form, 'enrolid'));
        $this->assertEquals($question->id, $this->element_value($form, 'q'));
    }

    public function test_the_submitted_data_keeps_the_enrol_id(): void {
        $this->resetAfterTest();
        [$instance, $question, $customdata] = $this->create_question();

        [, $data] = $this->submit($customdata, ['qtype' => 'radio', 'label' => 'New', 'options' => "A\nB"]);

        $this->assertNotNull($data);
        $this->assertEquals($instance->id, $data->enrolid);
        $this->assertEquals($question->id, $data->q);
    }

    /**
     * Labels and options with angle brackets.
     *
     * @return array
     */
    public static function angle_bracket_provider(): array {
        return [
            'less than digits' => ['Age <18', "<18\n18-65\n>65"],
            'spaced' => ['A < B', "A < B\nB > A"],
        ];
    }

    /**
     * The form keeps "<" and ">" in the label and the options.
     *
     * @dataProvider angle_bracket_provider
     * @param string $label
     * @param string $options
     */
    public function test_angle_brackets_are_kept(string $label, string $options): void {
        $this->resetAfterTest();
        [$instance, , $customdata] = $this->create_question();

        [, $data] = $this->submit($customdata, ['qtype' => 'radio', 'label' => $label, 'options' => $options]);

        $this->assertNotNull($data);
        $this->assertSame($label, $data->label);
        $this->assertSame($options, $data->options);

        $id = question_manager::add_question($instance->id, (array) $data);
        $this->assertSame($label, question_manager::get_question($instance->id, $id)->label);
    }

    public function test_removing_an_answered_option_is_a_validation_error(): void {
        $this->resetAfterTest();
        [, , $customdata] = $this->create_question('radio', "A\nB", true);

        [, $data] = $this->submit($customdata, ['label' => 'New', 'options' => "A\nC"]);
        $this->assertNull($data);

        [, $data] = $this->submit($customdata, ['label' => 'New', 'options' => "B\nA\nC"]);
        $this->assertNotNull($data);
    }

    public function test_the_locked_option_error_is_escaped(): void {
        $this->resetAfterTest();
        [, , $customdata] = $this->create_question('radio', "<b>x</b>\nB", true);

        $_POST = [];
        $form = new question_form(new \moodle_url('/enrol/event/questions.php'), $customdata);
        $errors = $form->validation(['qtype' => 'radio', 'label' => 'New', 'options' => 'B'], []);

        $this->assertArrayHasKey('options', $errors);
        $this->assertStringNotContainsString('<b>', $errors['options']);
        $this->assertStringContainsString('&lt;b&gt;', $errors['options']);
    }

    public function test_unanswered_options_can_be_removed(): void {
        $this->resetAfterTest();
        [, , $customdata] = $this->create_question('radio', "A\nB", false);

        [, $data] = $this->submit($customdata, ['qtype' => 'radio', 'label' => 'New', 'options' => 'Z']);
        $this->assertNotNull($data);
    }
}
