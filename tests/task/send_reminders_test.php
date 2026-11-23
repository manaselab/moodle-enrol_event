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

namespace enrol_event\task;

use enrol_event\local\event_status;
use enrol_event\local\notifier;

/**
 * Tests for the reminder task.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \enrol_event\task\send_reminders
 */
final class send_reminders_test extends \advanced_testcase {
    /** @var int Event start used by the tests: 2100-01-01 00:00 UTC. */
    private const START = 4102444800;

    /** @var int Hours before the start of the reminder. */
    private const HOURS = 24;

    #[\Override]
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/enrol/event/lib.php');
        // Messages of a disabled enrolment plugin are not delivered.
        \core\plugininfo\enrol::enable_plugin('event', 1);
    }

    /**
     * Creates a course with an event instance.
     *
     * @param array $record instance fields
     * @return \stdClass the enrol instance
     */
    private function create_instance(array $record = []): \stdClass {
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Spring meetup']);
        return $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_instance($record + [
            'courseid' => $course->id,
            'timestart' => self::START,
            'timeend' => self::START + HOURSECS,
            'timezone' => 'Asia/Tokyo',
            'modality' => \enrol_event_plugin::MODALITY_ONLINE,
            'meetingurl' => 'https://meet.example.com/room-1',
            'reminderhours' => self::HOURS,
        ]);
    }

    /**
     * Adds a registration row for a new user.
     *
     * @param \stdClass $instance
     * @param array $record registration fields
     * @return \stdClass
     */
    private function add_registration(\stdClass $instance, array $record = []): \stdClass {
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Ada']);
        return $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_registration($record + [
            'enrolid' => $instance->id,
            'userid' => $user->id,
        ]);
    }

    /**
     * Returns the time of the reminder of a registration.
     *
     * @param \stdClass $reg
     * @return int
     */
    private function reminded(\stdClass $reg): int {
        global $DB;

        return (int) $DB->get_field('enrol_event_reg', 'timereminded', ['id' => $reg->id]);
    }

    public function test_get_name(): void {
        $this->assertSame('Send event reminders', (new send_reminders())->get_name());
    }

    /**
     * Times around the window of an event that starts at START with a reminder 24 hours before.
     *
     * @return array
     */
    public static function window_provider(): array {
        $open = self::START - self::HOURS * HOURSECS;
        return [
            'one second before the window' => [$open - 1, 0],
            'exact start of the window' => [$open, 1],
            'inside the window' => [$open + 5 * HOURSECS, 1],
            'last second before the event' => [self::START - 1, 1],
            'event started' => [self::START, 0],
            'event over' => [self::START + 2 * HOURSECS, 0],
        ];
    }

    /**
     * Checks which reminders go out at a given time.
     *
     * @param int $now
     * @param int $expected reminders sent
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('window_provider')]
    public function test_the_window_of_the_reminder(int $now, int $expected): void {
        $instance = $this->create_instance();
        $reg = $this->add_registration($instance);
        $sink = $this->redirectMessages();

        $this->assertSame($expected, send_reminders::send_due($now));

        $this->assertCount($expected, $sink->get_messages());
        $this->assertSame($expected ? $now : 0, $this->reminded($reg));
    }

    public function test_the_reminder_content(): void {
        $instance = $this->create_instance(['timezone' => 'America/New_York']);
        $reg = $this->add_registration($instance);
        $sink = $this->redirectMessages();

        send_reminders::send_due(self::START - HOURSECS);

        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame(notifier::REMINDER, $messages[0]->eventtype);
        $this->assertEquals($reg->userid, $messages[0]->useridto);
        $this->assertSame('Reminder: Spring meetup', $messages[0]->subject);
        $this->assertStringContainsString('19:00 - 20:00', $messages[0]->fullmessage);
        $this->assertStringContainsString('https://meet.example.com/room-1', $messages[0]->fullmessage);
        $this->assertStringContainsString('enrol/event/cancel.php?enrolid=' . $instance->id, $messages[0]->fullmessage);
    }

    public function test_a_second_run_sends_nothing(): void {
        $instance = $this->create_instance();
        $this->add_registration($instance);
        $this->add_registration($instance);
        $sink = $this->redirectMessages();
        $now = self::START - HOURSECS;

        $this->assertSame(2, send_reminders::send_due($now));
        $this->assertSame(0, send_reminders::send_due($now));
        $this->assertSame(0, send_reminders::send_due($now + 60));

        $this->assertCount(2, $sink->get_messages());
    }

    public function test_only_registered_users_not_reminded_before_are_picked(): void {
        $instance = $this->create_instance();
        $registered = $this->add_registration($instance);
        $waiting = $this->add_registration($instance, ['status' => event_status::REG_WAITING]);
        $cancelled = $this->add_registration($instance, ['status' => event_status::REG_CANCELLED]);
        $reminded = $this->add_registration($instance, ['timereminded' => 1234]);
        $sink = $this->redirectMessages();

        $this->assertSame(1, send_reminders::send_due(self::START - HOURSECS));

        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertEquals($registered->userid, $messages[0]->useridto);
        $this->assertSame(0, $this->reminded($waiting));
        $this->assertSame(0, $this->reminded($cancelled));
        $this->assertSame(1234, $this->reminded($reminded));
    }

    public function test_instances_without_reminder_or_disabled_and_hidden_courses_are_skipped(): void {
        global $DB;

        $none = $this->create_instance(['reminderhours' => 0]);
        $this->add_registration($none);
        $disabled = $this->create_instance(['reminderhours' => self::HOURS]);
        $this->add_registration($disabled);
        enrol_get_plugin('event')->update_status($disabled, ENROL_INSTANCE_DISABLED);
        $hidden = $this->create_instance();
        $this->add_registration($hidden);
        $DB->set_field('course', 'visible', 0, ['id' => $hidden->courseid]);
        $sink = $this->redirectMessages();

        $this->assertSame(0, send_reminders::send_due(self::START - HOURSECS));

        $this->assertSame([], $sink->get_messages());
    }

    public function test_each_instance_uses_its_own_hours(): void {
        $short = $this->create_instance(['reminderhours' => 2]);
        $shortreg = $this->add_registration($short);
        $long = $this->create_instance(['reminderhours' => 48]);
        $longreg = $this->add_registration($long);
        $this->redirectMessages();

        $this->assertSame(1, send_reminders::send_due(self::START - 10 * HOURSECS));
        $this->assertSame(0, $this->reminded($shortreg));
        $this->assertGreaterThan(0, $this->reminded($longreg));

        $this->assertSame(1, send_reminders::send_due(self::START - HOURSECS));
        $this->assertGreaterThan(0, $this->reminded($shortreg));
    }

    public function test_users_suspended_or_deleted_are_skipped(): void {
        global $DB;

        $instance = $this->create_instance();
        $suspended = $this->add_registration($instance);
        $DB->set_field('user', 'suspended', 1, ['id' => $suspended->userid]);
        $deleted = $this->add_registration($instance);
        $DB->set_field('user', 'deleted', 1, ['id' => $deleted->userid]);
        $sink = $this->redirectMessages();

        $this->assertSame(0, send_reminders::send_due(self::START - HOURSECS));
        $this->assertSame([], $sink->get_messages());
    }

    public function test_all_pages_of_registrations_are_processed(): void {
        $instance = $this->create_instance();
        $regs = [];
        for ($i = 0; $i < 5; $i++) {
            $regs[] = $this->add_registration($instance);
        }
        $sink = $this->redirectMessages();

        $this->assertSame(5, send_reminders::send_due(self::START - HOURSECS, 2));

        $this->assertCount(5, $sink->get_messages());
        foreach ($regs as $reg) {
            $this->assertGreaterThan(0, $this->reminded($reg));
        }
    }

    public function test_execute_uses_the_current_time(): void {
        $instance = $this->create_instance([
            'timestart' => time() + 3 * HOURSECS,
            'timeend' => time() + 4 * HOURSECS,
            'reminderhours' => 4,
        ]);
        $reg = $this->add_registration($instance);
        $sink = $this->redirectMessages();

        $this->expectOutputString("enrol_event: 1 reminders sent\n");
        (new send_reminders())->execute();

        $this->assertCount(1, $sink->get_messages());
        $this->assertGreaterThan(0, $this->reminded($reg));
    }
}
