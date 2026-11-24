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

use context_course;
use stdClass;

/**
 * Decides whether a user may register for an event, before the answers are looked at.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class registration_eligibility {
    /**
     * Returns why a user cannot register, before the answers are looked at.
     *
     * Checks in order: instance enabled and course visible, event not past, registration window,
     * real user, not registered yet, no access to the course through another enrolment.
     *
     * @param stdClass $instance enrol row
     * @param stdClass $event enrol_event row
     * @param int $userid 0 for a visitor
     * @param int|null $now current time
     * @return string|null string identifier of the error, null when the user may go on
     */
    public static function get_blocker(stdClass $instance, stdClass $event, int $userid, ?int $now = null): ?string {
        $now ??= time();
        return self::event_blocker($instance, $event, $now) ?? self::user_blocker($instance, $userid);
    }

    /**
     * Whether the user is enrolled in the course of the instance, by any method.
     *
     * @param stdClass $instance enrol row
     * @param int $userid
     * @return bool
     */
    public static function has_course_access(stdClass $instance, int $userid): bool {
        return $userid > 0 && is_enrolled(context_course::instance($instance->courseid), $userid, '', false);
    }

    /**
     * Error caused by the instance, the course or the dates, whoever the user is.
     *
     * @param stdClass $instance enrol row
     * @param stdClass $event enrol_event row
     * @param int $now
     * @return string|null
     */
    private static function event_blocker(stdClass $instance, stdClass $event, int $now): ?string {
        global $DB;

        $visible = $DB->get_field('course', 'visible', ['id' => $instance->courseid]);
        if ((int) $instance->status !== ENROL_INSTANCE_ENABLED || !$visible) {
            return 'errornotavailable';
        }
        if ($now >= (int) $event->timeend) {
            return 'erroreventpast';
        }
        return self::window_blocker($instance, $now);
    }

    /**
     * Error caused by the registration window of the instance.
     *
     * @param stdClass $instance enrol row
     * @param int $now
     * @return string|null
     */
    private static function window_blocker(stdClass $instance, int $now): ?string {
        if (!empty($instance->enrolstartdate) && $now < (int) $instance->enrolstartdate) {
            return 'errornotopenyet';
        }
        if (!empty($instance->enrolenddate) && $now >= (int) $instance->enrolenddate) {
            return 'errorregistrationclosed';
        }
        return null;
    }

    /**
     * Error caused by the user: not a real user, already registered or already enrolled.
     *
     * @param stdClass $instance enrol row
     * @param int $userid
     * @return string|null
     */
    private static function user_blocker(stdClass $instance, int $userid): ?string {
        global $DB;

        if (!$userid || isguestuser($userid) || !$DB->record_exists('user', ['id' => $userid, 'deleted' => 0, 'suspended' => 0])) {
            return 'errorloginrequired';
        }
        $status = event_status::get_user_status((int) $instance->id, $userid);
        if ($status === event_status::REG_REGISTERED || $status === event_status::REG_WAITING) {
            return 'erroralreadyregistered';
        }
        return self::has_course_access($instance, $userid) ? 'erroralreadyenrolled' : null;
    }

    /**
     * Applies the rate limit shared by registering and cancelling.
     *
     * @param int $userid
     * @param string|null $ip remote address, null for getremoteaddr()
     * @param int $now
     * @return void
     * @throws registration_exception when the limit is exceeded
     */
    public static function assert_within_rate_limit(int $userid, ?string $ip, int $now): void {
        $limiter = rate_limiter::from_config(static fn() => $now);
        if (!$limiter->attempt($userid, $ip ?? getremoteaddr(''))) {
            throw new registration_exception('errorratelimit');
        }
    }
}
