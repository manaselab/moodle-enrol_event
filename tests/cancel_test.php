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

use enrol_event\local\event_status;
use enrol_event\local\registration_manager;

/**
 * Tests for the wiring of cancel.php: login, confirmation and cancellation.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class cancel_test extends \advanced_testcase {
    /** @var int Event start used by the tests, in the future of every test run. */
    private const START = 4102444800;

    #[\Override]
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        $this->resetAfterTest();
        $CFG->forcelogin = 0;
        \cache::make('enrol_event', 'ratelimit')->purge();
    }

    #[\Override]
    protected function tearDown(): void {
        unset($_SERVER['REQUEST_METHOD']);
        parent::tearDown();
    }

    // phpcs:disable moodle.Commenting.ValidTags.Invalid
    /**
     * Runs cancel.php.
     *
     * @param int $enrolid
     * @param bool|null $post true for a POST with the sesskey, false for a POST without it, null for a GET
     * @return string the output
     * @SuppressWarnings(PHPMD.UnusedLocalVariable) the script reads the Moodle globals from the calling scope
     */
    private function run_cancel(int $enrolid, ?bool $post = null): string {
        global $CFG, $PAGE, $OUTPUT, $USER, $SITE, $SESSION, $DB, $FULLME;

        $_GET = ['enrolid' => $enrolid];
        $_POST = $post === null ? [] : ['enrolid' => $enrolid] + ['sesskey' => $post ? sesskey() : 'wrong'];
        $_REQUEST = $_GET + $_POST;
        $FULLME = $CFG->wwwroot . '/enrol/event/cancel.php?enrolid=' . $enrolid;
        $_SERVER['REQUEST_METHOD'] = $post === null ? 'GET' : 'POST';
        $PAGE = new \moodle_page();
        $OUTPUT = new \bootstrap_renderer();
        ob_start();
        try {
            include($CFG->dirroot . '/enrol/event/cancel.php');
        } finally {
            $output = ob_get_clean();
        }
        return $output;
    }
    // phpcs:enable moodle.Commenting.ValidTags.Invalid

    /**
     * Runs cancel.php and expects a redirect.
     *
     * @param int $enrolid
     * @param bool|null $post
     * @return void
     */
    private function run_cancel_expecting_redirect(int $enrolid, ?bool $post = null): void {
        try {
            $this->run_cancel($enrolid, $post);
            $this->fail('Expected a redirect');
        } catch (\moodle_exception $e) {
            $this->assertSame('redirecterrordetected', $e->errorcode);
        }
    }

    /**
     * Creates an event with one place and a waiting list.
     *
     * @param array $record
     * @return \stdClass the enrol instance
     */
    private function create_event(array $record = []): \stdClass {
        $course = $this->getDataGenerator()->create_course();
        return $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_instance($record + [
            'courseid' => $course->id,
            'timestart' => self::START,
            'timeend' => self::START + HOURSECS,
            'maxplaces' => 1,
            'waitlist' => 1,
        ]);
    }

    /**
     * Registers a new user.
     *
     * @param \stdClass $instance
     * @return \stdClass the user
     */
    private function register_user(\stdClass $instance): \stdClass {
        $user = $this->getDataGenerator()->create_user();
        registration_manager::register((int) $instance->id, (int) $user->id, [], true);
        return $user;
    }

    public function test_visitor_is_sent_to_login_and_returns_to_the_confirmation(): void {
        global $SESSION;

        $instance = $this->create_event();
        $this->setUser(0);

        $this->run_cancel_expecting_redirect((int) $instance->id);

        $this->assertStringContainsString('/enrol/event/cancel.php', (string) $SESSION->wantsurl);
        $this->assertStringContainsString('enrolid=' . $instance->id, (string) $SESSION->wantsurl);
    }

    public function test_get_shows_the_question_and_changes_nothing(): void {
        $instance = $this->create_event();
        $user = $this->register_user($instance);
        $waiting = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_registration([
            'enrolid' => $instance->id, 'userid' => $waiting->id, 'status' => event_status::REG_WAITING,
        ]);
        $this->setUser($user);

        $output = $this->run_cancel((int) $instance->id);

        $this->assertStringContainsString('Do you want to cancel your registration?', $output);
        $this->assertStringContainsString('Confirm cancellation', $output);
        $this->assertStringContainsString('Keep my registration', $output);
        $this->assertStringContainsString('name="sesskey"', $output);
        $this->assertSame(event_status::REG_REGISTERED, event_status::get_user_status((int) $instance->id, (int) $user->id));
        $this->assertSame(event_status::REG_WAITING, event_status::get_user_status((int) $instance->id, (int) $waiting->id));
        $this->assertTrue(is_enrolled(\context_course::instance($instance->courseid), $user, '', true));
    }

    public function test_post_without_sesskey_is_refused(): void {
        $instance = $this->create_event();
        $user = $this->register_user($instance);
        $this->setUser($user);

        try {
            $this->run_cancel((int) $instance->id, false);
            $this->fail('Expected an exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidsesskey', $e->errorcode);
        }
        $this->assertSame(event_status::REG_REGISTERED, event_status::get_user_status((int) $instance->id, (int) $user->id));
        $this->assertTrue(is_enrolled(\context_course::instance($instance->courseid), $user, '', true));
    }

    public function test_confirmed_post_cancels_and_promotes_the_next_user(): void {
        $instance = $this->create_event();
        $user = $this->register_user($instance);
        $next = $this->getDataGenerator()->create_user();
        registration_manager::register((int) $instance->id, (int) $next->id, [], true);
        $context = \context_course::instance($instance->courseid);
        $this->setUser($user);

        $this->run_cancel_expecting_redirect((int) $instance->id, true);

        $this->assertSame(event_status::REG_CANCELLED, event_status::get_user_status((int) $instance->id, (int) $user->id));
        $this->assertFalse(is_enrolled($context, $user));
        $this->assertSame(event_status::REG_REGISTERED, event_status::get_user_status((int) $instance->id, (int) $next->id));
        $this->assertTrue(is_enrolled($context, $next, '', true));
    }

    public function test_a_waiting_user_can_cancel_without_being_enrolled(): void {
        $instance = $this->create_event();
        $first = $this->register_user($instance);
        $waiting = $this->register_user($instance);
        $this->assertSame(event_status::REG_WAITING, event_status::get_user_status((int) $instance->id, (int) $waiting->id));
        $this->setUser($waiting);

        $this->run_cancel_expecting_redirect((int) $instance->id, true);

        $this->assertSame(event_status::REG_CANCELLED, event_status::get_user_status((int) $instance->id, (int) $waiting->id));
        $this->assertSame(event_status::REG_REGISTERED, event_status::get_user_status((int) $instance->id, (int) $first->id));
    }

    public function test_user_without_a_registration_cannot_cancel_another_one(): void {
        $instance = $this->create_event();
        $owner = $this->register_user($instance);
        $this->setUser($this->getDataGenerator()->create_user());

        $get = $this->run_cancel((int) $instance->id);
        $post = $this->run_cancel((int) $instance->id, true);

        $this->assertStringContainsString('You are not registered for this event.', $get);
        $this->assertStringContainsString('You are not registered for this event.', $post);
        $this->assertSame(event_status::REG_REGISTERED, event_status::get_user_status((int) $instance->id, (int) $owner->id));
    }

    public function test_cancelled_registration_cannot_be_cancelled_again(): void {
        $instance = $this->create_event();
        $user = $this->register_user($instance);
        $this->setUser($user);
        $this->run_cancel_expecting_redirect((int) $instance->id, true);

        $output = $this->run_cancel((int) $instance->id, true);

        $this->assertStringContainsString('You are not registered for this event.', $output);
    }

    public function test_registered_user_needs_the_unenrolself_capability(): void {
        global $DB;

        $instance = $this->create_event();
        $user = $this->register_user($instance);
        $context = \context_course::instance($instance->courseid);
        $studentrole = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        assign_capability('enrol/event:unenrolself', CAP_PROHIBIT, $studentrole, $context->id, true);
        $this->setUser($user);

        try {
            $this->run_cancel((int) $instance->id, true);
            $this->fail('Expected an exception');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }
        $this->assertSame(event_status::REG_REGISTERED, event_status::get_user_status((int) $instance->id, (int) $user->id));
    }

    public function test_cancelling_counts_against_the_rate_limit(): void {
        $instance = $this->create_event();
        set_config('ratelimituser', 1, 'enrol_event');
        $user = $this->register_user($instance);
        $this->setUser($user);

        $output = $this->run_cancel((int) $instance->id, true);

        $this->assertStringContainsString('Too many registration attempts. Try again later.', $output);
        $this->assertSame(event_status::REG_REGISTERED, event_status::get_user_status((int) $instance->id, (int) $user->id));
        $this->assertTrue(is_enrolled(\context_course::instance($instance->courseid), $user, '', true));
    }

    public function test_a_past_event_cannot_be_cancelled(): void {
        global $DB;

        $instance = $this->create_event(['timestart' => time() - DAYSECS, 'timeend' => time() - HOURSECS]);
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->get_plugin_generator('enrol_event')
            ->create_registration(['enrolid' => $instance->id, 'userid' => $user->id]);
        enrol_get_plugin('event')->enrol_user($instance, $user->id, (int) $instance->roleid);
        $this->setUser($user);

        $output = $this->run_cancel((int) $instance->id, true);

        $this->assertStringContainsString('This event has already ended.', $output);
        $this->assertEquals(
            event_status::REG_REGISTERED,
            $DB->get_field('enrol_event_reg', 'status', ['userid' => $user->id, 'enrolid' => $instance->id])
        );
    }

    public function test_unknown_instance_is_an_error(): void {
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\dml_missing_record_exception::class);
        $this->run_cancel(999999);
    }
}
