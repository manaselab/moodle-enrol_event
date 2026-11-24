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

namespace enrol_event;

/**
 * Tests for the wiring of view.php: the registration form and its submission.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class view_test extends \advanced_testcase {
    // phpcs:disable moodle.Commenting.ValidTags.Invalid
    /**
     * Runs view.php.
     *
     * @param array $get query parameters
     * @param array|null $post raw POST data, null for a GET request
     * @return string the output
     * @SuppressWarnings(PHPMD.UnusedLocalVariable) the script reads the Moodle globals from the calling scope
     */
    private function run_view(array $get, ?array $post = null): string {
        // The script expects the Moodle globals, as when it runs at the top level.
        global $CFG, $PAGE, $OUTPUT, $USER, $SITE, $SESSION, $DB;

        $_GET = $get;
        $_POST = $post ?? [];
        $_REQUEST = $get + ($post ?? []);
        $PAGE = new \moodle_page();
        $OUTPUT = new \bootstrap_renderer();
        ob_start();
        try {
            include($CFG->dirroot . '/enrol/event/view.php');
        } finally {
            $output = ob_get_clean();
        }
        return $output;
    }
    // phpcs:enable moodle.Commenting.ValidTags.Invalid

    #[\Override]
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        $this->resetAfterTest();
        $CFG->forcelogin = 0;
    }

    /**
     * Builds the POST data of a form submission.
     *
     * @param array $values submitted values
     * @return array
     */
    private function submission(array $values): array {
        $_POST = [];
        \enrol_event\form\registration_form::mock_submit($values);
        return $_POST;
    }

    /**
     * Runs view.php and expects it to redirect.
     *
     * @param array $get
     * @param array|null $post
     * @return void
     */
    private function run_view_expecting_redirect(array $get, ?array $post = null): void {
        try {
            $this->run_view($get, $post);
            $this->fail('Expected a redirect');
        } catch (\moodle_exception $e) {
            $this->assertSame('redirecterrordetected', $e->errorcode);
        }
    }

    /**
     * Creates an event.
     *
     * @param array $record instance fields
     * @return \stdClass the enrol instance
     */
    private function create_event(array $record = []): \stdClass {
        $course = $this->getDataGenerator()->create_course();
        return $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_instance($record + [
            'courseid' => $course->id,
            'timestart' => 4102444800,
            'timeend' => 4102448400,
        ]);
    }

    public function test_visitor_sees_the_landing_page(): void {
        $instance = $this->create_event();
        $this->setUser(0);
        $output = $this->run_view(['id' => $instance->id]);
        $this->assertStringContainsString('enrol-event-landing', $output);
        $this->assertStringNotContainsString('name="consent"', $output);
    }

    public function test_visitor_asking_to_register_is_sent_to_login_and_back(): void {
        global $SESSION;

        $instance = $this->create_event();
        $this->setUser(0);
        $this->run_view_expecting_redirect(['id' => $instance->id, 'register' => 1]);
        $this->assertStringContainsString('register=1', (string) $SESSION->wantsurl);
        $this->assertStringContainsString('/enrol/event/view.php', (string) $SESSION->wantsurl);
    }

    public function test_guest_asking_to_register_is_sent_to_login(): void {
        global $SESSION;

        $instance = $this->create_event();
        $this->setGuestUser();
        $this->run_view_expecting_redirect(['id' => $instance->id, 'register' => 1]);
        $this->assertStringContainsString('register=1', (string) $SESSION->wantsurl);
    }

    public function test_logged_in_user_gets_the_form(): void {
        $instance = $this->create_event(['privacynotice' => '<p>Notice text</p>']);
        $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_question(['enrolid' => $instance->id]);
        $this->setUser($this->getDataGenerator()->create_user());

        $output = $this->run_view(['id' => $instance->id, 'register' => 1]);

        $this->assertStringContainsString('name="consent"', $output);
        $this->assertStringContainsString('Notice text', $output);
        $this->assertStringContainsString('enrol-event-landing', $output);
        $this->assertStringContainsString('name="sesskey"', $output);
    }

    public function test_the_form_is_not_shown_without_register(): void {
        $instance = $this->create_event();
        $this->setUser($this->getDataGenerator()->create_user());
        $output = $this->run_view(['id' => $instance->id]);
        $this->assertStringNotContainsString('name="consent"', $output);
        $this->assertStringContainsString('register=1', $output);
    }

    public function test_the_form_is_reachable_by_slug(): void {
        $this->create_event(['slug' => 'spring-meetup']);
        $this->setUser($this->getDataGenerator()->create_user());
        $output = $this->run_view(['e' => 'spring-meetup', 'register' => 1]);
        $this->assertStringContainsString('name="consent"', $output);
    }

    public function test_valid_submit_registers_and_redirects(): void {
        global $DB;

        $instance = $this->create_event();
        $question = $this->getDataGenerator()->get_plugin_generator('enrol_event')
            ->create_question(['enrolid' => $instance->id, 'required' => 1]);
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $post = $this->submission(['consent' => 1, 'q_' . $question->id => 'Answer', 'enrolid' => $instance->id]);

        $this->run_view_expecting_redirect(['id' => $instance->id, 'register' => 1], $post);

        $reg = $DB->get_record('enrol_event_reg', ['enrolid' => $instance->id, 'userid' => $user->id], '*', MUST_EXIST);
        $this->assertSame('Answer', $DB->get_field('enrol_event_answer', 'value', ['regid' => $reg->id]));
        $this->assertTrue(is_enrolled(\context_course::instance($instance->courseid), $user, '', true));
    }

    public function test_submit_without_consent_shows_the_error_and_registers_nobody(): void {
        global $DB;

        $instance = $this->create_event();
        $this->setUser($this->getDataGenerator()->create_user());
        $post = $this->submission(['consent' => 0, 'enrolid' => $instance->id]);

        $output = $this->run_view(['id' => $instance->id, 'register' => 1], $post);

        $this->assertStringContainsString('You must accept the privacy notice to register.', $output);
        $this->assertEquals(0, $DB->count_records('enrol_event_reg'));
    }

    public function test_submit_with_a_bad_sesskey_is_refused(): void {
        global $DB;

        $instance = $this->create_event();
        $this->setUser($this->getDataGenerator()->create_user());
        $post = $this->submission(['consent' => 1, 'enrolid' => $instance->id]);
        $post['sesskey'] = 'wrong';

        try {
            $this->run_view(['id' => $instance->id, 'register' => 1], $post);
            $this->fail('Expected an exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidsesskey', $e->errorcode);
        }
        $this->assertEquals(0, $DB->count_records('enrol_event_reg'));
    }

    public function test_the_hidden_enrol_id_cannot_redirect_the_registration_to_another_event(): void {
        global $DB;

        $instance = $this->create_event();
        $other = $this->create_event();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $post = $this->submission(['consent' => 1, 'enrolid' => $other->id]);

        $this->run_view_expecting_redirect(['id' => $instance->id, 'register' => 1], $post);

        $this->assertTrue($DB->record_exists('enrol_event_reg', ['enrolid' => $instance->id, 'userid' => $user->id]));
        $this->assertFalse($DB->record_exists('enrol_event_reg', ['enrolid' => $other->id]));
    }

    public function test_full_event_shows_a_notice_instead_of_the_form(): void {
        $instance = $this->create_event(['maxplaces' => 1]);
        $generator = $this->getDataGenerator();
        \enrol_event\local\registration_manager::register((int) $instance->id, (int) $generator->create_user()->id, [], true);
        $this->setUser($generator->create_user());

        $output = $this->run_view(['id' => $instance->id, 'register' => 1]);

        $this->assertStringContainsString('This event is full.', $output);
        $this->assertStringNotContainsString('name="consent"', $output);
    }

    public function test_full_event_with_a_waiting_list_shows_the_form_with_a_notice(): void {
        $instance = $this->create_event(['maxplaces' => 1, 'waitlist' => 1]);
        $generator = $this->getDataGenerator();
        \enrol_event\local\registration_manager::register((int) $instance->id, (int) $generator->create_user()->id, [], true);
        $this->setUser($generator->create_user());

        $output = $this->run_view(['id' => $instance->id, 'register' => 1]);

        $this->assertStringContainsString('you join the waiting list', $output);
        $this->assertStringContainsString('name="consent"', $output);
        $this->assertStringContainsString('Join the waiting list', $output);
    }

    public function test_submit_on_a_full_event_joins_the_waiting_list_without_enrolling(): void {
        global $DB;

        $instance = $this->create_event(['maxplaces' => 1, 'waitlist' => 1]);
        $generator = $this->getDataGenerator();
        \enrol_event\local\registration_manager::register((int) $instance->id, (int) $generator->create_user()->id, [], true);
        $user = $generator->create_user();
        $this->setUser($user);
        $post = $this->submission(['consent' => 1, 'enrolid' => $instance->id]);

        $this->run_view_expecting_redirect(['id' => $instance->id, 'register' => 1], $post);

        $this->assertEquals(
            \enrol_event\local\event_status::REG_WAITING,
            $DB->get_field('enrol_event_reg', 'status', ['enrolid' => $instance->id, 'userid' => $user->id])
        );
        $this->assertFalse(is_enrolled(\context_course::instance($instance->courseid), $user));
    }

    public function test_waiting_user_sees_the_notice_and_the_cancel_link(): void {
        $instance = $this->create_event(['maxplaces' => 1, 'waitlist' => 1]);
        $generator = $this->getDataGenerator();
        \enrol_event\local\registration_manager::register((int) $instance->id, (int) $generator->create_user()->id, [], true);
        $user = $generator->create_user();
        \enrol_event\local\registration_manager::register((int) $instance->id, (int) $user->id, [], true);
        $this->setUser($user);

        $output = $this->run_view(['id' => $instance->id]);

        $this->assertStringContainsString('You are on the waiting list.', $output);
        $this->assertStringContainsString('enrol-event-landing__cancel', $output);
        $this->assertStringContainsString('/enrol/event/cancel.php?enrolid=' . $instance->id, $output);
        $this->assertStringNotContainsString('enrol-event-landing__register', $output);
    }

    public function test_registered_user_sees_the_state_and_no_form(): void {
        $instance = $this->create_event();
        $user = $this->getDataGenerator()->create_user();
        \enrol_event\local\registration_manager::register((int) $instance->id, (int) $user->id, [], true);
        $this->setUser($user);

        $output = $this->run_view(['id' => $instance->id, 'register' => 1]);

        $this->assertStringContainsString('You are already registered for this event.', $output);
        $this->assertStringContainsString('enrol-event-landing__course', $output);
        $this->assertStringNotContainsString('name="consent"', $output);
    }

    public function test_user_enrolled_by_another_method_sees_a_notice(): void {
        $instance = $this->create_event();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $instance->courseid, 'student', 'manual');
        $this->setUser($user);

        $output = $this->run_view(['id' => $instance->id, 'register' => 1]);

        $this->assertStringContainsString('You already have access to this space.', $output);
        $this->assertStringNotContainsString('name="consent"', $output);
    }

    public function test_cancel_goes_back_to_the_landing_page(): void {
        global $DB;

        $instance = $this->create_event();
        $this->setUser($this->getDataGenerator()->create_user());
        $post = $this->submission(['cancel' => 'Cancel', 'enrolid' => $instance->id]);

        $this->run_view_expecting_redirect(['id' => $instance->id, 'register' => 1], $post);
        $this->assertEquals(0, $DB->count_records('enrol_event_reg'));
    }

    public function test_closed_registration_shows_a_notice(): void {
        $instance = $this->create_event(['enrolenddate' => time() - DAYSECS, 'enrolstartdate' => time() - 2 * DAYSECS]);
        $this->setUser($this->getDataGenerator()->create_user());
        $output = $this->run_view(['id' => $instance->id, 'register' => 1]);
        $this->assertStringContainsString('Registration is closed.', $output);
        $this->assertStringNotContainsString('name="consent"', $output);
    }
}
