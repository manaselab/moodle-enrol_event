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

namespace enrol_event;

/**
 * Event observers of the event registration plugin.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * Removes the plugin data of a deleted course, also when the plugin was disabled and core skipped it.
     *
     * @param \core\event\course_deleted $event
     * @return void
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        local\cleanup::delete_course_data((int) $event->objectid);
    }

    /**
     * Refreshes the calendar events of a course, whose name or visibility may have changed.
     *
     * @param \core\event\course_updated $event
     * @return void
     */
    public static function course_updated(\core\event\course_updated $event): void {
        global $DB;

        $enrolids = $DB->get_fieldset_select('enrol_event', 'enrolid', 'courseid = :courseid', ['courseid' => $event->objectid]);
        foreach ($enrolids as $enrolid) {
            local\calendar_sync::sync((int) $enrolid);
        }
    }

    /**
     * Cancels the registration of a user unenrolled from an event instance by any other means, and promotes the next one.
     *
     * Cancelling through the plugin sets the status before it unenrols, so this finds nothing to do.
     * The status is read before the lock is taken: the event can be dispatched while the plugin
     * still holds the lock of the instance.
     *
     * @param \core\event\user_enrolment_deleted $event
     * @return void
     */
    public static function user_enrolment_deleted(\core\event\user_enrolment_deleted $event): void {
        if (($event->other['enrol'] ?? '') !== 'event') {
            return;
        }
        $enrolid = (int) ($event->other['userenrolment']['enrolid'] ?? 0);
        $userid = (int) $event->relateduserid;
        if (local\event_status::get_user_status($enrolid, $userid) !== local\event_status::REG_REGISTERED) {
            return;
        }
        try {
            local\registration_manager::cancel($enrolid, $userid, (int) $event->userid);
        } catch (local\registration_exception $e) {
            if ($e->errorcode !== 'errornotregistered') {
                throw $e;
            }
        }
    }

    /**
     * Sends the cancellation message.
     *
     * @param \enrol_event\event\registration_cancelled $event
     * @return void
     */
    public static function registration_cancelled(\enrol_event\event\registration_cancelled $event): void {
        self::notify(local\notifier::CANCELLED, $event);
    }

    /**
     * Sends the confirmation message.
     *
     * @param \enrol_event\event\registration_created $event
     * @return void
     */
    public static function registration_created(\enrol_event\event\registration_created $event): void {
        self::notify(local\notifier::CONFIRMED, $event);
    }

    /**
     * Sends the promotion message.
     *
     * @param \enrol_event\event\registration_promoted $event
     * @return void
     */
    public static function registration_promoted(\enrol_event\event\registration_promoted $event): void {
        self::notify(local\notifier::PROMOTED, $event);
    }

    /**
     * Sends the waiting list message.
     *
     * @param \enrol_event\event\registration_waitlisted $event
     * @return void
     */
    public static function registration_waitlisted(\enrol_event\event\registration_waitlisted $event): void {
        self::notify(local\notifier::WAITLISTED, $event);
    }

    /**
     * Sends a message for a registration event. A failure never breaks the registration that fired it.
     *
     * @param string $name message provider
     * @param \core\event\base $event
     * @return void
     */
    private static function notify(string $name, \core\event\base $event): void {
        try {
            local\notifier::send($name, (int) $event->objectid);
        } catch (\Throwable $e) {
            debugging('enrol_event could not send ' . $name . ': ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
