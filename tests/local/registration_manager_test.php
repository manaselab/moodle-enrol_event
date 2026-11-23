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

use enrol_event\event\registration_created;

/**
 * Tests for the registration of logged-in users.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \enrol_event\local\registration_manager
 * @covers     \enrol_event\local\registration_exception
 * @covers     \enrol_event\event\registration_created
 */
final class registration_manager_test extends \advanced_testcase {
    /** @var int Event start used by the tests, in the future of every test run. */
    private const START = 4102444800;

    /**
     * Creates a course with an event instance.
     *
     * @param array $record instance fields
     * @return \stdClass the enrol instance
     */
    private function create_instance(array $record = []): \stdClass {
        $course = $this->getDataGenerator()->create_course();
        return $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_instance($record + [
            'courseid' => $course->id,
            'timestart' => self::START,
            'timeend' => self::START + HOURSECS,
        ]);
    }

    /**
     * Asserts that a registration is refused with an error.
     *
     * @param string $errorcode
     * @param \stdClass $instance
     * @param int $userid
     * @param array $answers
     * @param bool $consent
     * @param int|null $now
     * @return void
     */
    private function assert_refused(
        string $errorcode,
        \stdClass $instance,
        int $userid,
        array $answers = [],
        bool $consent = true,
        ?int $now = null
    ): void {
        try {
            registration_manager::register((int) $instance->id, $userid, $answers, $consent, $now);
            $this->fail('The registration was accepted, expected ' . $errorcode);
        } catch (registration_exception $e) {
            $this->assertSame($errorcode, $e->errorcode);
        }
    }

    public function test_registration_enrols_the_user_with_the_instance_role(): void {
        global $DB;

        $this->resetAfterTest();
        $teacherrole = $DB->get_field('role', 'id', ['shortname' => 'teacher'], MUST_EXIST);
        $instance = $this->create_instance(['roleid' => $teacherrole]);
        $user = $this->getDataGenerator()->create_user();
        $context = \context_course::instance($instance->courseid);

        $now = time();
        $reg = registration_manager::register((int) $instance->id, (int) $user->id, [], true, $now);

        $this->assertTrue(is_enrolled($context, $user, '', true));
        $this->assertTrue(user_has_role_assignment($user->id, $teacherrole, $context->id));
        $ue = $DB->get_record('user_enrolments', ['enrolid' => $instance->id, 'userid' => $user->id], '*', MUST_EXIST);
        $this->assertEquals(0, $ue->timestart);
        $this->assertEquals(0, $ue->timeend);

        $row = $DB->get_record('enrol_event_reg', ['id' => $reg->id], '*', MUST_EXIST);
        $this->assertEquals(event_status::REG_REGISTERED, $row->status);
        $this->assertEquals(registration_manager::SOURCE_SELF, $row->source);
        $this->assertEquals($now, $row->timeregistered);
        $this->assertEquals($now, $row->timeconsented);
        $this->assertEquals(0, $row->attended);
    }

    public function test_default_role_is_the_plugin_default(): void {
        global $DB;

        $this->resetAfterTest();
        $instance = $this->create_instance();
        $user = $this->getDataGenerator()->create_user();
        registration_manager::register((int) $instance->id, (int) $user->id, [], true);

        $context = \context_course::instance($instance->courseid);
        $this->assertTrue(user_has_role_assignment($user->id, $instance->roleid, $context->id));
    }

    public function test_the_event_is_triggered(): void {
        $this->resetAfterTest();
        $instance = $this->create_instance();
        $user = $this->getDataGenerator()->create_user();
        $sink = $this->redirectEvents();

        $reg = registration_manager::register((int) $instance->id, (int) $user->id, [], true);

        $found = array_values(array_filter($sink->get_events(), static fn($e) => $e instanceof registration_created));
        $this->assertCount(1, $found);
        $event = $found[0];
        $this->assertEquals($reg->id, $event->objectid);
        $this->assertEquals($user->id, $event->relateduserid);
        $this->assertEquals($user->id, $event->userid);
        $this->assertEquals($instance->id, $event->other['enrolid']);
        $this->assertEquals(\context_course::instance($instance->courseid)->id, $event->contextid);
        $this->assertEquals('enrol_event_reg', $event->objecttable);
        $this->assertNotEmpty($event->get_description());
        $this->assertNotEmpty(registration_created::get_name());
        $this->assertStringContainsString('view.php', $event->get_url()->out(false));
        $this->assertDebuggingNotCalled();
    }

