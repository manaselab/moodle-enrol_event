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
 * Tests for saving a registration.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \enrol_event\local\registration_store
 */
final class registration_store_test extends \advanced_testcase {
    /**
     * Creates an event instance.
     *
     * @return \stdClass the enrol instance
     */
    private function create_instance(): \stdClass {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        return $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_instance(['courseid' => $course->id]);
    }

    public function test_a_registered_status_enrols_the_user(): void {
        global $DB;

        $instance = $this->create_instance();
        $user = $this->getDataGenerator()->create_user();

        $reg = registration_store::save($instance, (int) $user->id, [], 100, event_status::REG_REGISTERED);

        $this->assertSame(event_status::REG_REGISTERED, (int) $reg->status);
        $this->assertTrue($DB->record_exists('user_enrolments', ['enrolid' => $instance->id, 'userid' => $user->id]));
    }

    public function test_a_waiting_status_does_not_enrol_the_user_and_stores_the_answers(): void {
        global $DB;

        $instance = $this->create_instance();
        $user = $this->getDataGenerator()->create_user();
        $question = $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_question(['enrolid' => $instance->id]);

        $reg = registration_store::save($instance, (int) $user->id, [$question->id => 'x'], 100, event_status::REG_WAITING);

        $this->assertSame(event_status::REG_WAITING, (int) $reg->status);
        $this->assertFalse($DB->record_exists('user_enrolments', ['enrolid' => $instance->id, 'userid' => $user->id]));
        $this->assertSame('x', $DB->get_field('enrol_event_answer', 'value', ['regid' => $reg->id, 'questionid' => $question->id]));
    }

    public function test_a_cancelled_row_is_reused_and_its_answers_replaced(): void {
        global $DB;

        $instance = $this->create_instance();
        $user = $this->getDataGenerator()->create_user();
        $question = $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_question(['enrolid' => $instance->id]);
        $first = registration_store::save($instance, (int) $user->id, [$question->id => 'old'], 100, event_status::REG_WAITING);

        $second = registration_store::save($instance, (int) $user->id, [$question->id => 'new'], 200, event_status::REG_REGISTERED);

        $this->assertEquals($first->id, $second->id);
        $this->assertSame(1, $DB->count_records('enrol_event_reg', ['enrolid' => $instance->id]));
        $this->assertSame('new', $DB->get_field('enrol_event_answer', 'value', ['regid' => $second->id]));
    }
}
