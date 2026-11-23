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
 * Finds the landing page data of an event by instance id or slug.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class landing_locator {
    /**
     * Finds an event. The slug wins when both are given.
     *
     * @param int $enrolid enrol instance id, 0 to ignore
     * @param string $slug landing slug, empty to ignore
     * @return stdClass|null object with instance (enrol row), event (enrol_event row) and course, or null
     */
    public static function find(int $enrolid = 0, string $slug = ''): ?stdClass {
        global $CFG, $DB;

        // The other landing classes use the constants of the plugin class, and this is their entry point.
        require_once($CFG->dirroot . '/enrol/event/lib.php');

        $slug = trim($slug);
        if ($slug !== '') {
            $event = $DB->get_record('enrol_event', ['slug' => $slug]);
        } else if ($enrolid > 0) {
            $event = $DB->get_record('enrol_event', ['enrolid' => $enrolid]);
        } else {
            return null;
        }
        if (!$event) {
            return null;
        }

        $instance = $DB->get_record('enrol', ['id' => $event->enrolid, 'enrol' => 'event']);
        $course = $DB->get_record('course', ['id' => $instance->courseid ?? 0]);
        if (!$instance || !$course) {
            return null;
        }

        return (object) ['instance' => $instance, 'event' => $event, 'course' => $course];
    }
}
