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
use enrol_event\event\registration_created;
use enrol_event\event\registration_promoted;
use enrol_event\event\registration_waitlisted;

/**
 * Tests for the waiting list, the promotion and the cancellation service.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \enrol_event\local\waitlist_manager
 * @covers     \enrol_event\local\registration_manager
 * @covers     \enrol_event\observer
 * @covers     \enrol_event\event\registration_waitlisted
 * @covers     \enrol_event\event\registration_promoted
 * @covers     \enrol_event\event\registration_cancelled
 */
final class waitlist_test extends \advanced_testcase {
    /** @var int Event start used by the tests, in the future of every test run. */
    private const START = 4102444800;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        \cache::make('enrol_event', 'ratelimit')->purge();
    }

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
            'maxplaces' => 1,
            'waitlist' => 1,
        ]);
    }

    /**
     * Creates a user.
     *
     * @return int
     */
    private function create_user(): int {
        return (int) $this->getDataGenerator()->create_user()->id;
    }

    /**
     * Adds a waiting row without going through the registration.
     *
     * @param \stdClass $instance
     * @param int $userid
     * @param int $time time of registration
     * @return \stdClass
     */
    private function add_waiting(\stdClass $instance, int $userid, int $time): \stdClass {
        return $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_registration([
            'enrolid' => $instance->id,
            'userid' => $userid,
            'status' => event_status::REG_WAITING,
            'timeregistered' => $time,
        ]);
    }

    /**
     * Returns the status of the row of a user.
     *
     * @param \stdClass $instance
     * @param int $userid
     * @return int|null
     */
    private function reg_status(\stdClass $instance, int $userid): ?int {
        return event_status::get_user_status((int) $instance->id, $userid);
    }

    /**
     * Whether a user has an enrolment of the instance.
     *
     * @param \stdClass $instance
     * @param int $userid
     * @return bool
     */
    private function is_enrolled_here(\stdClass $instance, int $userid): bool {
        global $DB;

        return $DB->record_exists('user_enrolments', ['enrolid' => $instance->id, 'userid' => $userid]);
    }

    /**
     * Counts the events of a class in a sink.
     *
     * @param \phpunit_event_sink $sink
     * @param string $class
     * @return int
     */
    private function count_events(\phpunit_event_sink $sink, string $class): int {
        return count(array_filter($sink->get_events(), static fn($event) => $event instanceof $class));
    }

    public function test_last_place_is_a_registration_and_the_next_user_waits(): void {
        $instance = $this->create_instance(['maxplaces' => 2]);
        [$first, $second, $third] = [$this->create_user(), $this->create_user(), $this->create_user()];
        $sink = $this->redirectEvents();

        $reg = registration_manager::register((int) $instance->id, $first, [], true);
        $this->assertEquals(event_status::REG_REGISTERED, $reg->status);
        $reg = registration_manager::register((int) $instance->id, $second, [], true);
        $this->assertEquals(event_status::REG_REGISTERED, $reg->status);
        $reg = registration_manager::register((int) $instance->id, $third, [], true);

        $this->assertEquals(event_status::REG_WAITING, $reg->status);
        $this->assertSame(event_status::REG_WAITING, $this->reg_status($instance, $third));
        $this->assertFalse($this->is_enrolled_here($instance, $third));
        $this->assertFalse(is_enrolled(\context_course::instance($instance->courseid), $third));
        $this->assertSame(2, event_status::count_registered((int) $instance->id));
        $this->assertSame(2, $this->count_events($sink, registration_created::class));
        $this->assertSame(1, $this->count_events($sink, registration_waitlisted::class));
    }

    public function test_waiting_registration_keeps_the_answers_and_the_consent(): void {
        global $DB;

        $instance = $this->create_instance();
        $question = $this->getDataGenerator()->get_plugin_generator('enrol_event')
            ->create_question(['enrolid' => $instance->id, 'required' => 1]);
        registration_manager::register((int) $instance->id, $this->create_user(), [$question->id => 'One'], true);
        $waiting = $this->create_user();

        $now = time();
        $reg = registration_manager::register((int) $instance->id, $waiting, [$question->id => 'Two'], true, $now);

        $row = $DB->get_record('enrol_event_reg', ['id' => $reg->id], '*', MUST_EXIST);
        $this->assertEquals($now, $row->timeconsented);
        $this->assertEquals($now, $row->timeregistered);
        $this->assertSame('Two', $DB->get_field('enrol_event_answer', 'value', ['regid' => $reg->id]));
    }

    public function test_waiting_registration_still_needs_the_consent(): void {
        $instance = $this->create_instance();
        registration_manager::register((int) $instance->id, $this->create_user(), [], true);
        $waiting = $this->create_user();

        try {
            registration_manager::register((int) $instance->id, $waiting, [], false);
            $this->fail('Expected a refusal');
        } catch (registration_exception $e) {
            $this->assertSame('errorconsentrequired', $e->errorcode);
        }
        $this->assertNull($this->reg_status($instance, $waiting));
    }

    public function test_full_event_without_waiting_list_stores_nothing(): void {
        global $DB;

        $instance = $this->create_instance(['waitlist' => 0]);
        registration_manager::register((int) $instance->id, $this->create_user(), [], true);
        $late = $this->create_user();

        try {
            registration_manager::register((int) $instance->id, $late, [], true);
            $this->fail('Expected a refusal');
        } catch (registration_exception $e) {
            $this->assertSame('erroreventfull', $e->errorcode);
        }
        $this->assertSame(1, $DB->count_records('enrol_event_reg'));
    }

    public function test_waiting_users_are_promoted_oldest_first_then_by_id(): void {
        $instance = $this->create_instance();
        $registered = $this->create_user();
        registration_manager::register((int) $instance->id, $registered, [], true);
        [$late, $tiea, $tieb] = [$this->create_user(), $this->create_user(), $this->create_user()];
        $this->add_waiting($instance, $late, 3000);
        $this->add_waiting($instance, $tiea, 2000);
        $this->add_waiting($instance, $tieb, 2000);

        registration_manager::cancel((int) $instance->id, $registered, $registered);
        $this->assertSame(event_status::REG_REGISTERED, $this->reg_status($instance, $tiea));
        $this->assertSame(event_status::REG_WAITING, $this->reg_status($instance, $tieb));

        registration_manager::cancel((int) $instance->id, $tiea, $tiea);
        $this->assertSame(event_status::REG_REGISTERED, $this->reg_status($instance, $tieb));
        $this->assertSame(event_status::REG_WAITING, $this->reg_status($instance, $late));

        registration_manager::cancel((int) $instance->id, $tieb, $tieb);
        $this->assertSame(event_status::REG_REGISTERED, $this->reg_status($instance, $late));
    }

    public function test_cancelling_a_registration_unenrols_and_promotes_the_next_user(): void {
        global $DB;

        $instance = $this->create_instance();
        $context = \context_course::instance($instance->courseid);
        $first = $this->create_user();
        $second = $this->create_user();
        registration_manager::register((int) $instance->id, $first, [], true);
        registration_manager::register((int) $instance->id, $second, [], true);
        $this->assertTrue(is_enrolled($context, $first));
        $sink = $this->redirectEvents();

        $now = time();
        $reg = registration_manager::cancel((int) $instance->id, $first, $first, $now);

        $this->assertEquals(event_status::REG_CANCELLED, $reg->status);
        $this->assertSame(event_status::REG_CANCELLED, $this->reg_status($instance, $first));
        $this->assertFalse($this->is_enrolled_here($instance, $first));
        $this->assertFalse(is_enrolled($context, $first));
        $this->assertSame(event_status::REG_REGISTERED, $this->reg_status($instance, $second));
        $this->assertTrue($this->is_enrolled_here($instance, $second));
        $this->assertTrue(is_enrolled($context, $second, '', true));
        $this->assertSame(1, event_status::count_registered((int) $instance->id));

        $cancelled = array_values(array_filter($sink->get_events(), static fn($e) => $e instanceof registration_cancelled));
        $promoted = array_values(array_filter($sink->get_events(), static fn($e) => $e instanceof registration_promoted));
        $this->assertCount(1, $cancelled);
        $this->assertCount(1, $promoted);
        $this->assertEquals($first, $cancelled[0]->relateduserid);
        $this->assertEquals($instance->id, $cancelled[0]->other['enrolid']);
        $this->assertEquals($second, $promoted[0]->relateduserid);
        $timecancelled = $DB->get_field('enrol_event_reg', 'timecancelled', ['userid' => $first, 'enrolid' => $instance->id]);
        $this->assertEquals($now, $timecancelled);
    }

    public function test_cancelling_a_waiting_row_does_not_unenrol_or_promote(): void {
        $instance = $this->create_instance();
        $first = $this->create_user();
        registration_manager::register((int) $instance->id, $first, [], true);
        [$waiting, $other] = [$this->create_user(), $this->create_user()];
        $this->add_waiting($instance, $waiting, 1000);
        $this->add_waiting($instance, $other, 2000);
        $sink = $this->redirectEvents();

        registration_manager::cancel((int) $instance->id, $waiting, $waiting);

        $this->assertSame(event_status::REG_CANCELLED, $this->reg_status($instance, $waiting));
        $this->assertSame(event_status::REG_REGISTERED, $this->reg_status($instance, $first));
        $this->assertTrue($this->is_enrolled_here($instance, $first));
        $this->assertSame(event_status::REG_WAITING, $this->reg_status($instance, $other));
        $this->assertSame(0, $this->count_events($sink, registration_promoted::class));
        $this->assertSame(1, $this->count_events($sink, registration_cancelled::class));
    }

    public function test_cancelling_twice_is_refused(): void {
        $instance = $this->create_instance();
        $user = $this->create_user();
        registration_manager::register((int) $instance->id, $user, [], true);
        registration_manager::cancel((int) $instance->id, $user, $user);

        try {
            registration_manager::cancel((int) $instance->id, $user, $user);
            $this->fail('Expected a refusal');
        } catch (registration_exception $e) {
            $this->assertSame('errornotregistered', $e->errorcode);
        }
    }

    public function test_cancelling_without_a_registration_is_refused(): void {
        $instance = $this->create_instance();
        $this->expectException(registration_exception::class);
        registration_manager::cancel((int) $instance->id, $this->create_user(), 2);
    }

    public function test_cancelling_only_removes_the_enrolment_of_this_instance(): void {
        $instance = $this->create_instance(['maxplaces' => 0]);
        $user = $this->create_user();
        $this->getDataGenerator()->get_plugin_generator('enrol_event')
            ->create_registration(['enrolid' => $instance->id, 'userid' => $user]);
        $this->getDataGenerator()->enrol_user($user, $instance->courseid, 'student', 'manual');
        $context = \context_course::instance($instance->courseid);

        registration_manager::cancel((int) $instance->id, $user, $user);

        $this->assertSame(event_status::REG_CANCELLED, $this->reg_status($instance, $user));
        $this->assertTrue(is_enrolled($context, $user, '', true));
    }

    public function test_cancelled_user_can_register_again_and_reuses_the_row(): void {
        global $DB;

        $instance = $this->create_instance(['maxplaces' => 0]);
        $user = $this->create_user();
        $first = registration_manager::register((int) $instance->id, $user, [], true);
        registration_manager::cancel((int) $instance->id, $user, $user);

        $again = registration_manager::register((int) $instance->id, $user, [], true);

        $this->assertEquals($first->id, $again->id);
        $this->assertSame(1, $DB->count_records('enrol_event_reg'));
        $this->assertSame(event_status::REG_REGISTERED, $this->reg_status($instance, $user));
        $this->assertEquals(0, $DB->get_field('enrol_event_reg', 'timecancelled', ['id' => $again->id]));
    }

    public function test_unenrolling_a_user_by_other_means_cancels_and_promotes(): void {
        $instance = $this->create_instance();
        $first = $this->create_user();
        $second = $this->create_user();
        registration_manager::register((int) $instance->id, $first, [], true);
        registration_manager::register((int) $instance->id, $second, [], true);

        enrol_get_plugin('event')->unenrol_user($instance, $first);

        $this->assertSame(event_status::REG_CANCELLED, $this->reg_status($instance, $first));
        $this->assertSame(event_status::REG_REGISTERED, $this->reg_status($instance, $second));
        $this->assertTrue($this->is_enrolled_here($instance, $second));
        $this->assertSame(1, event_status::count_registered((int) $instance->id));
    }

    public function test_a_manager_unenrolling_from_the_participants_page_promotes(): void {
        global $CFG, $DB, $PAGE;

        require_once($CFG->dirroot . '/enrol/locallib.php');
        $instance = $this->create_instance();
        $first = $this->create_user();
        $second = $this->create_user();
        registration_manager::register((int) $instance->id, $first, [], true);
        registration_manager::register((int) $instance->id, $second, [], true);
        $this->setAdminUser();
        $ue = $DB->get_record('user_enrolments', ['enrolid' => $instance->id, 'userid' => $first], '*', MUST_EXIST);

        $manager = new \course_enrolment_manager($PAGE, get_course($instance->courseid));
        $manager->unenrol_user($ue);

        $this->assertSame(event_status::REG_CANCELLED, $this->reg_status($instance, $first));
        $this->assertSame(event_status::REG_REGISTERED, $this->reg_status($instance, $second));
    }

    public function test_unenrolling_from_another_instance_is_ignored(): void {
        global $DB;

        $instance = $this->create_instance();
        $user = $this->create_user();
        registration_manager::register((int) $instance->id, $user, [], true);
        $waiting = $this->create_user();
        $this->add_waiting($instance, $waiting, 1000);
        $manual = $DB->get_record('enrol', ['courseid' => $instance->courseid, 'enrol' => 'manual'], '*', MUST_EXIST);
        $this->getDataGenerator()->enrol_user($user, $instance->courseid, 'student', 'manual');

        enrol_get_plugin('manual')->unenrol_user($manual, $user);

        $this->assertSame(event_status::REG_REGISTERED, $this->reg_status($instance, $user));
        $this->assertSame(event_status::REG_WAITING, $this->reg_status($instance, $waiting));
    }

    public function test_one_freed_place_promotes_one_user_only(): void {
        $instance = $this->create_instance();
        $registered = $this->create_user();
        registration_manager::register((int) $instance->id, $registered, [], true);
        [$a, $b] = [$this->create_user(), $this->create_user()];
        $this->add_waiting($instance, $a, 1000);
        $this->add_waiting($instance, $b, 2000);
        $sink = $this->redirectEvents();

        registration_manager::cancel((int) $instance->id, $registered, $registered);
        $this->assertSame(0, waitlist_manager::promote_available((int) $instance->id));

        $this->assertSame(1, event_status::count_registered((int) $instance->id));
        $this->assertSame(1, $this->count_events($sink, registration_promoted::class));
        $this->assertSame(event_status::REG_WAITING, $this->reg_status($instance, $b));
    }

    public function test_raising_the_places_promotes_several_users(): void {
        $instance = $this->create_instance();
        registration_manager::register((int) $instance->id, $this->create_user(), [], true);
        [$a, $b, $c] = [$this->create_user(), $this->create_user(), $this->create_user()];
        $this->add_waiting($instance, $a, 1000);
        $this->add_waiting($instance, $b, 2000);
        $this->add_waiting($instance, $c, 3000);

        enrol_get_plugin('event')->update_instance($instance, (object) ['maxplaces' => 3]);

        $this->assertSame(event_status::REG_REGISTERED, $this->reg_status($instance, $a));
        $this->assertSame(event_status::REG_REGISTERED, $this->reg_status($instance, $b));
        $this->assertSame(event_status::REG_WAITING, $this->reg_status($instance, $c));
        $this->assertTrue($this->is_enrolled_here($instance, $b));
    }

    public function test_unlimited_places_promote_everybody(): void {
        $instance = $this->create_instance();
        registration_manager::register((int) $instance->id, $this->create_user(), [], true);
        [$a, $b] = [$this->create_user(), $this->create_user()];
        $this->add_waiting($instance, $a, 1000);
        $this->add_waiting($instance, $b, 2000);

        enrol_get_plugin('event')->update_instance($instance, (object) ['maxplaces' => 0]);

        $this->assertSame(event_status::REG_REGISTERED, $this->reg_status($instance, $a));
        $this->assertSame(event_status::REG_REGISTERED, $this->reg_status($instance, $b));
    }

    public function test_nobody_is_promoted_into_a_disabled_instance_or_a_past_event(): void {
        $instance = $this->create_instance(['maxplaces' => 2]);
        $waiting = $this->create_user();
        $this->add_waiting($instance, $waiting, 1000);

        enrol_get_plugin('event')->update_status($instance, ENROL_INSTANCE_DISABLED);
        $this->assertSame(0, waitlist_manager::promote_available((int) $instance->id));
        $this->assertSame(event_status::REG_WAITING, $this->reg_status($instance, $waiting));

        enrol_get_plugin('event')->update_status($instance, ENROL_INSTANCE_ENABLED);
        $this->assertSame(0, waitlist_manager::promote_available((int) $instance->id, self::START + DAYSECS));
        $this->assertSame(event_status::REG_WAITING, $this->reg_status($instance, $waiting));

        $this->assertSame(1, waitlist_manager::promote_available((int) $instance->id));
        $this->assertSame(event_status::REG_REGISTERED, $this->reg_status($instance, $waiting));
    }

    public function test_deleting_the_instance_does_not_promote_anybody(): void {
        global $DB;

        $instance = $this->create_instance();
        registration_manager::register((int) $instance->id, $this->create_user(), [], true);
        $this->add_waiting($instance, $this->create_user(), 1000);
        $sink = $this->redirectEvents();

        enrol_get_plugin('event')->delete_instance($instance);

        $this->assertSame(0, $this->count_events($sink, registration_promoted::class));
        $this->assertSame(0, $DB->count_records('enrol_event_reg'));
    }
}
