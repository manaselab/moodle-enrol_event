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
 * Tests for who may register.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \enrol_event\local\registration_eligibility
 */
final class registration_eligibility_test extends \advanced_testcase {
    /** @var int Event start used by the tests, in the future of every test run. */
    private const START = 4102444800;

    /**
     * Creates an event instance.
     *
     * @param array $record instance fields
     * @return \stdClass the enrol instance
     */
    private function create_instance(array $record = []): \stdClass {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        return $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_instance($record + [
            'courseid' => $course->id,
            'timestart' => self::START,
            'timeend' => self::START + HOURSECS,
        ]);
    }

    /**
     * Returns the blocker of a user for an instance.
     *
     * @param \stdClass $instance
     * @param int $userid
     * @param int|null $now
     * @return string|null
     */
    private function blocker(\stdClass $instance, int $userid, ?int $now = null): ?string {
        global $DB;

        $event = $DB->get_record('enrol_event', ['enrolid' => $instance->id], '*', MUST_EXIST);
        $instance = $DB->get_record('enrol', ['id' => $instance->id], '*', MUST_EXIST);
        return registration_eligibility::get_blocker($instance, $event, $userid, $now);
    }

    public function test_an_eligible_user_has_no_blocker(): void {
        $instance = $this->create_instance();
        $user = $this->getDataGenerator()->create_user();

        $this->assertNull($this->blocker($instance, (int) $user->id));
    }

    public function test_the_instance_and_the_course_must_be_available(): void {
        global $DB;

        $instance = $this->create_instance(['status' => ENROL_INSTANCE_DISABLED]);
        $user = $this->getDataGenerator()->create_user();
        $this->assertSame('errornotavailable', $this->blocker($instance, (int) $user->id));

        $instance = $this->create_instance();
        $DB->set_field('course', 'visible', 0, ['id' => $instance->courseid]);
        $this->assertSame('errornotavailable', $this->blocker($instance, (int) $user->id));
    }

    public function test_the_dates_are_checked_before_the_user(): void {
        $instance = $this->create_instance(['enrolstartdate' => self::START - DAYSECS, 'enrolenddate' => self::START - HOURSECS]);

        $this->assertSame('erroreventpast', $this->blocker($instance, 0, self::START + DAYSECS));
        $this->assertSame('errornotopenyet', $this->blocker($instance, 0, self::START - WEEKSECS));
        $this->assertSame('errorregistrationclosed', $this->blocker($instance, 0, self::START - 60));
        $this->assertSame('errorloginrequired', $this->blocker($instance, 0, self::START - DAYSECS + 60));
    }

    public function test_visitors_guests_and_inactive_users_must_log_in(): void {
        $instance = $this->create_instance();
        $suspended = $this->getDataGenerator()->create_user(['suspended' => 1]);

        $this->assertSame('errorloginrequired', $this->blocker($instance, 0));
        $this->assertSame('errorloginrequired', $this->blocker($instance, (int) guest_user()->id));
        $this->assertSame('errorloginrequired', $this->blocker($instance, (int) $suspended->id));
    }

    public function test_registered_and_waiting_users_are_already_registered(): void {
        $instance = $this->create_instance();
        $generator = $this->getDataGenerator()->get_plugin_generator('enrol_event');
        $registered = $this->getDataGenerator()->create_user();
        $waiting = $this->getDataGenerator()->create_user();
        $generator->create_registration(['enrolid' => $instance->id, 'userid' => $registered->id]);
        $generator->create_registration([
            'enrolid' => $instance->id, 'userid' => $waiting->id, 'status' => event_status::REG_WAITING,
        ]);

        $this->assertSame('erroralreadyregistered', $this->blocker($instance, (int) $registered->id));
        $this->assertSame('erroralreadyregistered', $this->blocker($instance, (int) $waiting->id));
    }

    public function test_a_user_enrolled_by_another_method_is_blocked(): void {
        $instance = $this->create_instance();
        $user = $this->getDataGenerator()->create_user();
        $this->assertFalse(registration_eligibility::has_course_access($instance, (int) $user->id));

        $this->getDataGenerator()->enrol_user($user->id, $instance->courseid, null, 'manual');

        $this->assertTrue(registration_eligibility::has_course_access($instance, (int) $user->id));
        $this->assertFalse(registration_eligibility::has_course_access($instance, 0));
        $this->assertSame('erroralreadyenrolled', $this->blocker($instance, (int) $user->id));
    }

    public function test_the_rate_limit_refuses_the_attempt_over_the_limit(): void {
        $this->resetAfterTest();
        set_config('ratelimituser', 1, 'enrol_event');
        \cache::make('enrol_event', 'ratelimit')->purge();

        registration_eligibility::assert_within_rate_limit(5, '10.0.0.1', 1000);
        try {
            registration_eligibility::assert_within_rate_limit(5, '10.0.0.1', 1001);
            $this->fail('The second attempt was accepted');
        } catch (registration_exception $e) {
            $this->assertSame('errorratelimit', $e->errorcode);
        }
    }
}