    public function test_disabled_instance_is_refused(): void {
        $this->resetAfterTest();
        $instance = $this->create_instance(['status' => ENROL_INSTANCE_DISABLED]);
        $user = $this->getDataGenerator()->create_user();
        $this->assert_refused('errornotavailable', $instance, (int) $user->id, [], true);
    }

    public function test_hidden_course_is_refused(): void {
        global $DB;

        $this->resetAfterTest();
        $instance = $this->create_instance();
        $DB->set_field('course', 'visible', 0, ['id' => $instance->courseid]);
        $user = $this->getDataGenerator()->create_user();
        $this->assert_refused('errornotavailable', $instance, (int) $user->id, [], true);
    }

    public function test_past_event_is_refused(): void {
        $this->resetAfterTest();
        $instance = $this->create_instance();
        $user = $this->getDataGenerator()->create_user();
        $this->assert_refused('erroreventpast', $instance, (int) $user->id, [], true, self::START + HOURSECS);
    }

    public function test_registration_window(): void {
        $this->resetAfterTest();
        $opens = self::START - 10 * DAYSECS;
        $closes = self::START - DAYSECS;
        $instance = $this->create_instance(['enrolstartdate' => $opens, 'enrolenddate' => $closes]);
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();

        $this->assert_refused('errornotopenyet', $instance, (int) $user->id, [], true, $opens - 1);
        $this->assert_refused('errorregistrationclosed', $instance, (int) $user->id, [], true, $closes);
        $this->assert_refused('errorregistrationclosed', $instance, (int) $user->id, [], true, $closes + DAYSECS);

        $reg = registration_manager::register((int) $instance->id, (int) $user->id, [], true, $opens);
        $this->assertNotEmpty($reg->id);
        $reg = registration_manager::register((int) $instance->id, (int) $other->id, [], true, $closes - 1);
        $this->assertNotEmpty($reg->id);
    }

    public function test_visitor_and_guest_are_refused(): void {
        $this->resetAfterTest();
        $instance = $this->create_instance();
        $guest = guest_user();
        $this->assert_refused('errorloginrequired', $instance, 0, [], true);
        $this->assert_refused('errorloginrequired', $instance, (int) $guest->id, [], true);
    }

    public function test_deleted_and_suspended_users_are_refused(): void {
        $this->resetAfterTest();
        $instance = $this->create_instance();
        $suspended = $this->getDataGenerator()->create_user(['suspended' => 1]);
        $deleted = $this->getDataGenerator()->create_user();
        delete_user($deleted);
        $this->assert_refused('errorloginrequired', $instance, (int) $suspended->id, [], true);
        $this->assert_refused('errorloginrequired', $instance, (int) $deleted->id, [], true);
    }

    public function test_double_submit_is_refused_and_keeps_one_row(): void {
        global $DB;

        $this->resetAfterTest();
        $instance = $this->create_instance();
        $user = $this->getDataGenerator()->create_user();

        registration_manager::register((int) $instance->id, (int) $user->id, [], true);
        $this->assert_refused('erroralreadyregistered', $instance, (int) $user->id, [], true);

        $this->assertEquals(1, $DB->count_records('enrol_event_reg', ['enrolid' => $instance->id, 'userid' => $user->id]));
        $this->assertEquals(1, $DB->count_records('user_enrolments', ['enrolid' => $instance->id, 'userid' => $user->id]));
    }

    public function test_waiting_user_counts_as_registered(): void {
        $this->resetAfterTest();
        $instance = $this->create_instance();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_registration([
            'enrolid' => $instance->id, 'userid' => $user->id, 'status' => event_status::REG_WAITING,
        ]);
        $this->assert_refused('erroralreadyregistered', $instance, (int) $user->id, [], true);
    }

    public function test_the_unique_index_stops_a_duplicate_insert(): void {
        global $DB;

        $this->resetAfterTest();
        $instance = $this->create_instance();
        $user = $this->getDataGenerator()->create_user();
        $generator = $this->getDataGenerator()->get_plugin_generator('enrol_event');
        $generator->create_registration(['enrolid' => $instance->id, 'userid' => $user->id]);

        $this->expectException(\dml_write_exception::class);
        $generator->create_registration(['enrolid' => $instance->id, 'userid' => $user->id]);
    }

