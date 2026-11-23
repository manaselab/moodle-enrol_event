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
use core_text;
use core\lock\lock_config;
use enrol_event\event\registration_cancelled;
use enrol_event\event\registration_created;
use enrol_event\event\registration_promoted;
use enrol_event\event\registration_waitlisted;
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
    public const MAXTEXT = 255;

    /** @var int Longest long text answer. */
    public const MAXTEXTAREA = 5000;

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
        global $DB;

        $now ??= time();
        $visible = $DB->get_field('course', 'visible', ['id' => $instance->courseid]);
        if ((int) $instance->status !== ENROL_INSTANCE_ENABLED || $visible === false || !$visible) {
            return 'errornotavailable';
        }
        if ($now >= (int) $event->timeend) {
            return 'erroreventpast';
        }
        if (!empty($instance->enrolstartdate) && $now < (int) $instance->enrolstartdate) {
            return 'errornotopenyet';
        }
        if (!empty($instance->enrolenddate) && $now >= (int) $instance->enrolenddate) {
            return 'errorregistrationclosed';
        }
        if (!$userid || isguestuser($userid) || !$DB->record_exists('user', ['id' => $userid, 'deleted' => 0, 'suspended' => 0])) {
            return 'errorloginrequired';
        }
        $status = event_status::get_user_status((int) $instance->id, $userid);
        if ($status === event_status::REG_REGISTERED || $status === event_status::REG_WAITING) {
            return 'erroralreadyregistered';
        }
        if (self::has_course_access($instance, $userid)) {
            return 'erroralreadyenrolled';
        }
        return null;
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
        return self::check_answers($enrolid, $answers, $consent)[0];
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
        global $DB;

        $now ??= time();
        $instance = $DB->get_record('enrol', ['id' => $enrolid, 'enrol' => 'event']);
        $event = $DB->get_record('enrol_event', ['enrolid' => $enrolid]);
        if (!$instance || !$event) {
            throw new registration_exception('errornotavailable');
        }

        $blocker = self::get_blocker($instance, $event, $userid, $now);
        if ($blocker) {
            throw new registration_exception($blocker);
        }
        $limiter = rate_limiter::from_config(static fn() => $now);
        if (!$limiter->attempt($userid, $ip ?? getremoteaddr(''))) {
            throw new registration_exception('errorratelimit');
        }
        [$errors, $values] = self::check_answers($enrolid, $answers, $consent);
        if ($errors) {
            throw new registration_exception(...reset($errors));
        }

        $lock = lock_config::get_lock_factory('enrol_event')->get_lock('instance' . $enrolid, waitlist_manager::LOCKTIMEOUT);
        if (!$lock) {
            throw new registration_exception('errorlockbusy');
        }
        try {
            $blocker = self::get_blocker($instance, $event, $userid, $now);
            if ($blocker) {
                throw new registration_exception($blocker);
            }
            $waiting = self::is_full($event);
            if ($waiting && empty($event->waitlist)) {
                throw new registration_exception('erroreventfull');
            }
            try {
                $reg = self::store($instance, $userid, $values, $now, $waiting);
            } catch (\dml_write_exception $e) {
                // Unique index on enrolid and userid: another submit of the same user got in first.
                if ($DB->record_exists('enrol_event_reg', ['enrolid' => $enrolid, 'userid' => $userid])) {
                    throw new registration_exception('erroralreadyregistered');
                }
                throw $e;
            }
        } finally {
            $lock->release();
        }

        self::trigger($waiting ? registration_waitlisted::class : registration_created::class, $reg, $instance, $userid);

        return $reg;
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
        $limiter = rate_limiter::from_config(static fn() => $now);
        if (!$limiter->attempt($userid, $ip ?? getremoteaddr(''))) {
            throw new registration_exception('errorratelimit');
        }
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
        $instance = $DB->get_record('enrol', ['id' => $enrolid, 'enrol' => 'event']);
        $event = $DB->get_record('enrol_event', ['enrolid' => $enrolid]);
        if (!$instance || !$event) {
            throw new registration_exception('errornotavailable');
        }

        $lock = lock_config::get_lock_factory('enrol_event')->get_lock('instance' . $enrolid, waitlist_manager::LOCKTIMEOUT);
        if (!$lock) {
            throw new registration_exception('errorlockbusy');
        }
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

        self::trigger(registration_cancelled::class, $reg, $instance, $actorid);
        self::trigger_promoted($promoted, $instance, $actorid);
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

    /**
     * Triggers the promoted event of each registration.
     *
     * @param stdClass[] $regs registration rows
     * @param stdClass $instance enrol row
     * @param int $actorid user that caused the promotion
     * @return void
     */
    public static function trigger_promoted(array $regs, stdClass $instance, int $actorid): void {
        foreach ($regs as $reg) {
            self::trigger(registration_promoted::class, $reg, $instance, $actorid);
        }
    }

    /**
     * Triggers a registration event.
     *
     * @param string $class event class
     * @param stdClass $reg registration row
     * @param stdClass $instance enrol row
     * @param int $actorid user that caused it
     * @return void
     */
    private static function trigger(string $class, stdClass $reg, stdClass $instance, int $actorid): void {
        $class::create([
            'objectid' => $reg->id,
            'context' => context_course::instance($instance->courseid),
            'userid' => $actorid,
            'relateduserid' => $reg->userid,
            'other' => ['enrolid' => $instance->id],
        ])->trigger();
    }

    /**
     * Saves the registration, the answers and the course enrolment in one transaction.
     *
     * A user who cancelled before reuses her row.
     *
     * @param stdClass $instance enrol row
     * @param int $userid
     * @param string[] $values question id => normalised answer
     * @param int $now
     * @param bool $waiting true to queue the user instead of enrolling her
     * @return stdClass the registration row
     */
    private static function store(stdClass $instance, int $userid, array $values, int $now, bool $waiting = false): stdClass {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        try {
            $reg = $DB->get_record('enrol_event_reg', ['enrolid' => $instance->id, 'userid' => $userid]);
            $fields = [
                'status' => $waiting ? event_status::REG_WAITING : event_status::REG_REGISTERED,
                'source' => self::SOURCE_SELF,
                'timeconsented' => $now,
                'timeregistered' => $now,
                'timecancelled' => 0,
                'timereminded' => 0,
                'timemodified' => $now,
            ];
            if ($reg) {
                $reg = (object) ($fields + (array) $reg);
                $DB->update_record('enrol_event_reg', $reg);
                $DB->delete_records('enrol_event_answer', ['regid' => $reg->id]);
            } else {
                $reg = (object) ($fields + [
                    'enrolid' => $instance->id,
                    'userid' => $userid,
                    'attended' => 0,
                    'timecreated' => $now,
                ]);
                $reg->id = $DB->insert_record('enrol_event_reg', $reg);
            }
            foreach ($values as $questionid => $value) {
                $DB->insert_record('enrol_event_answer', [
                    'regid' => $reg->id,
                    'questionid' => $questionid,
                    'value' => $value,
                ]);
            }
            if (!$waiting) {
                enrol_get_plugin('event')->enrol_user($instance, $userid, (int) $instance->roleid);
            }
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
        $transaction->allow_commit();
        return $reg;
    }

    /**
     * Validates and normalises the submitted answers.
     *
     * @param int $enrolid
     * @param array $answers question id => submitted value
     * @param bool $consent
     * @return array [errors, values]: errors as in {@see validate_answers()}, values question id => string to store
     */
    private static function check_answers(int $enrolid, array $answers, bool $consent): array {
        $errors = [];
        $values = [];
        if (!$consent) {
            $errors['consent'] = ['errorconsentrequired', null];
        }
        foreach (question_manager::get_questions($enrolid) as $question) {
            [$value, $error] = self::normalise_answer($question, $answers[$question->id] ?? null);
            if ($error === null && $value === null && !empty($question->required)) {
                $error = ['errorrequiredanswer', null];
            }
            if ($error) {
                $errors[$question->id] = $error;
            } else if ($value !== null) {
                $values[(int) $question->id] = $value;
            }
        }
        return [$errors, $values];
    }

    /**
     * Normalises one answer.
     *
     * Checkbox answers become a JSON list of option strings, in the order of the options.
     *
     * @param stdClass $question
     * @param mixed $raw submitted value
     * @return array [string to store or null when empty, error or null], error as [identifier, parameter]
     */
    private static function normalise_answer(stdClass $question, $raw): array {
        $invalid = [null, ['errorinvalidanswer', null]];
        $type = $question->qtype;

        if ($type === question_manager::TYPE_CHECKBOX) {
            $list = is_array($raw) ? $raw : [$raw];
        } else if (is_array($raw)) {
            return $invalid;
        } else {
            $list = [$raw];
        }
        $list = array_map(static fn($item) => is_scalar($item) ? trim((string) $item) : '', $list);
        $list = array_values(array_filter($list, static fn($item) => $item !== ''));
        if (!$list) {
            return [null, null];
        }

        switch ($type) {
            case question_manager::TYPE_TEXT:
            case question_manager::TYPE_TEXTAREA:
                $max = $type === question_manager::TYPE_TEXT ? self::MAXTEXT : self::MAXTEXTAREA;
                if (core_text::strlen($list[0]) > $max) {
                    return [null, ['errortoolong', $max]];
                }
                return [$list[0], null];
            case question_manager::TYPE_RADIO:
            case question_manager::TYPE_SELECT:
                return in_array($list[0], question_manager::parse_options($question->options), true) ? [$list[0], null] : $invalid;
            case question_manager::TYPE_CHECKBOX:
                $options = question_manager::parse_options($question->options);
                if (array_diff($list, $options)) {
                    return $invalid;
                }
                $chosen = array_values(array_intersect($options, $list));
                return [json_encode($chosen, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), null];
            case question_manager::TYPE_COUNTRY:
                return array_key_exists($list[0], get_string_manager()->get_list_of_countries(false)) ? [$list[0], null] : $invalid;
        }
        return $invalid;
    }
}
