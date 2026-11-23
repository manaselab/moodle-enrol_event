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
 * Tests for the event status.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \enrol_event\local\event_status
 */
final class event_status_test extends \advanced_testcase {
    /** @var int Fixed current time. */
    private const NOW = 1800000000;

    /**
     * Builds the instance and event rows.
     *
     * @param array $instance overrides for the enrol row
     * @param array $event overrides for the enrol_event row
     * @return \stdClass[]
     */
    private function rows(array $instance = [], array $event = []): array {
        return [
            (object) ($instance + ['status' => ENROL_INSTANCE_ENABLED, 'enrolstartdate' => 0, 'enrolenddate' => 0]),
            (object) ($event + ['timeend' => self::NOW + HOURSECS, 'maxplaces' => 0, 'waitlist' => 0]),
        ];
    }

    public function test_open(): void {
        [$instance, $event] = $this->rows();
        $this->assertSame('open', event_status::compute($instance, $event, 5, null, self::NOW));
        $this->assertSame('success', event_status::tone('open'));
    }

    public function test_full_and_places_left(): void {
        [$instance, $event] = $this->rows([], ['maxplaces' => 10]);
        $this->assertSame('open', event_status::compute($instance, $event, 9, null, self::NOW));
        $this->assertSame('full', event_status::compute($instance, $event, 10, null, self::NOW));
        $this->assertSame('full', event_status::compute($instance, $event, 12, null, self::NOW));
        $this->assertSame(1, event_status::places_left($event, 9));
        $this->assertSame(0, event_status::places_left($event, 12));
        $this->assertNull(event_status::places_left((object) ['maxplaces' => 0], 3));
        $this->assertSame('danger', event_status::tone('full'));
    }

    public function test_can_register(): void {
        [, $event] = $this->rows([], ['waitlist' => 0]);
        $this->assertTrue(event_status::can_register('open', $event));
        $this->assertFalse(event_status::can_register('full', $event));
        $event->waitlist = 1;
        $this->assertTrue(event_status::can_register('full', $event));
        $this->assertFalse(event_status::can_register('closed', $event));
        $this->assertFalse(event_status::can_register('past', $event));
    }

    public function test_past_wins_over_registration_window(): void {
        [$instance, $event] = $this->rows(['enrolenddate' => self::NOW - 10], ['timeend' => self::NOW]);
        $this->assertSame('past', event_status::compute($instance, $event, 0, null, self::NOW));
        $this->assertSame('neutral', event_status::tone('past'));
    }

    public function test_closed_and_not_yet_open(): void {
        [$instance, $event] = $this->rows(['enrolenddate' => self::NOW - 1]);
        $this->assertSame('closed', event_status::compute($instance, $event, 0, null, self::NOW));
        $this->assertSame('neutral', event_status::tone('closed'));

        [$instance, $event] = $this->rows(['enrolstartdate' => self::NOW + 1]);
        $this->assertSame('notyet', event_status::compute($instance, $event, 0, null, self::NOW));
        $this->assertSame('info', event_status::tone('notyet'));

        [$instance, $event] = $this->rows(['status' => ENROL_INSTANCE_DISABLED]);
        $this->assertSame('closed', event_status::compute($instance, $event, 0, null, self::NOW));
    }

    public function test_registered_and_waiting_users(): void {
        [$instance, $event] = $this->rows([], ['maxplaces' => 1]);
        $this->assertSame('registered', event_status::compute($instance, $event, 1, event_status::REG_REGISTERED, self::NOW));
        $this->assertSame('waiting', event_status::compute($instance, $event, 1, event_status::REG_WAITING, self::NOW));
        $this->assertSame('full', event_status::compute($instance, $event, 1, event_status::REG_CANCELLED, self::NOW));
        $this->assertSame('progress', event_status::tone('waiting'));
        $this->assertSame('success', event_status::tone('registered'));
    }

    public function test_counts_only_registered_rows(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->get_plugin_generator('enrol_event')
            ->create_instance(['courseid' => $course->id]);
        $users = [];
        foreach ([0, 0, 1, 2] as $status) {
            $user = $this->getDataGenerator()->create_user();
            $users[] = $user;
            $DB->insert_record('enrol_event_reg', [
                'enrolid' => $instance->id, 'userid' => $user->id, 'status' => $status, 'source' => 0,
                'timeregistered' => 1, 'timecreated' => 1, 'timemodified' => 1,
            ]);
        }

        $this->assertSame(2, event_status::count_registered((int) $instance->id));
        $this->assertSame(1, event_status::get_user_status((int) $instance->id, (int) $users[2]->id));
        $this->assertNull(event_status::get_user_status((int) $instance->id, 0));
        $this->assertNull(event_status::get_user_status((int) $instance->id, (int) $this->getDataGenerator()->create_user()->id));
    }
}
