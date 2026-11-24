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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/calendar/lib.php');

/**
 * Keeps the calendar events of an event registration instance in line with its settings.
 *
 * An enabled instance has one course event, shown to the people enrolled in the course, and,
 * when the site calendar option is on and the course is visible, one site event shown to everybody.
 * A disabled instance has none. The ids are kept in enrol_event.calendareventid and
 * enrol_event.sitecalendareventid. Every method is idempotent and tolerates events removed by hand.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class calendar_sync {
    /**
     * Creates, updates or removes the events of an instance so they match its current state.
     *
     * @param int $enrolid
     * @return void
     */
    public static function sync(int $enrolid): void {
        global $DB;

        $instance = $DB->get_record('enrol', ['id' => $enrolid, 'enrol' => 'event']);
        $row = $DB->get_record('enrol_event', ['enrolid' => $enrolid]);
        if (!$row) {
            return;
        }
        $course = $instance ? $DB->get_record('course', ['id' => $instance->courseid]) : false;
        if (!$course) {
            self::remove($enrolid);
            return;
        }

        $enabled = (int) $instance->status === ENROL_INSTANCE_ENABLED;
        $common = [
            'name' => (string) $course->fullname,
            'format' => FORMAT_HTML,
            'timestart' => (int) $row->timestart,
            'timeduration' => max(0, (int) $row->timeend - (int) $row->timestart),
            'instance' => $enrolid,
            'component' => 'enrol_event',
            'modulename' => 0,
            'groupid' => 0,
            'visible' => 1,
        ];

        $courseid = self::apply(
            $row->calendareventid,
            $enabled,
            $common + [
                'eventtype' => 'course',
                'courseid' => (int) $course->id,
                'description' => self::course_description($row, $course),
            ]
        );
        $siteid = self::apply(
            $row->sitecalendareventid,
            $enabled && !empty($row->sitecalendar) && !empty($course->visible),
            $common + [
                'eventtype' => 'site',
                'courseid' => SITEID,
                'description' => self::site_description($row, $course),
            ]
        );

        self::store_ids($row, $courseid, $siteid);
    }

    /**
     * Removes the events of an instance and forgets their ids.
     *
     * @param int $enrolid
     * @return void
     */
    public static function remove(int $enrolid): void {
        global $DB;

        $row = $DB->get_record('enrol_event', ['enrolid' => $enrolid]);
        if (!$row) {
            return;
        }
        self::apply($row->calendareventid, false, []);
        self::apply($row->sitecalendareventid, false, []);
        self::store_ids($row, null, null);
    }

    /**
     * Brings one event to the wanted state.
     *
     * @param int|string|null $eventid stored id, which may point to an event deleted by hand
     * @param bool $wanted whether the event must exist
     * @param array $properties event properties
     * @return int|null id of the event, null when there is none
     */
    private static function apply($eventid, bool $wanted, array $properties): ?int {
        global $DB;

        $record = $eventid ? $DB->get_record('event', ['id' => (int) $eventid, 'component' => 'enrol_event']) : false;

        if (!$wanted) {
            if ($record) {
                (new \calendar_event($record))->delete();
            }
            return null;
        }

        if (!$record) {
            return (int) \calendar_event::create($properties, false)->id;
        }

        $changes = [];
        foreach ($properties as $name => $value) {
            if ((string) $record->$name !== (string) $value) {
                $changes[$name] = $value;
            }
        }
        if ($changes) {
            \calendar_event::load($record)->update($changes, false);
        }
        return (int) $record->id;
    }

    /**
     * Saves the event ids in the settings row when they changed.
     *
     * @param stdClass $row
     * @param int|null $courseid
     * @param int|null $siteid
     * @return void
     */
    private static function store_ids(stdClass $row, ?int $courseid, ?int $siteid): void {
        global $DB;

        if (
            (($row->calendareventid === null) ? null : (int) $row->calendareventid) === $courseid &&
            (($row->sitecalendareventid === null) ? null : (int) $row->sitecalendareventid) === $siteid
        ) {
            return;
        }
        $DB->update_record('enrol_event', (object) [
            'id' => $row->id,
            'calendareventid' => $courseid,
            'sitecalendareventid' => $siteid,
        ]);
    }

    /**
     * Builds the description of the course event: the summary and the link to the course page.
     *
     * The course page holds the contents, and the people who see this event are enrolled.
     *
     * @param stdClass $row enrol_event record
     * @param stdClass $course
     * @return string
     */
    private static function course_description(stdClass $row, stdClass $course): string {
        $url = new \moodle_url('/course/view.php', ['id' => $course->id]);
        return self::summary_html($row, $course) . \html_writer::tag('p', \html_writer::link($url, $url->out(false)));
    }

    /**
     * Builds the description of the site event: the summary and the link to the landing page.
     *
     * Visitors who see the site event are not enrolled, so the public landing page is the useful destination.
     *
     * @param stdClass $row enrol_event record
     * @param stdClass $course
     * @return string
     */
    private static function site_description(stdClass $row, stdClass $course): string {
        $html = self::summary_html($row, $course);
        $url = enrol_get_plugin('event')->get_landing_url((int) $row->enrolid);
        if ($url) {
            $html .= \html_writer::tag('p', \html_writer::link($url, $url->out(false)));
        }
        return $html;
    }

    /**
     * Returns the summary of the event as a paragraph, or an empty string.
     *
     * @param stdClass $row enrol_event record
     * @param stdClass $course
     * @return string
     */
    private static function summary_html(stdClass $row, stdClass $course): string {
        $summary = trim((string) $row->summary);
        if ($summary === '') {
            return '';
        }
        return \html_writer::tag('p', format_string($summary, true, ['context' => context_course::instance($course->id)]));
    }
}
