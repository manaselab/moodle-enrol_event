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
 * Tests for the wiring of registrations.php: permissions, confirmation and manual actions.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class registrations_page_test extends \advanced_testcase {
    /** @var int Event start used by the tests, in the future of every test run. */
    private const START = 4102444800;

    #[\Override]
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/enrol/event/lib.php');
        // Messages of a disabled enrolment plugin are not delivered.
        \core\plugininfo\enrol::enable_plugin('event', 1);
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
     * Runs registrations.php.
     *
     * @param int $enrolid
     * @param string $action 'list' or an action name
     * @param int $regid
     * @param bool|null $post true for a POST with the sesskey, false for a POST without it, null for a GET
     * @return string the output
     * @SuppressWarnings(PHPMD.UnusedLocalVariable) the script reads the Moodle globals from the calling scope
     */
    private function run_page(int $enrolid, string $action = 'list', int $regid = 0, ?bool $post = null): string {
        global $CFG, $PAGE, $OUTPUT, $USER, $SITE, $SESSION, $DB, $FULLME;

        $params = ['enrolid' => $enrolid, 'action' => $action, 'regid' => $regid];
        $_GET = $params;
        $_POST = $post === null ? [] : $params + ['sesskey' => $post ? sesskey() : 'wrong'];
        $_REQUEST = $_GET + $_POST;
        $FULLME = $CFG->wwwroot . '/enrol/event/registrations.php?enrolid=' . $enrolid;
        $_SERVER['REQUEST_METHOD'] = $post === null ? 'GET' : 'POST';
        $PAGE = new \moodle_page();
        $OUTPUT = new \bootstrap_renderer();
        ob_start();
        try {
            include($CFG->dirroot . '/enrol/event/registrations.php');
        } finally {
            $output = ob_get_clean();
        }
        return $output;
    }
    // phpcs:enable moodle.Commenting.ValidTags.Invalid

    /**
     * Runs the page and expects a redirect.
     *
     * @param int $enrolid
     * @param string $action
     * @param int $regid
     * @param bool|null $post
     * @return void
     */
    private function run_page_expecting_redirect(int $enrolid, string $action, int $regid, ?bool $post): void {
        try {
            $this->run_page($enrolid, $action, $regid, $post);
            $this->fail('Expected a redirect');
        } catch (\moodle_exception $e) {
            $this->assertSame('redirecterrordetected', $e->errorcode);
        }
    }

    /**
     * Creates an event with one place and a waiting list, a registered user and a waiting user.
     *
     * @return array [instance, registered registration, waiting registration]
     */
    private function create_event(): array {
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_instance([
            'courseid' => $course->id,
            'timestart' => self::START,
            'timeend' => self::START + HOURSECS,
            'maxplaces' => 1,
            'waitlist' => 1,
        ]);
        $firstuser = $this->getDataGenerator()->create_user();
        $waitinguser = $this->getDataGenerator()->create_user();
        $first = registration_manager::register((int) $instance->id, (int) $firstuser->id, [], true);
        $waiting = registration_manager::register((int) $instance->id, (int) $waitinguser->id, [], true);
        return [$instance, $first, $waiting];
    }

    /**
     * Logs in a user with a role in the course of the instance.
     *
     * @param \stdClass $instance
     * @param string $role
     * @return \stdClass
     */
    private function login_as(\stdClass $instance, string $role): \stdClass {
        $user = $this->getDataGenerator()->create_and_enrol(get_course($instance->courseid), $role);
        $this->setUser($user);
        return $user;
    }

    public function test_visitor_is_sent_to_login(): void {
        [$instance] = $this->create_event();
        $this->setUser(0);

        $this->run_page_expecting_redirect((int) $instance->id, 'list', 0, null);
    }

    public function test_the_list_needs_the_viewregistrations_capability(): void {
        [$instance] = $this->create_event();
        $this->login_as($instance, 'student');

        $this->expectException(\required_capability_exception::class);
        $this->run_page((int) $instance->id);
    }

    public function test_the_list_shows_the_report_to_a_teacher(): void {
        [$instance] = $this->create_event();
        $this->login_as($instance, 'teacher');

        $output = $this->run_page((int) $instance->id);

        $this->assertStringContainsString('data-region="core_reportbuilder/report"', $output);
        $this->assertStringContainsString('Registrations', $output);
    }

    public function test_actions_need_the_manage_capability(): void {
        [$instance, , $waiting] = $this->create_event();
        $this->login_as($instance, 'teacher');

        foreach ([null, true] as $post) {
            try {
                $this->run_page((int) $instance->id, 'promote', (int) $waiting->id, $post);
                $this->fail('Expected an exception');
            } catch (\required_capability_exception $e) {
                $this->assertSame('nopermissions', $e->errorcode);
            }
        }
        $this->assertSame(event_status::REG_WAITING, event_status::get_user_status((int) $instance->id, (int) $waiting->userid));
    }

    public function test_get_asks_for_confirmation_and_changes_nothing(): void {
        global $DB;

        [$instance, $first, $waiting] = $this->create_event();
        $this->login_as($instance, 'editingteacher');

        foreach (['attended' => $first, 'cancel' => $first, 'promote' => $waiting, 'resend' => $first] as $action => $reg) {
            $output = $this->run_page((int) $instance->id, $action, (int) $reg->id);
            $this->assertStringContainsString('name="sesskey"', $output);
            $this->assertStringContainsString('Confirm', $output);
        }
        $this->assertSame(event_status::REG_REGISTERED, event_status::get_user_status((int) $instance->id, (int) $first->userid));
        $this->assertSame(event_status::REG_WAITING, event_status::get_user_status((int) $instance->id, (int) $waiting->userid));
        $this->assertSame(0, (int) $DB->get_field('enrol_event_reg', 'attended', ['id' => $first->id]));
    }

    public function test_post_without_sesskey_is_refused(): void {
        [$instance, $first] = $this->create_event();
        $this->login_as($instance, 'editingteacher');

        try {
            $this->run_page((int) $instance->id, 'cancel', (int) $first->id, false);
            $this->fail('Expected an exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidsesskey', $e->errorcode);
        }
        $this->assertSame(event_status::REG_REGISTERED, event_status::get_user_status((int) $instance->id, (int) $first->userid));
    }

    public function test_confirmed_attended_toggles_the_flag(): void {
        global $DB;

        [$instance, $first] = $this->create_event();
        $this->login_as($instance, 'editingteacher');

        $this->run_page_expecting_redirect((int) $instance->id, 'attended', (int) $first->id, true);
        $this->assertSame(1, (int) $DB->get_field('enrol_event_reg', 'attended', ['id' => $first->id]));

        $this->run_page_expecting_redirect((int) $instance->id, 'unattended', (int) $first->id, true);
        $this->assertSame(0, (int) $DB->get_field('enrol_event_reg', 'attended', ['id' => $first->id]));
    }

    public function test_confirmed_cancel_cancels_and_promotes_the_next_user(): void {
        [$instance, $first, $waiting] = $this->create_event();
        $this->login_as($instance, 'editingteacher');
        $context = \context_course::instance($instance->courseid);

        $events = $this->redirectEvents();
        $this->run_page_expecting_redirect((int) $instance->id, 'cancel', (int) $first->id, true);

        $this->assertSame(event_status::REG_CANCELLED, event_status::get_user_status((int) $instance->id, (int) $first->userid));
        $this->assertFalse(is_enrolled($context, $first->userid));
        $this->assertSame(event_status::REG_REGISTERED, event_status::get_user_status((int) $instance->id, (int) $waiting->userid));
        $this->assertTrue(is_enrolled($context, $waiting->userid, '', true));
        $names = array_map('get_class', $events->get_events());
        $this->assertContains(\enrol_event\event\registration_cancelled::class, $names);
        $this->assertContains(\enrol_event\event\registration_promoted::class, $names);
    }

    public function test_confirmed_promote_enrols_the_waiting_user_above_capacity(): void {
        [$instance, , $waiting] = $this->create_event();
        $this->login_as($instance, 'editingteacher');

        $this->run_page_expecting_redirect((int) $instance->id, 'promote', (int) $waiting->id, true);

        $this->assertSame(event_status::REG_REGISTERED, event_status::get_user_status((int) $instance->id, (int) $waiting->userid));
        $this->assertSame(2, event_status::count_registered((int) $instance->id));
        $this->assertTrue(is_enrolled(\context_course::instance($instance->courseid), $waiting->userid, '', true));
    }

    public function test_confirmed_resend_sends_a_message(): void {
        [$instance, $first] = $this->create_event();
        $this->login_as($instance, 'editingteacher');

        $messages = $this->redirectMessages();
        $this->run_page_expecting_redirect((int) $instance->id, 'resend', (int) $first->id, true);

        $this->assertCount(1, $messages->get_messages());
    }

    public function test_a_registration_of_another_instance_cannot_be_acted_on(): void {
        [$instance] = $this->create_event();
        [, $foreign] = $this->create_event();
        $this->login_as($instance, 'editingteacher');

        $this->expectException(\dml_missing_record_exception::class);
        $this->run_page((int) $instance->id, 'cancel', (int) $foreign->id, true);
    }

    public function test_the_instance_course_decides_the_permission(): void {
        [$instance] = $this->create_event();
        [$other] = $this->create_event();
        $this->login_as($other, 'editingteacher');

        $this->run_page_expecting_redirect((int) $instance->id, 'list', 0, null);
    }

    public function test_an_unknown_action_is_refused(): void {
        [$instance, $first] = $this->create_event();
        $this->login_as($instance, 'editingteacher');

        $this->expectException(\invalid_parameter_exception::class);
        $this->run_page((int) $instance->id, 'delete', (int) $first->id, true);
    }
}
