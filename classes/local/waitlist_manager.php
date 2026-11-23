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

use core\lock\lock_config;
use stdClass;

/**
 * Promotes users from the waiting list when places free up.
 *
 * The oldest waiting row goes first, by time of registration then id. Promotion runs under the
 * same lock as registration and cancellation, see DESIGN section 4.3.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class waitlist_manager {
    /** @var int Seconds to wait for the lock of an instance. */
    public const LOCKTIMEOUT = 10;

    /**
     * Promotes waiting users while places are left.
     *
     * Takes the lock of the instance. Do not call it while holding that lock.
     *
     * @param int $enrolid enrol instance id
     * @param int|null $now current time
     * @param int|null $actorid user that caused the promotion, null for the current user
     * @return int number of users promoted
     */
    public static function promote_available(int $enrolid, ?int $now = null, ?int $actorid = null): int {
        global $DB, $USER;

        if (!$DB->record_exists('enrol_event_reg', ['enrolid' => $enrolid, 'status' => event_status::REG_WAITING])) {
            return 0;
        }
        $now ??= time();
        $instance = $DB->get_record('enrol', ['id' => $enrolid, 'enrol' => 'event']);
        $event = $DB->get_record('enrol_event', ['enrolid' => $enrolid]);
        if (!$instance || !$event) {
            return 0;
        }

        $lock = lock_config::get_lock_factory('enrol_event')->get_lock('instance' . $enrolid, self::LOCKTIMEOUT);
        if (!$lock) {
            throw new registration_exception('errorlockbusy');
        }
        try {
            $transaction = $DB->start_delegated_transaction();
            try {
                $promoted = self::promote_locked($instance, $event, $now);
            } catch (\Throwable $e) {
                $transaction->rollback($e);
            }
            $transaction->allow_commit();
        } finally {
            $lock->release();
        }

        registration_manager::trigger_promoted($promoted, $instance, $actorid ?? (int) $USER->id);
        return count($promoted);
    }

    /**
     * Promotes one waiting user by hand, even when the event is full.
     *
     * Under the lock of the instance. The user is enrolled with the instance role and the promoted
     * event is triggered, which sends the message.
     *
     * @param int $enrolid enrol instance id
     * @param int $regid registration id
     * @param int $actorid user doing it
     * @param int|null $now current time
     * @return stdClass the registration row
     * @throws registration_exception when the registration is not waiting, the event is over or the lock is busy
     */
    public static function promote_user(int $enrolid, int $regid, int $actorid, ?int $now = null): stdClass {
        global $DB;

        $now ??= time();
        $instance = $DB->get_record('enrol', ['id' => $enrolid, 'enrol' => 'event']);
        $event = $DB->get_record('enrol_event', ['enrolid' => $enrolid]);
        if (!$instance || !$event) {
            throw new registration_exception('errornotavailable');
        }

        $lock = lock_config::get_lock_factory('enrol_event')->get_lock('instance' . $enrolid, self::LOCKTIMEOUT);
        if (!$lock) {
            throw new registration_exception('errorlockbusy');
        }
        try {
            $reg = $DB->get_record('enrol_event_reg', ['id' => $regid, 'enrolid' => $enrolid]);
            if (!$reg || (int) $reg->status !== event_status::REG_WAITING) {
                throw new registration_exception('errornotwaiting');
            }
            if ($now >= (int) $event->timeend) {
                throw new registration_exception('erroreventpast');
            }
            $transaction = $DB->start_delegated_transaction();
            try {
                $reg->status = event_status::REG_REGISTERED;
                $reg->timemodified = $now;
                $DB->update_record('enrol_event_reg', $reg);
                enrol_get_plugin('event')->enrol_user($instance, (int) $reg->userid, (int) $instance->roleid);
            } catch (\Throwable $e) {
                $transaction->rollback($e);
            }
            $transaction->allow_commit();
        } finally {
            $lock->release();
        }

        registration_manager::trigger_promoted([$reg], $instance, $actorid);
        return $reg;
    }

    /**
     * Promotes waiting users while places are left.
     *
     * The caller MUST hold the lock of the instance and SHOULD run inside a transaction. Nothing
     * happens when the instance is disabled or the event is over. Events are not triggered, see
     * {@see registration_manager::trigger_promoted()}.
     *
     * @param stdClass $instance enrol row
     * @param stdClass $event enrol_event row
     * @param int $now current time
     * @return stdClass[] the promoted registration rows
     */
    public static function promote_locked(stdClass $instance, stdClass $event, int $now): array {
        global $DB;

        if ((int) $instance->status !== ENROL_INSTANCE_ENABLED || $now >= (int) $event->timeend) {
            return [];
        }
        $plugin = enrol_get_plugin('event');
        $promoted = [];
        while (true) {
            $left = event_status::places_left($event, event_status::count_registered((int) $instance->id));
            if ($left !== null && $left < 1) {
                break;
            }
            $next = $DB->get_records_sql(
                'SELECT r.*
                   FROM {enrol_event_reg} r
                   JOIN {user} u ON u.id = r.userid AND u.deleted = 0
                  WHERE r.enrolid = :enrolid AND r.status = :status
               ORDER BY r.timeregistered ASC, r.id ASC',
                ['enrolid' => $instance->id, 'status' => event_status::REG_WAITING],
                0,
                1
            );
            if (!$next) {
                break;
            }
            $reg = reset($next);
            $reg->status = event_status::REG_REGISTERED;
            $reg->timemodified = $now;
            $DB->update_record('enrol_event_reg', $reg);
            $plugin->enrol_user($instance, (int) $reg->userid, (int) $instance->roleid);
            $promoted[] = $reg;
        }
        return $promoted;
    }
}
