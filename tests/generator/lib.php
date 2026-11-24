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

/**
 * Event registration enrolment data generator.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Event registration enrolment data generator.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class enrol_event_generator extends component_generator_base {
    /**
     * Creates an event registration instance in a course.
     *
     * @param array|stdClass $record must contain courseid, any other enrol or enrol_event field is optional
     * @return stdClass the enrol instance
     */
    public function create_instance($record): stdClass {
        global $DB;

        $record = (array) $record;
        if (empty($record['courseid'])) {
            throw new coding_exception('courseid is required');
        }
        $course = get_course($record['courseid']);
        unset($record['courseid']);

        if (!isset($record['timestart'])) {
            $record['timestart'] = time() + WEEKSECS;
        }
        if (!isset($record['timeend'])) {
            $record['timeend'] = $record['timestart'] + HOURSECS;
        }

        \core\plugininfo\enrol::enable_plugin('event', 1);
        $plugin = enrol_get_plugin('event');
        $enrolid = $plugin->add_instance($course, $record);

        return $DB->get_record('enrol', ['id' => $enrolid], '*', MUST_EXIST);
    }

    /**
     * Creates a registration question.
     *
     * @param array|stdClass $record must contain enrolid, label optional, qtype defaults to text
     * @return stdClass the question
     */
    public function create_question($record): stdClass {
        global $DB;

        $record = (array) $record;
        if (empty($record['enrolid'])) {
            throw new coding_exception('enrolid is required');
        }
        static $counter = 0;
        $counter++;
        $record += [
            'qtype' => 'text',
            'label' => 'Question ' . $counter,
            'options' => null,
            'required' => 0,
        ];
        $id = \enrol_event\local\question_manager::add_question((int) $record['enrolid'], $record);

        return $DB->get_record('enrol_event_question', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Creates a registration row, without enrolling the user.
     *
     * @param array|stdClass $record must contain enrolid and userid, status defaults to registered
     * @return stdClass the registration
     */
    public function create_registration($record): stdClass {
        global $DB;

        $record = (array) $record;
        if (empty($record['enrolid']) || empty($record['userid'])) {
            throw new coding_exception('enrolid and userid are required');
        }
        $now = time();
        $record += [
            'status' => 0,
            'source' => 0,
            'timeconsented' => $now,
            'attended' => 0,
            'timeregistered' => $now,
            'timecancelled' => 0,
            'timereminded' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $id = $DB->insert_record('enrol_event_reg', $record);

        return $DB->get_record('enrol_event_reg', ['id' => $id], '*', MUST_EXIST);
    }
}