    public function test_a_cancelled_row_is_reused_instead_of_hitting_the_unique_index(): void {
        global $DB;

        $this->resetAfterTest();
        $instance = $this->create_instance();
        $user = $this->getDataGenerator()->create_user();
        $generator = $this->getDataGenerator()->get_plugin_generator('enrol_event');
        $generator->create_registration([
            'enrolid' => $instance->id, 'userid' => $user->id, 'status' => event_status::REG_CANCELLED,
        ]);

        $reg = registration_manager::register((int) $instance->id, (int) $user->id, [], true);

        $this->assertEquals(1, $DB->count_records('enrol_event_reg', ['enrolid' => $instance->id, 'userid' => $user->id]));
        $this->assertEquals(event_status::REG_REGISTERED, $DB->get_field('enrol_event_reg', 'status', ['id' => $reg->id]));
    }

    public function test_user_enrolled_by_another_method_is_refused(): void {
        global $DB;

        $this->resetAfterTest();
        $instance = $this->create_instance();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $instance->courseid, 'student', 'manual');

        $this->assert_refused('erroralreadyenrolled', $instance, (int) $user->id, [], true);
        $this->assertEquals(0, $DB->count_records('enrol_event_reg', ['enrolid' => $instance->id]));
    }

    public function test_suspended_enrolment_by_another_method_is_refused(): void {
        $this->resetAfterTest();
        $instance = $this->create_instance();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $instance->courseid, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);

        $this->assert_refused('erroralreadyenrolled', $instance, (int) $user->id, [], true);
    }

    public function test_consent_is_required(): void {
        global $DB;

        $this->resetAfterTest();
        $instance = $this->create_instance();
        $user = $this->getDataGenerator()->create_user();
        $this->assert_refused('errorconsentrequired', $instance, (int) $user->id, [], false);
        $this->assertEquals(0, $DB->count_records('enrol_event_reg'));
        $this->assertFalse(is_enrolled(\context_course::instance($instance->courseid), $user));
    }

    public function test_required_question_must_be_answered(): void {
        global $DB;

        $this->resetAfterTest();
        $instance = $this->create_instance();
        $generator = $this->getDataGenerator()->get_plugin_generator('enrol_event');
        $required = $generator->create_question(['enrolid' => $instance->id, 'required' => 1]);
        $optional = $generator->create_question(['enrolid' => $instance->id]);
        $user = $this->getDataGenerator()->create_user();

        foreach ([null, '', '   '] as $empty) {
            $this->assert_refused('errorrequiredanswer', $instance, (int) $user->id, [$required->id => $empty], true);
        }
        $this->assertEquals(0, $DB->count_records('enrol_event_reg'));

        $reg = registration_manager::register((int) $instance->id, (int) $user->id, [$required->id => ' Yes '], true);
        $conditions = ['regid' => $reg->id, 'questionid' => $required->id];
        $this->assertSame('Yes', $DB->get_field('enrol_event_answer', 'value', $conditions));
        $this->assertFalse($DB->record_exists('enrol_event_answer', ['regid' => $reg->id, 'questionid' => $optional->id]));
    }

    public function test_consent_error_comes_before_question_errors(): void {
        $this->resetAfterTest();
        $instance = $this->create_instance();
        $generator = $this->getDataGenerator()->get_plugin_generator('enrol_event');
        $generator->create_question(['enrolid' => $instance->id, 'required' => 1]);
        $user = $this->getDataGenerator()->create_user();
        $this->assert_refused('errorconsentrequired', $instance, (int) $user->id, [], false);
        $errors = registration_manager::validate_answers((int) $instance->id, [], false);
        $this->assertSame('consent', array_key_first($errors));
        $this->assertCount(2, $errors);
    }

    /**
     * Answers per question type.
     *
     * @return array
     */
    public static function answer_provider(): array {
        return [
            'text' => ['text', null, 'Hello', 'Hello'],
            'textarea keeps new lines' => ['textarea', null, "One\nTwo", "One\nTwo"],
            'radio' => ['radio', "A\nB", 'B', 'B'],
            'select' => ['select', "A\nB", 'A', 'A'],
            'checkbox in option order' => ['checkbox', "<18\nB\nC", ['C', '<18'], '["<18","C"]'],
            'checkbox with empty boxes' => ['checkbox', "A\nB", ['', 'B'], '["B"]'],
            'country' => ['country', null, 'ES', 'ES'],
        ];
    }

    /**
     * Answers are stored as the design says, checkboxes as a JSON list.
     *
     * @dataProvider answer_provider
     * @param string $qtype
     * @param string|null $options
     * @param string|array $submitted
     * @param string $stored
     */
    public function test_answers_are_stored(string $qtype, ?string $options, $submitted, string $stored): void {
        global $DB;

        $this->resetAfterTest();
        $instance = $this->create_instance();
        $question = $this->getDataGenerator()->get_plugin_generator('enrol_event')
            ->create_question(['enrolid' => $instance->id, 'qtype' => $qtype, 'options' => $options]);
        $user = $this->getDataGenerator()->create_user();

        $reg = registration_manager::register((int) $instance->id, (int) $user->id, [$question->id => $submitted], true);

        $conditions = ['regid' => $reg->id, 'questionid' => $question->id];
        $this->assertSame($stored, $DB->get_field('enrol_event_answer', 'value', $conditions));
    }

    /**
     * Invalid answers.
     *
     * @return array
     */
    public static function invalid_answer_provider(): array {
        return [
            'radio option not offered' => ['radio', "A\nB", 'C'],
            'select option not offered' => ['select', "A\nB", 'C'],
            'checkbox option not offered' => ['checkbox', "A\nB", ['A', 'C']],
            'country code not valid' => ['country', null, 'ZZ'],
            'array for text' => ['text', null, ['a']],
            'array for radio' => ['radio', "A\nB", ['A']],
        ];
    }

    /**
     * An answer that does not belong to the question is refused.
     *
     * @dataProvider invalid_answer_provider
     * @param string $qtype
     * @param string|null $options
     * @param string|array $submitted
     */
    public function test_invalid_answers_are_refused(string $qtype, ?string $options, $submitted): void {
        global $DB;

        $this->resetAfterTest();
        $instance = $this->create_instance();
        $question = $this->getDataGenerator()->get_plugin_generator('enrol_event')
            ->create_question(['enrolid' => $instance->id, 'qtype' => $qtype, 'options' => $options]);
        $user = $this->getDataGenerator()->create_user();

        $this->assert_refused('errorinvalidanswer', $instance, (int) $user->id, [$question->id => $submitted], true);
        $this->assertEquals(0, $DB->count_records('enrol_event_reg'));
    }

    public function test_answers_that_are_too_long_are_refused(): void {
        $this->resetAfterTest();
        $instance = $this->create_instance();
        $generator = $this->getDataGenerator()->get_plugin_generator('enrol_event');
        $text = $generator->create_question(['enrolid' => $instance->id, 'qtype' => 'text']);
        $user = $this->getDataGenerator()->create_user();

        $errors = registration_manager::validate_answers((int) $instance->id, [$text->id => str_repeat('a', 256)], true);
        $this->assertSame(['errortoolong', registration_manager::MAXTEXT], $errors[$text->id]);
        $fits = [$text->id => str_repeat('a', 255)];
        $this->assertSame([], registration_manager::validate_answers((int) $instance->id, $fits, true));
    }

    public function test_answers_to_unknown_questions_are_ignored(): void {
        global $DB;

        $this->resetAfterTest();
        $instance = $this->create_instance();
        $other = $this->create_instance();
        $question = $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_question(['enrolid' => $other->id]);
        $user = $this->getDataGenerator()->create_user();

        $reg = registration_manager::register((int) $instance->id, (int) $user->id, [$question->id => 'x', 999999 => 'y'], true);
        $this->assertEquals(0, $DB->count_records('enrol_event_answer', ['regid' => $reg->id]));
    }

    public function test_last_seat_and_capacity_boundary(): void {
        global $DB;

        $this->resetAfterTest();
        $instance = $this->create_instance(['maxplaces' => 2]);
        [$first, $second, $third] = [
            $this->getDataGenerator()->create_user(),
            $this->getDataGenerator()->create_user(),
            $this->getDataGenerator()->create_user(),
        ];
        $event = $DB->get_record('enrol_event', ['enrolid' => $instance->id], '*', MUST_EXIST);

        registration_manager::register((int) $instance->id, (int) $first->id, [], true);
        $this->assertFalse(registration_manager::is_full($event));
        registration_manager::register((int) $instance->id, (int) $second->id, [], true);
        $this->assertTrue(registration_manager::is_full($event));

        $this->assert_refused('erroreventfull', $instance, (int) $third->id, [], true);
        $this->assertEquals(2, event_status::count_registered((int) $instance->id));
        $this->assertEquals(0, $DB->count_records('enrol_event_reg', ['enrolid' => $instance->id, 'userid' => $third->id]));
        $this->assertFalse(is_enrolled(\context_course::instance($instance->courseid), $third));
    }

    public function test_full_event_with_waiting_list_still_refuses_in_this_phase(): void {
        $this->resetAfterTest();
        $instance = $this->create_instance(['maxplaces' => 1, 'waitlist' => 1]);
        $first = $this->getDataGenerator()->create_user();
        $second = $this->getDataGenerator()->create_user();
        registration_manager::register((int) $instance->id, (int) $first->id, [], true);
        $this->assert_refused('erroreventfull', $instance, (int) $second->id, [], true);
    }

    public function test_unlimited_event_is_never_full(): void {
        global $DB;

        $this->resetAfterTest();
        $instance = $this->create_instance(['maxplaces' => 0]);
        for ($i = 0; $i < 3; $i++) {
            registration_manager::register((int) $instance->id, (int) $this->getDataGenerator()->create_user()->id, [], true);
        }
        $this->assertFalse(registration_manager::is_full($DB->get_record('enrol_event', ['enrolid' => $instance->id])));
    }

    public function test_waiting_and_cancelled_rows_do_not_take_seats(): void {
        $this->resetAfterTest();
        $instance = $this->create_instance(['maxplaces' => 1]);
        $generator = $this->getDataGenerator()->get_plugin_generator('enrol_event');
        $generator->create_registration([
            'enrolid' => $instance->id,
            'userid' => $this->getDataGenerator()->create_user()->id,
            'status' => event_status::REG_WAITING,
        ]);
        $generator->create_registration([
            'enrolid' => $instance->id,
            'userid' => $this->getDataGenerator()->create_user()->id,
            'status' => event_status::REG_CANCELLED,
        ]);
        $user = $this->getDataGenerator()->create_user();

        $reg = registration_manager::register((int) $instance->id, (int) $user->id, [], true);
        $this->assertNotEmpty($reg->id);
    }

    public function test_registering_again_after_cancelling_reuses_the_row(): void {
        global $DB;

        $this->resetAfterTest();
        $instance = $this->create_instance();
        $question = $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_question(['enrolid' => $instance->id]);
        $user = $this->getDataGenerator()->create_user();

        $first = registration_manager::register((int) $instance->id, (int) $user->id, [$question->id => 'old'], true, 1000 + 0);
        // Phase 7 does the cancelling, this is its result.
        $DB->update_record('enrol_event_reg', (object) [
            'id' => $first->id,
            'status' => event_status::REG_CANCELLED,
            'timecancelled' => 1500,
            'timereminded' => 1600,
            'attended' => 1,
        ]);
        enrol_get_plugin('event')->unenrol_user($instance, $user->id);

        $again = registration_manager::register((int) $instance->id, (int) $user->id, [$question->id => 'new'], true, 2000);

        $this->assertEquals($first->id, $again->id);
        $this->assertEquals(1, $DB->count_records('enrol_event_reg', ['enrolid' => $instance->id, 'userid' => $user->id]));
        $row = $DB->get_record('enrol_event_reg', ['id' => $first->id], '*', MUST_EXIST);
        $this->assertEquals(event_status::REG_REGISTERED, $row->status);
        $this->assertEquals(2000, $row->timeregistered);
        $this->assertEquals(0, $row->timecancelled);
        $this->assertEquals(0, $row->timereminded);
        $this->assertEquals(1000, $row->timecreated);
        $stored = $DB->get_fieldset_select('enrol_event_answer', 'value', 'regid = ?', [$first->id]);
        $this->assertSame(['new'], array_values($stored));
        $this->assertTrue(is_enrolled(\context_course::instance($instance->courseid), $user, '', true));
    }

    public function test_a_failure_while_enrolling_leaves_nothing_behind(): void {
        global $DB;

        $this->resetAfterTest();
        $instance = $this->create_instance();
        $user = $this->getDataGenerator()->create_user();
        // The enrolment fails after the registration row and the answers are saved.
        $this->redirectHook(\core_enrol\hook\after_user_enrolled::class, static function (): void {
            throw new \RuntimeException('Enrolment failed');
        });

        try {
            registration_manager::register((int) $instance->id, (int) $user->id, [], true);
            $thrown = null;
        } catch (\RuntimeException $e) {
            $thrown = $e;
        }
        $this->assertNotNull($thrown);
        $this->assertEquals(0, $DB->count_records('enrol_event_reg'));
        $this->assertEquals(0, $DB->count_records('user_enrolments', ['enrolid' => $instance->id]));
    }

    public function test_unknown_instance_is_refused(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->assert_refused('errornotavailable', (object) ['id' => 123456], (int) $user->id);
    }

    public function test_has_course_access(): void {
        $this->resetAfterTest();
        $instance = $this->create_instance();
        $user = $this->getDataGenerator()->create_user();
        $this->assertFalse(registration_manager::has_course_access($instance, (int) $user->id));
        $this->assertFalse(registration_manager::has_course_access($instance, 0));
        $this->getDataGenerator()->enrol_user($user->id, $instance->courseid);
        $this->assertTrue(registration_manager::has_course_access($instance, (int) $user->id));
    }
}
