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
use moodle_url;
use stdClass;

/**
 * Decides who can see the landing page of an event.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class landing_access {
    /** @var string The requester can see the landing page. */
    public const ALLOW = 'allow';
    /** @var string The requester has to log in first. */
    public const LOGIN = 'login';
    /** @var string The landing page does not exist for the requester. */
    public const NOTFOUND = 'notfound';

    /**
     * Pure visibility decision.
     *
     * @param stdClass $instance enrol row
     * @param stdClass $event enrol_event row
     * @param stdClass $course course row
     * @param bool $authenticated true for a logged-in user who is not the guest
     * @param bool $forcelogin value of $CFG->forcelogin
     * @param bool $canconfig whether the requester has enrol/event:config in the course
     * @return string one of the class constants
     */
    public static function decide(
        stdClass $instance,
        stdClass $event,
        stdClass $course,
        bool $authenticated,
        bool $forcelogin,
        bool $canconfig
    ): string {
        if (!$canconfig && ((int) $instance->status !== ENROL_INSTANCE_ENABLED || empty($course->visible))) {
            return self::NOTFOUND;
        }
        $loggedinonly = (int) $event->visibility === \enrol_event_plugin::VISIBILITY_LOGGEDIN;
        if (($forcelogin || $loggedinonly) && !$authenticated) {
            return self::LOGIN;
        }
        return self::ALLOW;
    }

    /**
     * Decision for the current requester.
     *
     * @param stdClass $landing see {@see landing_locator::find()}
     * @return string one of the class constants
     */
    public static function check(stdClass $landing): string {
        global $CFG;

        $context = context_course::instance($landing->course->id);
        return self::decide(
            $landing->instance,
            $landing->event,
            $landing->course,
            self::is_authenticated(),
            !empty($CFG->forcelogin),
            has_capability('enrol/event:config', $context)
        );
    }

    /**
     * Whether the current requester is a real logged-in user.
     *
     * @return bool
     */
    public static function is_authenticated(): bool {
        return isloggedin() && !isguestuser();
    }

    /**
     * Sends visitors and guests to the login page, and returns here afterwards.
     *
     * @param moodle_url $returnurl page to come back to
     * @return void
     */
    public static function require_authenticated(moodle_url $returnurl): void {
        global $SESSION;

        require_login(null, false);
        if (isguestuser()) {
            $SESSION->wantsurl = $returnurl->out(false);
            redirect(get_login_url());
        }
    }
}
