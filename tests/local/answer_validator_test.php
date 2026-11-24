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

namespace enrol_event\local;

/**
 * Tests for the validation of the answers.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \enrol_event\local\answer_validator
 */
final class answer_validator_test extends \advanced_testcase {
    /**
     * Builds a question row.
     *
     * @param string $type
     * @param string|null $options
     * @return \stdClass
     */
    private function question(string $type, ?string $options = null): \stdClass {
        return (object) ['qtype' => $type, 'options' => $options, 'required' => 0];
    }

    public function test_empty_answers_are_not_stored(): void {
        $this->assertSame([null, null], answer_validator::normalise($this->question('text'), '  '));
        $this->assertSame([null, null], answer_validator::normalise($this->question('text'), null));
        $this->assertSame([null, null], answer_validator::normalise($this->question('checkbox', "A\nB"), ['', ' ']));
    }

    public function test_text_answers_are_trimmed_and_limited(): void {
        $this->assertSame(['hello', null], answer_validator::normalise($this->question('text'), '  hello '));
        $long = str_repeat('a', answer_validator::MAXTEXT + 1);
        $this->assertSame(
            [null, ['errortoolong', answer_validator::MAXTEXT]],
            answer_validator::normalise($this->question('text'), $long)
        );
        $this->assertSame([$long, null], answer_validator::normalise($this->question('textarea'), $long));
        $toolong = str_repeat('a', answer_validator::MAXTEXTAREA + 1);
        $this->assertSame(
            [null, ['errortoolong', answer_validator::MAXTEXTAREA]],
            answer_validator::normalise($this->question('textarea'), $toolong)
        );
    }

    public function test_a_list_is_invalid_for_a_single_value_question(): void {
        $invalid = [null, ['errorinvalidanswer', null]];
        $this->assertSame($invalid, answer_validator::normalise($this->question('text'), ['a']));
        $this->assertSame($invalid, answer_validator::normalise($this->question('radio', "A\nB"), ['A']));
    }

    public function test_single_choice_answers_must_be_one_of_the_options(): void {
        foreach (['radio', 'select'] as $type) {
            $question = $this->question($type, "Red\nGreen");
            $this->assertSame(['Green', null], answer_validator::normalise($question, ' Green '));
            $this->assertSame([null, ['errorinvalidanswer', null]], answer_validator::normalise($question, 'Blue'));
        }
    }

    public function test_checkbox_answers_are_stored_as_a_json_list_in_option_order(): void {
        $question = $this->question('checkbox', "Red\nGreen\nBlue");
        $this->assertSame(['["Red","Blue"]', null], answer_validator::normalise($question, ['Blue', 'Red']));
        $this->assertSame(['["Green"]', null], answer_validator::normalise($question, 'Green'));
        $this->assertSame([null, ['errorinvalidanswer', null]], answer_validator::normalise($question, ['Red', 'Pink']));
    }

    public function test_country_answers_must_be_country_codes(): void {
        $question = $this->question('country');
        $this->assertSame(['ES', null], answer_validator::normalise($question, 'ES'));
        $this->assertSame([null, ['errorinvalidanswer', null]], answer_validator::normalise($question, 'XX'));
    }

    public function test_unknown_type_is_invalid(): void {
        $this->assertSame([null, ['errorinvalidanswer', null]], answer_validator::normalise($this->question('other'), 'a'));
    }

    public function test_check_reports_consent_first_and_required_answers(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_instance(['courseid' => $course->id]);
        $generator = $this->getDataGenerator()->get_plugin_generator('enrol_event');
        $required = $generator->create_question(['enrolid' => $instance->id, 'required' => 1]);
        $optional = $generator->create_question(['enrolid' => $instance->id]);

        [$errors, $values] = answer_validator::check((int) $instance->id, [$optional->id => 'x'], false);

        $this->assertSame(['consent', (int) $required->id], array_keys($errors));
        $this->assertSame(['errorconsentrequired', null], $errors['consent']);
        $this->assertSame(['errorrequiredanswer', null], $errors[$required->id]);
        $this->assertSame([(int) $optional->id => 'x'], $values);
    }
}
