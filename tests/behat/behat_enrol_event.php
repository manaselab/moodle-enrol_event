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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Behat page resolver of enrol_event.
 *
 * Use it as: I am on the "C1" "enrol_event > Landing" page. The identifier is the course short name.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_enrol_event extends behat_base {
    /**
     * Converts a page type and a course short name into a URL.
     *
     * Types: Landing, Register, Cancel, Questions, Registrations.
     *
     * @param string $type page type
     * @param string $identifier course short name
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        global $DB;

        $courseid = $DB->get_field('course', 'id', ['shortname' => $identifier], MUST_EXIST);
        $enrolid = $DB->get_field('enrol', 'id', ['courseid' => $courseid, 'enrol' => 'event'], MUST_EXIST);

        switch (strtolower($type)) {
            case 'landing':
                return new moodle_url('/enrol/event/view.php', ['id' => $enrolid]);
            case 'register':
                return new moodle_url('/enrol/event/view.php', ['id' => $enrolid, 'register' => 1]);
            case 'cancel':
                return new moodle_url('/enrol/event/cancel.php', ['enrolid' => $enrolid]);
            case 'questions':
                return new moodle_url('/enrol/event/questions.php', ['enrolid' => $enrolid]);
            case 'registrations':
                return new moodle_url('/enrol/event/registrations.php', ['enrolid' => $enrolid]);
            default:
                throw new Exception('Unrecognised enrol_event page type "' . $type . '".');
        }
    }
}
