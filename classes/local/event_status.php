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

use stdClass;

/**
 * Status of an event as shown on the landing page.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class event_status {
    /** @var string Registration is open and there are places. */
    public const OPEN = 'open';
    /** @var string All places are taken. */
    public const FULL = 'full';
    /** @var string Registration is closed or the instance is disabled. */
    public const CLOSED = 'closed';
    /** @var string The event has ended. */
    public const PAST = 'past';
    /** @var string Registration has not opened yet. */
    public const NOTYET = 'notyet';
    /** @var string The user is registered. */
    public const REGISTERED = 'registered';
    /** @var string The user is on the waiting list. */
    public const WAITING = 'waiting';

    /** @var int Registration row status: registered. */
    public const REG_REGISTERED = 0;
    /** @var int Registration row status: waiting. */
    public const REG_WAITING = 1;
    /** @var int Registration row status: cancelled. */
    public const REG_CANCELLED = 2;

    /**
     * Computes the status.
     *
     * @param stdClass $instance enrol row
     * @param stdClass $event enrol_event row
     * @param int $registered number of registered (not waiting) users
     * @param int|null $regstatus registration row status of the viewer, null when there is none
     * @param int $now current time
     * @return string one of the status constants
     */
    public static function compute(stdClass $instance, stdClass $event, int $registered, ?int $regstatus, int $now): string {
        if ($regstatus === self::REG_REGISTERED) {
            return self::REGISTERED;
        }
        if ($regstatus === self::REG_WAITING) {
            return self::WAITING;
        }
        $notopen = self::not_open_status($instance, $event, $now);
        if ($notopen !== null) {
            return $notopen;
        }
        return self::places_left($event, $registered) === 0 ? self::FULL : self::OPEN;
    }

    /**
     * Status of an event that cannot take registrations because of its dates or its instance.
     *
     * @param stdClass $instance enrol row
     * @param stdClass $event enrol_event row
     * @param int $now current time
     * @return string|null past, closed or notyet, null when registration is open
     */
    private static function not_open_status(stdClass $instance, stdClass $event, int $now): ?string {
        if ($now >= (int) $event->timeend) {
            return self::PAST;
        }
        if (
            (int) $instance->status !== ENROL_INSTANCE_ENABLED
            || (!empty($instance->enrolenddate) && $now >= (int) $instance->enrolenddate)
        ) {
            return self::CLOSED;
        }
        return !empty($instance->enrolstartdate) && $now < (int) $instance->enrolstartdate ? self::NOTYET : null;
    }

    /**
     * Returns the tone used by themes for the status badge.
     *
     * @param string $status
     * @return string info, progress, neutral, danger or success
     */
    public static function tone(string $status): string {
        return [
            self::OPEN => 'success',
            self::REGISTERED => 'success',
            self::WAITING => 'progress',
            self::NOTYET => 'info',
            self::FULL => 'danger',
            self::CLOSED => 'neutral',
            self::PAST => 'neutral',
        ][$status] ?? 'neutral';
    }

    /**
     * Whether a user in this status can send a registration.
     *
     * A full event accepts registrations when it has a waiting list.
     *
     * @param string $status
     * @param stdClass $event enrol_event row
     * @return bool
     */
    public static function can_register(string $status, stdClass $event): bool {
        return $status === self::OPEN || ($status === self::FULL && !empty($event->waitlist));
    }

    /**
     * Places left.
     *
     * @param stdClass $event enrol_event row
     * @param int $registered registered users
     * @return int|null null when places are unlimited
     */
    public static function places_left(stdClass $event, int $registered): ?int {
        if ((int) $event->maxplaces <= 0) {
            return null;
        }
        return max(0, (int) $event->maxplaces - $registered);
    }

    /**
     * Counts the registered users, waiting and cancelled rows excluded.
     *
     * @param int $enrolid
     * @return int
     */
    public static function count_registered(int $enrolid): int {
        global $DB;

        return $DB->count_records('enrol_event_reg', ['enrolid' => $enrolid, 'status' => self::REG_REGISTERED]);
    }

    /**
     * Returns the registration row status of a user.
     *
     * @param int $enrolid
     * @param int $userid 0 for nobody
     * @return int|null null when there is no row
     */
    public static function get_user_status(int $enrolid, int $userid): ?int {
        global $DB;

        if (!$userid) {
            return null;
        }
        $status = $DB->get_field('enrol_event_reg', 'status', ['enrolid' => $enrolid, 'userid' => $userid]);
        return $status === false ? null : (int) $status;
    }
}
