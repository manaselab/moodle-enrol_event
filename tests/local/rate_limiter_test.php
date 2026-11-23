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
 * Tests for the registration rate limit.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \enrol_event\local\rate_limiter
 * @covers     \enrol_event\local\registration_manager
 */
final class rate_limiter_test extends \advanced_testcase {
    /** @var int Event start used by the tests, in the future of every test run. */
    private const START = 4102444800;

    /** @var int Fake clock. */
    private int $now = 1000000;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        \cache::make('enrol_event', 'ratelimit')->purge();
    }

    /**
     * Builds a limiter on the fake clock.
     *
     * @param int $userlimit
     * @param int $iplimit
     * @return rate_limiter
     */
    private function limiter(int $userlimit, int $iplimit): rate_limiter {
        return new rate_limiter($userlimit, $iplimit, fn() => $this->now);
    }

    public function test_user_is_allowed_up_to_the_limit_and_refused_after(): void {
        $limiter = $this->limiter(3, 0);
        for ($i = 0; $i < 3; $i++) {
            $this->assertTrue($limiter->attempt(7, '10.0.0.1'));
        }
        $this->assertFalse($limiter->attempt(7, '10.0.0.1'));
        $this->assertFalse($limiter->attempt(7, '10.0.0.1'));
    }

    public function test_window_expiry_resets_the_counter(): void {
        $limiter = $this->limiter(2, 0);
        $this->assertTrue($limiter->attempt(7, ''));
        $this->assertTrue($limiter->attempt(7, ''));
        $this->assertFalse($limiter->attempt(7, ''));

        $this->now += rate_limiter::WINDOW - 1;
        $this->assertFalse($limiter->attempt(7, ''));

        $this->now += 1;
        $this->assertTrue($limiter->attempt(7, ''));
        $this->assertTrue($limiter->attempt(7, ''));
        $this->assertFalse($limiter->attempt(7, ''));
    }

    public function test_refused_attempts_do_not_extend_the_window(): void {
        $limiter = $this->limiter(1, 0);
        $this->assertTrue($limiter->attempt(7, ''));
        $this->now += 300;
        $this->assertFalse($limiter->attempt(7, ''));
        $this->now += 300;
        $this->assertTrue($limiter->attempt(7, ''));
    }

    public function test_users_are_counted_separately(): void {
        $limiter = $this->limiter(1, 0);
        $this->assertTrue($limiter->attempt(1, ''));
        $this->assertFalse($limiter->attempt(1, ''));
        $this->assertTrue($limiter->attempt(2, ''));
    }

    public function test_addresses_are_counted_separately(): void {
        $limiter = $this->limiter(0, 1);
        $this->assertTrue($limiter->attempt(1, '10.0.0.1'));
        $this->assertFalse($limiter->attempt(1, '10.0.0.1'));
        $this->assertTrue($limiter->attempt(1, '10.0.0.2'));
    }

    public function test_address_shared_by_two_users_is_limited_together(): void {
        $limiter = $this->limiter(5, 2);
        $this->assertTrue($limiter->attempt(1, '10.0.0.1'));
        $this->assertTrue($limiter->attempt(2, '10.0.0.1'));
        $this->assertFalse($limiter->attempt(3, '10.0.0.1'));
        $this->assertTrue($limiter->attempt(3, '10.0.0.2'));
    }

    public function test_refused_by_the_address_does_not_count_for_the_user(): void {
        $limiter = $this->limiter(2, 1);
        $this->assertTrue($limiter->attempt(1, '10.0.0.1'));
        $this->assertFalse($limiter->attempt(1, '10.0.0.1'));
        $this->assertTrue($limiter->attempt(1, '10.0.0.2'));
        $this->assertFalse($limiter->attempt(1, '10.0.0.3'));
    }

    public function test_zero_disables_a_limit(): void {
        $limiter = $this->limiter(0, 0);
        for ($i = 0; $i < 50; $i++) {
            $this->assertTrue($limiter->attempt(1, '10.0.0.1'));
        }

        $useronly = $this->limiter(0, 1);
        $this->assertTrue($useronly->attempt(9, '10.0.0.9'));
        $this->assertFalse($useronly->attempt(10, '10.0.0.9'));
    }

    public function test_empty_address_skips_the_address_check(): void {
        $limiter = $this->limiter(0, 1);
        $this->assertTrue($limiter->attempt(1, ''));
        $this->assertTrue($limiter->attempt(2, ''));
    }

    public function test_address_is_stored_as_a_hash(): void {
        $this->limiter(0, 5)->attempt(1, '10.0.0.1');
        $cache = \cache::make('enrol_event', 'ratelimit');
        $this->assertNotFalse($cache->get(hash('sha256', '10.0.0.1')));
    }

    public function test_settings_defaults(): void {
        $this->assertEquals(5, get_config('enrol_event', 'ratelimituser'));
        $this->assertEquals(20, get_config('enrol_event', 'ratelimitip'));
        $this->assertSame(5, rate_limiter::DEFAULT_USER_LIMIT);
        $this->assertSame(20, rate_limiter::DEFAULT_IP_LIMIT);
    }

    public function test_from_config_reads_the_settings(): void {
        set_config('ratelimituser', 1, 'enrol_event');
        set_config('ratelimitip', 0, 'enrol_event');
        $limiter = rate_limiter::from_config(fn() => $this->now);
        $this->assertTrue($limiter->attempt(1, '10.0.0.1'));
        $this->assertFalse($limiter->attempt(1, '10.0.0.1'));
        $this->assertTrue($limiter->attempt(2, '10.0.0.1'));
        $this->assertTrue($limiter->attempt(3, '10.0.0.1'));
    }

    public function test_from_config_treats_negative_values_as_disabled(): void {
        set_config('ratelimituser', -3, 'enrol_event');
        set_config('ratelimitip', -1, 'enrol_event');
        $limiter = rate_limiter::from_config(fn() => $this->now);
        for ($i = 0; $i < 10; $i++) {
            $this->assertTrue($limiter->attempt(1, '10.0.0.1'));
        }
    }

    /**
     * Creates a course with an event instance.
     *
     * @return \stdClass the enrol instance
     */
    private function create_instance(): \stdClass {
        $course = $this->getDataGenerator()->create_course();
        return $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_instance([
            'courseid' => $course->id,
            'timestart' => self::START,
            'timeend' => self::START + HOURSECS,
        ]);
    }

    /**
     * Asserts that a registration is refused by the rate limit.
     *
     * @param \stdClass $instance
     * @param int $userid
     * @param string $ip
     * @return void
     */
    private function assert_rate_limited(\stdClass $instance, int $userid, string $ip): void {
        try {
            registration_manager::register((int) $instance->id, $userid, [], true, null, $ip);
            $this->fail('The registration was accepted.');
        } catch (registration_exception $e) {
            $this->assertSame('errorratelimit', $e->errorcode);
        }
    }

    public function test_register_over_the_user_limit_creates_nothing(): void {
        global $DB;

        set_config('ratelimituser', 2, 'enrol_event');
        $instance = $this->create_instance();
        $user = $this->getDataGenerator()->create_user();
        $now = time();

        // Failed submits count: the consent is missing.
        for ($i = 0; $i < 2; $i++) {
            try {
                registration_manager::register((int) $instance->id, $user->id, [], false, $now, '10.0.0.1');
                $this->fail('The registration was accepted.');
            } catch (registration_exception $e) {
                $this->assertSame('errorconsentrequired', $e->errorcode);
            }
        }

        $this->assert_rate_limited($instance, (int) $user->id, '10.0.0.1');
        $this->assertFalse($DB->record_exists('enrol_event_reg', ['enrolid' => $instance->id]));
        $this->assertFalse(is_enrolled(\context_course::instance($instance->courseid), $user, '', true));
    }

    public function test_register_over_the_address_limit_blocks_other_users(): void {
        global $DB;

        set_config('ratelimitip', 1, 'enrol_event');
        $instance = $this->create_instance();
        $first = $this->getDataGenerator()->create_user();
        $second = $this->getDataGenerator()->create_user();

        registration_manager::register((int) $instance->id, $first->id, [], true, null, '10.0.0.1');
        $this->assert_rate_limited($instance, (int) $second->id, '10.0.0.1');
        $this->assertFalse($DB->record_exists('enrol_event_reg', ['enrolid' => $instance->id, 'userid' => $second->id]));

        registration_manager::register((int) $instance->id, $second->id, [], true, null, '10.0.0.2');
        $this->assertTrue($DB->record_exists('enrol_event_reg', ['enrolid' => $instance->id, 'userid' => $second->id]));
    }

    public function test_register_without_limits_is_not_throttled(): void {
        set_config('ratelimituser', 0, 'enrol_event');
        set_config('ratelimitip', 0, 'enrol_event');
        $instance = $this->create_instance();
        for ($i = 0; $i < 10; $i++) {
            $user = $this->getDataGenerator()->create_user();
            registration_manager::register((int) $instance->id, $user->id, [], true, null, '10.0.0.1');
        }
        $this->assertEquals(10, count(\enrol_get_course_users($instance->courseid)));
    }

    public function test_register_uses_the_remote_address_by_default(): void {
        set_config('ratelimitip', 1, 'enrol_event');
        $instance = $this->create_instance();
        $first = $this->getDataGenerator()->create_user();
        $second = $this->getDataGenerator()->create_user();

        $_SERVER['REMOTE_ADDR'] = '192.0.2.10';
        registration_manager::register((int) $instance->id, $first->id, [], true);
        $this->assert_rate_limited($instance, (int) $second->id, '192.0.2.10');
        unset($_SERVER['REMOTE_ADDR']);
    }
}
