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
 * Tests for the registration events.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \enrol_event\local\registration_events
 */
final class registration_events_test extends \advanced_testcase {
    /**
     * Creates a registration.
     *
     * @return \stdClass[] enrol row, registration row
     */
    private function create_registration(): array {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('enrol_event');
        $instance = $generator->create_instance(['courseid' => $course->id]);
        $user = $this->getDataGenerator()->create_user();
        return [$instance, $generator->create_registration(['enrolid' => $instance->id, 'userid' => $user->id])];
    }

    public function test_each_event_carries_the_registration_and_the_actor(): void {
        [$instance, $reg] = $this->create_registration();
        $sink = $this->redirectEvents();

        registration_events::created($reg, $instance, 7);
        registration_events::waitlisted($reg, $instance, 7);
        registration_events::cancelled($reg, $instance, 7);
        registration_events::promoted([$reg, $reg], $instance, 7);

        $events = $sink->get_events();
        $this->assertSame([
            \enrol_event\event\registration_created::class,
            \enrol_event\event\registration_waitlisted::class,
            \enrol_event\event\registration_cancelled::class,
            \enrol_event\event\registration_promoted::class,
            \enrol_event\event\registration_promoted::class,
        ], array_map('get_class', $events));
        foreach ($events as $event) {
            $this->assertEquals($reg->id, $event->objectid);
            $this->assertEquals(7, $event->userid);
            $this->assertEquals($reg->userid, $event->relateduserid);
            $this->assertEquals($instance->id, $event->other['enrolid']);
        }
    }
}
