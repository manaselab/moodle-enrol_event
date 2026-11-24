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
 * Registers users for an event.
 *
 * Seats are taken at submit, under a lock per instance, see DESIGN section 4.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class registration_manager {
    /** @var int Registration source: the user registered herself. */
    public const SOURCE_SELF = 0;

    /** @var int Registration source: a manager added the user. */
    public const SOURCE_MANAGER = 1;

    /** @var int Longest short text answer. */
    public const MAXTEXT = answer_validator::MAXTEXT;

    /** @var int Longest long text answer. */
    public const MAXTEXTAREA = answer_validator::MAXTEXTAREA;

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
        return registration_eligibility::get_blocker($instance, $event, $userid, $now);
    }

    /**
     * Whether the user is enrolled in the course of the instance, by any method.
     *
     * @param stdClass $instance enrol row
     * @param int $userid
     * @return bool
     */
    public static function has_course_access(stdClass $instance, int $userid): bool {
        return registration_eligibility::has_course_access($instance, $userid);
    }

    /**
     * Whether the event has no place left.
     *
     * @param stdClass $event enrol_event row
     * @return bool
     */
    public static function is_full(stdClass $event): bool {
        return event_status::places_left($event, event_status::count_registered((int) $event->enrolid)) === 0;
    }

    /**
     * Checks the consent and the answers.
     *
     * @param int $enrolid
     * @param array $answers question id => submitted value (a string, or a list of strings for checkboxes)
     * @param bool $consent whether the consent box was ticked
     * @return array errors, consent first: 'consent' or question id => [string identifier, parameter]
     */
    public static function validate_answers(int $enrolid, array $answers, bool $consent): array {
        return answer_validator::check($enrolid, $answers, $consent)[0];
    }

    /**
     * Registers a user and enrols her in the course, or puts her on the waiting list when the event is full.
     *
     * @param int $enrolid enrol instance id
     * @param int $userid
     * @param array $answers question id => submitted value
     * @param bool $consent whether the consent box was ticked
     * @param int|null $now current time
     * @param string|null $ip remote address for the rate limit, null for getremoteaddr()
     * @return stdClass the registration row, with status waiting when the event was full and has a waiting list
     * @throws registration_exception when the registration is refused
     */
    public static function register(
        int $enrolid,
        int $userid,
        array $answers,
        bool $consent,
        ?int $now = null,
        ?string $ip = null
    ): stdClass {
        $now ??= time();
        [$instance, $event] = self::load_event($enrolid);

        self::assert_not_blocked($instance, $event, $userid, $now);
        registration_eligibility::assert_within_rate_limit($userid, $ip, $now);
        [$errors, $values] = answer_validator::check($enrolid, $answers, $consent);
        if ($errors) {
            throw new registration_exception(...reset($errors));
        }

        $lock = instance_lock::acquire($enrolid);
        try {
            self::assert_not_blocked($instance, $event, $userid, $now);
            $waiting = self::is_full($event);
            if ($waiting && empty($event->waitlist)) {
                throw new registration_exception('erroreventfull');
            }
            $status = $waiting ? event_status::REG_WAITING : event_status::REG_REGISTERED;
            $reg = registration_store::save($instance, $userid, $values, $now, $status);
        } finally {
            $lock->release();
        }

        if ($waiting) {
            registration_events::waitlisted($reg, $instance, $userid);
        } else {
            registration_events::created($reg, $instance, $userid);
        }

        return $reg;
    }

    /**
     * Loads the instance and the event of an enrol instance id.
     *
     * @param int $enrolid enrol instance id
     * @return stdClass[] [enrol row, enrol_event row]
     * @throws registration_exception when either row is missing
     */
    private static function load_event(int $enrolid): array {
        global $DB;

        $instance = $DB->get_record('enrol', ['id' => $enrolid, 'enrol' => 'event']);
        $event = $DB->get_record('enrol_event', ['enrolid' => $enrolid]);
        if (!$instance || !$event) {
            throw new registration_exception('errornotavailable');
        }
        return [$instance, $event];
    }

    /**
     * Throws when the user cannot register.
     *
     * @param stdClass $instance enrol row
     * @param stdClass $event enrol_event row
     * @param int $userid
     * @param int $now
     * @return void
     * @throws registration_exception
     */
    private static function assert_not_blocked(stdClass $instance, stdClass $event, int $userid, int $now): void {
        $blocker = registration_eligibility::get_blocker($instance, $event, $userid, $now);
        if ($blocker) {
            throw new registration_exception($blocker);
        }
    }

    /**
     * Whether a user may cancel her own registration, the permission part.
     *
     * A registered user needs enrol/event:unenrolself. A user on the waiting list has no enrolment and
     * so no role, she can always withdraw.
     *
     * @param context_course $context
     * @param int $userid
     * @param int|null $regstatus registration row status of the user
     * @return bool
     */
    public static function can_cancel_own(context_course $context, int $userid, ?int $regstatus): bool {
        if ($regstatus === event_status::REG_WAITING) {
            return $userid > 0;
        }
        return $regstatus === event_status::REG_REGISTERED && has_capability('enrol/event:unenrolself', $context, $userid);
    }

    /**
     * Cancels the registration of a user on her own request.
     *
     * Checks that the event is not over, applies the rate limit shared with registering, then
     * runs {@see self::cancel()}. The caller checks the permission, see {@see self::can_cancel_own()}.
     *
     * @param int $enrolid enrol instance id
     * @param int $userid
     * @param int|null $now current time
     * @param string|null $ip remote address for the rate limit, null for getremoteaddr()
     * @return stdClass the registration row
     * @throws registration_exception when the cancellation is refused
     */
    public static function cancel_own(int $enrolid, int $userid, ?int $now = null, ?string $ip = null): stdClass {
        global $DB;

        $now ??= time();
        $event = $DB->get_record('enrol_event', ['enrolid' => $enrolid]);
        if (!$event) {
            throw new registration_exception('errornotavailable');
        }
        $status = event_status::get_user_status($enrolid, $userid);
        if ($status !== event_status::REG_REGISTERED && $status !== event_status::REG_WAITING) {
            throw new registration_exception('errornotregistered');
        }
        if ($now >= (int) $event->timeend) {
            throw new registration_exception('erroreventpast');
        }
        registration_eligibility::assert_within_rate_limit($userid, $ip, $now);
        return self::cancel($enrolid, $userid, $userid, $now);
    }

    /**
     * Cancels a registration and promotes the next waiting users.
     *
     * Under the lock of the instance and in one transaction: the row becomes cancelled, a registered
     * user is unenrolled by this instance only (other enrolments stay), then waiting users take the
     * free places. It is also the entry point for managers and for unenrolments done by other
     * means, where the enrolment is already gone. No rate limit and no permission check here.
     *
     * @param int $enrolid enrol instance id
     * @param int $userid user whose registration is cancelled
     * @param int $actorid user doing it
     * @param int|null $now current time
     * @return stdClass the registration row
     * @throws registration_exception when there is nothing to cancel or the lock is busy
     */
    public static function cancel(int $enrolid, int $userid, int $actorid, ?int $now = null): stdClass {
        global $DB;

        $now ??= time();
        [$instance, $event] = self::load_event($enrolid);

        $lock = instance_lock::acquire($enrolid);
        try {
            $reg = $DB->get_record('enrol_event_reg', ['enrolid' => $enrolid, 'userid' => $userid]);
            if (!$reg || (int) $reg->status === event_status::REG_CANCELLED) {
                throw new registration_exception('errornotregistered');
            }
            $wasregistered = (int) $reg->status === event_status::REG_REGISTERED;

            $transaction = $DB->start_delegated_transaction();
            try {
                $reg->status = event_status::REG_CANCELLED;
                $reg->timecancelled = $now;
                $reg->timemodified = $now;
                $DB->update_record('enrol_event_reg', $reg);
                $promoted = [];
                if ($wasregistered) {
                    if ($DB->record_exists('user_enrolments', ['enrolid' => $enrolid, 'userid' => $userid])) {
                        enrol_get_plugin('event')->unenrol_user($instance, $userid);
                    }
                    $promoted = waitlist_manager::promote_locked($instance, $event, $now);
                }
            } catch (\Throwable $e) {
                $transaction->rollback($e);
            }
            $transaction->allow_commit();
        } finally {
            $lock->release();
        }

        registration_events::cancelled($reg, $instance, $actorid);
        registration_events::promoted($promoted, $instance, $actorid);
        return $reg;
    }

    /**
     * Sets or clears the attended flag of a registered user, for managers.
     *
     * @param int $enrolid enrol instance id
     * @param int $regid registration id
     * @param bool $attended
     * @param int|null $now current time
     * @return stdClass the registration row
     * @throws registration_exception when the registration is not found or is not registered
     */
    public static function set_attended(int $enrolid, int $regid, bool $attended, ?int $now = null): stdClass {
        global $DB;

        $reg = $DB->get_record('enrol_event_reg', ['id' => $regid, 'enrolid' => $enrolid]);
        if (!$reg || (int) $reg->status !== event_status::REG_REGISTERED) {
            throw new registration_exception('errornotregistered');
        }
        $reg->attended = (int) $attended;
        $reg->timemodified = $now ?? time();
        $DB->update_record('enrol_event_reg', $reg);
        return $reg;
    }

    /**
     * Sends the registration message again: the confirmation to a registered user, the waiting list
     * message to a waiting one.
     *
     * @param int $enrolid enrol instance id
     * @param int $regid registration id
     * @return bool whether the message was handed to the Message API
     * @throws registration_exception when the registration is not found or is cancelled
     */
    public static function resend_message(int $enrolid, int $regid): bool {
        global $DB;

        $reg = $DB->get_record('enrol_event_reg', ['id' => $regid, 'enrolid' => $enrolid]);
        $status = $reg ? (int) $reg->status : event_status::REG_CANCELLED;
        if ($status === event_status::REG_CANCELLED) {
            throw new registration_exception('errornotregistered');
        }
        $name = $status === event_status::REG_WAITING ? notifier::WAITLISTED : notifier::CONFIRMED;
        return notifier::send($name, $regid);
    }
}
