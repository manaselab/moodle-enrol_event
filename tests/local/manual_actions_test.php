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

use enrol_event\event\registration_cancelled;
use enrol_event\event\registration_promoted;

/**
 * Tests for the manual actions of managers: promote, mark attended, resend, cancel.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \enrol_event\local\waitlist_manager
 * @covers     \enrol_event\local\registration_manager
 */
final class manual_actions_test extends \advanced_testcase {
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
        \cache::make('enrol_event', 'ratelimit')->purge();
    }

    /**
     * Creates an event with one place and a waiting list.
     *
     * @param array $record
     * @return \stdClass the enrol instance
     */
    private function create_instance(array $record = []): \stdClass {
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
     * Registers a new user through the registration service.
     *
     * @param \stdClass $instance
     * @return \stdClass the registration row
     */
    private function register(\stdClass $instance): \stdClass {
        $user = $this->getDataGenerator()->create_user();
        return registration_manager::register((int) $instance->id, (int) $user->id, [], true);
    }

    public function test_promote_user_enrols_above_capacity_and_sends_the_message(): void {
        global $DB;

        $instance = $this->create_instance();
        $first = $this->register($instance);
        $waiting = $this->register($instance);
        $this->assertSame(event_status::REG_WAITING, (int) $waiting->status);

        $messages = $this->redirectMessages();
        $reg = waitlist_manager::promote_user((int) $instance->id, (int) $waiting->id, 2);

        $this->assertSame(event_status::REG_REGISTERED, (int) $reg->status);
        $this->assertSame(event_status::REG_REGISTERED, (int) $DB->get_field('enrol_event_reg', 'status', ['id' => $waiting->id]));
        $this->assertSame(2, event_status::count_registered((int) $instance->id));
        $this->assertTrue($DB->record_exists('user_enrolments', ['enrolid' => $instance->id, 'userid' => $waiting->userid]));
        $this->assertSame(event_status::REG_REGISTERED, (int) $DB->get_field('enrol_event_reg', 'status', ['id' => $first->id]));
        $sent = $messages->get_messages();
        $this->assertCount(1, $sent);
        $this->assertSame('registration_promoted', $sent[0]->eventtype);
    }

    public function test_promote_user_fires_the_promoted_event_for_the_actor(): void {
        $instance = $this->create_instance();
        $this->register($instance);
        $waiting = $this->register($instance);
        $manager = $this->getDataGenerator()->create_user();

        $events = $this->redirectEvents();
        waitlist_manager::promote_user((int) $instance->id, (int) $waiting->id, (int) $manager->id);

        $promoted = array_values(array_filter($events->get_events(), static fn($e) => $e instanceof registration_promoted));
        $this->assertCount(1, $promoted);
        $this->assertEquals($manager->id, $promoted[0]->userid);
        $this->assertEquals($waiting->userid, $promoted[0]->relateduserid);
    }

    public function test_promote_user_refuses_a_registration_that_is_not_waiting(): void {
        $instance = $this->create_instance();
        $first = $this->register($instance);

        $this->expectException(registration_exception::class);
        $this->expectExceptionMessage(get_string('errornotwaiting', 'enrol_event'));
        waitlist_manager::promote_user((int) $instance->id, (int) $first->id, 2);
    }

    public function test_promote_user_does_not_touch_the_registration_of_another_instance(): void {
        global $DB;

        $instance = $this->create_instance();
        $other = $this->create_instance(['maxplaces' => 1]);
        $this->register($other);
        $waitingother = $this->register($other);

        try {
            waitlist_manager::promote_user((int) $instance->id, (int) $waitingother->id, 2);
            $this->fail('Expected an exception');
        } catch (registration_exception $e) {
            $this->assertSame('errornotwaiting', $e->errorcode);
        }
        $status = (int) $DB->get_field('enrol_event_reg', 'status', ['id' => $waitingother->id]);
        $this->assertSame(event_status::REG_WAITING, $status);
    }

    public function test_promote_user_refuses_when_the_event_is_over(): void {
        $instance = $this->create_instance();
        $this->register($instance);
        $waiting = $this->register($instance);

        $this->expectException(registration_exception::class);
        $this->expectExceptionMessage(get_string('erroreventpast', 'enrol_event'));
        waitlist_manager::promote_user((int) $instance->id, (int) $waiting->id, 2, self::START + DAYSECS);
    }

    public function test_set_attended_sets_and_clears_the_flag(): void {
        global $DB;

        $instance = $this->create_instance();
        $reg = $this->register($instance);

        registration_manager::set_attended((int) $instance->id, (int) $reg->id, true);
        $this->assertSame(1, (int) $DB->get_field('enrol_event_reg', 'attended', ['id' => $reg->id]));

        registration_manager::set_attended((int) $instance->id, (int) $reg->id, false);
        $this->assertSame(0, (int) $DB->get_field('enrol_event_reg', 'attended', ['id' => $reg->id]));
    }

    public function test_set_attended_refuses_waiting_and_foreign_registrations(): void {
        $instance = $this->create_instance();
        $other = $this->create_instance();
        $this->register($instance);
        $waiting = $this->register($instance);
        $foreign = $this->register($other);

        foreach ([$waiting, $foreign] as $reg) {
            try {
                registration_manager::set_attended((int) $instance->id, (int) $reg->id, true);
                $this->fail('Expected an exception');
            } catch (registration_exception $e) {
                $this->assertSame('errornotregistered', $e->errorcode);
            }
        }
    }

    public function test_resend_message_sends_the_message_of_the_status(): void {
        $instance = $this->create_instance();
        $first = $this->register($instance);
        $waiting = $this->register($instance);

        $messages = $this->redirectMessages();
        $this->assertTrue(registration_manager::resend_message((int) $instance->id, (int) $first->id));
        $this->assertTrue(registration_manager::resend_message((int) $instance->id, (int) $waiting->id));
        $sent = $messages->get_messages();
        $this->assertCount(2, $sent);
        $this->assertSame('registration_confirmed', $sent[0]->eventtype);
        $this->assertSame('registration_waitlisted', $sent[1]->eventtype);
    }

    public function test_resend_message_refuses_cancelled_and_foreign_registrations(): void {
        $instance = $this->create_instance();
        $other = $this->create_instance();
        $reg = $this->register($instance);
        $foreign = $this->register($other);
        registration_manager::cancel((int) $instance->id, (int) $reg->userid, 2);

        foreach ([$reg, $foreign] as $item) {
            try {
                registration_manager::resend_message((int) $instance->id, (int) $item->id);
                $this->fail('Expected an exception');
            } catch (registration_exception $e) {
                $this->assertSame('errornotregistered', $e->errorcode);
            }
        }
    }

    public function test_manager_cancel_promotes_the_next_waiting_user(): void {
        global $DB;

        $instance = $this->create_instance();
        $first = $this->register($instance);
        $waiting = $this->register($instance);
        $manager = $this->getDataGenerator()->create_user();

        $events = $this->redirectEvents();
        registration_manager::cancel((int) $instance->id, (int) $first->userid, (int) $manager->id);

        $this->assertSame(event_status::REG_CANCELLED, (int) $DB->get_field('enrol_event_reg', 'status', ['id' => $first->id]));
        $this->assertSame(event_status::REG_REGISTERED, (int) $DB->get_field('enrol_event_reg', 'status', ['id' => $waiting->id]));
        $classes = array_map('get_class', $events->get_events());
        $this->assertContains(registration_cancelled::class, $classes);
        $this->assertContains(registration_promoted::class, $classes);
    }
}
