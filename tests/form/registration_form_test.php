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

/**
 * Tests for the registration form.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \enrol_event\form\registration_form
 */
final class registration_form_test extends \advanced_testcase {
    /**
     * Creates an instance with one question of every type and a user.
     *
     * @param array $record instance fields
     * @return array landing data, user, questions by type
     */
    private function create_event(array $record = []): array {
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('enrol_event');
        $instance = $generator->create_instance($record + [
            'courseid' => $course->id,
            'timestart' => 4102444800,
            'timeend' => 4102448400,
            'privacynotice' => '<p>We keep your data for one year.</p>',
        ]);
        $questions = [];
        foreach (
            [
                'text' => null, 'textarea' => null, 'radio' => "A\nB", 'select' => "X\nY",
                'checkbox' => "<18\nB\nC", 'country' => null,
            ] as $type => $options
        ) {
            $questions[$type] = $generator->create_question([
                'enrolid' => $instance->id, 'qtype' => $type, 'options' => $options, 'required' => 0,
            ]);
        }
        $user = $this->getDataGenerator()->create_user([
            'firstname' => 'Ada', 'lastname' => 'Lovelace', 'email' => 'ada@example.com',
        ]);
        return [\enrol_event\local\landing_locator::find((int) $instance->id), $user, $questions];
    }

    /**
     * Builds the form.
     *
     * @param \stdClass $landing
     * @param \stdClass $user
     * @param array|null $submit values to submit, null to build the form without a submission
     * @return registration_form
     */
    private function build(\stdClass $landing, \stdClass $user, ?array $submit = null): registration_form {
        $_POST = [];
        if ($submit !== null) {
            registration_form::mock_submit($submit + ['enrolid' => $landing->instance->id]);
        }
        return new registration_form(new \moodle_url('/enrol/event/view.php', ['id' => $landing->instance->id, 'register' => 1]), [
            'landing' => $landing,
            'user' => $user,
        ]);
    }

    public function test_form_shows_name_email_questions_notice_and_consent(): void {
        $this->resetAfterTest();
        [$landing, $user, $questions] = $this->create_event();

        $html = $this->build($landing, $user)->render();

        $this->assertStringContainsString('Ada Lovelace', $html);
        $this->assertStringContainsString('ada@example.com', $html);
        $this->assertStringContainsString('We keep your data for one year.', $html);
        $this->assertStringContainsString('name="consent"', $html);
        $this->assertStringContainsString('name="enrolid"', $html);
        $this->assertStringContainsString('name="sesskey"', $html);
        foreach (['text', 'textarea', 'select', 'country'] as $type) {
            $this->assertStringContainsString('name="q_' . $questions[$type]->id . '"', $html, $type);
        }
        $this->assertStringContainsString('type="radio"', $html);
        $this->assertStringContainsString('name="q_' . $questions['checkbox']->id . '[0]"', $html);
        $this->assertDoesNotMatchRegularExpression('/<(input|textarea|select)[^>]+name="(fullname|email)"/', $html);
    }

    public function test_the_hidden_enrol_id_is_the_instance(): void {
        $this->resetAfterTest();
        [$landing, $user] = $this->create_event();
        $form = $this->build($landing, $user);
        $mform = (new \ReflectionProperty(\moodleform::class, '_form'))->getValue($form);
        $this->assertEquals($landing->instance->id, $mform->getElement('enrolid')->getValue());
    }

    public function test_valid_submission_gives_the_answers(): void {
        $this->resetAfterTest();
        [$landing, $user, $q] = $this->create_event();

        $form = $this->build($landing, $user, [
            'consent' => 1,
            'q_' . $q['text']->id => 'Hello',
            'q_' . $q['textarea']->id => 'Long text',
            'q_' . $q['radio']->id => 'B',
            'q_' . $q['select']->id => 'Y',
            'q_' . $q['checkbox']->id => ['0' => '<18', '2' => 'C'],
            'q_' . $q['country']->id => 'ES',
        ]);
        $data = $form->get_data();

        $this->assertNotNull($data);
        $answers = registration_form::extract_answers($data);
        $this->assertSame('Hello', $answers[$q['text']->id]);
        $this->assertSame('Long text', $answers[$q['textarea']->id]);
        $this->assertSame('B', $answers[$q['radio']->id]);
        $this->assertSame('Y', $answers[$q['select']->id]);
        $this->assertSame('ES', $answers[$q['country']->id]);
        $this->assertSame(['<18', '', 'C'], $answers[$q['checkbox']->id]);
        $this->assertEquals($landing->instance->id, $data->enrolid);
        $this->assertDebuggingNotCalled();
    }

