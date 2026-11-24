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
use enrol_event\event\registration_cancelled;
use enrol_event\event\registration_created;
use enrol_event\event\registration_promoted;
use enrol_event\event\registration_waitlisted;
use stdClass;

/**
 * Triggers the registration events.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class registration_events {
    /**
     * Triggers the created event.
     *
     * @param stdClass $reg registration row
     * @param stdClass $instance enrol row
     * @param int $actorid user that caused it
     * @return void
     */
    public static function created(stdClass $reg, stdClass $instance, int $actorid): void {
        self::trigger(registration_created::class, $reg, $instance, $actorid);
    }

    /**
     * Triggers the waitlisted event.
     *
     * @param stdClass $reg registration row
     * @param stdClass $instance enrol row
     * @param int $actorid user that caused it
     * @return void
     */
    public static function waitlisted(stdClass $reg, stdClass $instance, int $actorid): void {
        self::trigger(registration_waitlisted::class, $reg, $instance, $actorid);
    }

    /**
     * Triggers the cancelled event.
     *
     * @param stdClass $reg registration row
     * @param stdClass $instance enrol row
     * @param int $actorid user that caused it
     * @return void
     */
    public static function cancelled(stdClass $reg, stdClass $instance, int $actorid): void {
        self::trigger(registration_cancelled::class, $reg, $instance, $actorid);
    }

    /**
     * Triggers the promoted event of each registration.
     *
     * @param stdClass[] $regs registration rows
     * @param stdClass $instance enrol row
     * @param int $actorid user that caused the promotion
     * @return void
     */
    public static function promoted(array $regs, stdClass $instance, int $actorid): void {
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
}