    public function test_the_form_data_registers_the_user(): void {
        global $DB;

        $this->resetAfterTest();
        [$landing, $user, $q] = $this->create_event();
        $form = $this->build($landing, $user, [
            'consent' => 1,
            'q_' . $q['checkbox']->id => ['1' => 'B', '2' => 'C'],
        ]);
        $data = $form->get_data();
        $this->assertNotNull($data);

        $reg = \enrol_event\local\registration_manager::register(
            (int) $landing->instance->id,
            (int) $user->id,
            registration_form::extract_answers($data),
            !empty($data->consent)
        );
        $this->assertSame('["B","C"]', $DB->get_field('enrol_event_answer', 'value', [
            'regid' => $reg->id, 'questionid' => $q['checkbox']->id,
        ]));
    }

    public function test_consent_is_required(): void {
        $this->resetAfterTest();
        [$landing, $user] = $this->create_event();
        $form = $this->build($landing, $user, ['consent' => 0]);
        $this->assertNull($form->get_data());
        $this->assertStringContainsString('You must accept the privacy notice to register.', $form->render());
    }

    public function test_required_questions_are_validated_on_the_server(): void {
        global $DB;

        $this->resetAfterTest();
        [$landing, $user, $q] = $this->create_event();
        foreach ($q as $question) {
            $DB->set_field('enrol_event_question', 'required', 1, ['id' => $question->id]);
        }

        $form = $this->build($landing, $user, ['consent' => 1]);
        $this->assertNull($form->get_data());
        $errors = $form->validation(['consent' => 1], []);
        $this->assertCount(6, $errors);
        $this->assertStringContainsString('This question is required.', $form->render());
    }

    public function test_required_checkboxes_and_radio_report_on_the_group(): void {
        global $DB;

        $this->resetAfterTest();
        [$landing, $user, $q] = $this->create_event();
        $DB->set_field('enrol_event_question', 'required', 1, ['id' => $q['checkbox']->id]);
        $DB->set_field('enrol_event_question', 'required', 1, ['id' => $q['radio']->id]);

        $form = $this->build($landing, $user, ['consent' => 1]);
        $this->assertNull($form->get_data());
        $errors = $form->validation(['consent' => 1], []);
        $this->assertArrayHasKey('question_group_' . $q['checkbox']->id, $errors);
        $this->assertArrayHasKey('question_group_' . $q['radio']->id, $errors);
        $this->assertCount(2, $errors);
    }

    public function test_answer_that_is_too_long_is_rejected(): void {
        $this->resetAfterTest();
        [$landing, $user, $q] = $this->create_event();
        $form = $this->build($landing, $user, ['consent' => 1, 'q_' . $q['text']->id => str_repeat('a', 256)]);
        $this->assertNull($form->get_data());
        $this->assertStringContainsString('Enter at most 255 characters.', $form->render());
    }

    public function test_extract_answers_ignores_other_fields(): void {
        $answers = registration_form::extract_answers((object) [
            'enrolid' => 3, 'consent' => 1, 'q_12' => 'a', 'q_x' => 'b', 'question_group_12' => 'c',
        ]);
        $this->assertSame([12 => 'a'], $answers);
    }

    public function test_form_without_questions_or_notice(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_instance(['courseid' => $course->id]);
        $user = $this->getDataGenerator()->create_user();
        $landing = \enrol_event\local\landing_locator::find((int) $instance->id);

        $form = $this->build($landing, $user, ['consent' => 1]);
        $this->assertNotNull($form->get_data());
        $this->assertStringNotContainsString('name="q_', $form->render());
    }
}
