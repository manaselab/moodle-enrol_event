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

/**
 * Removes the data of event registration instances.
 *
 * Every method is idempotent, so it is safe to run them after the plugin removed the data itself.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup {
    /** @var string[] File areas of an instance, the item id is the enrol instance id. */
    public const FILEAREAS = ['banner', 'description', 'privacynotice'];

    /**
     * Deletes the answers, registrations, questions and settings of an instance.
     *
     * @param int $enrolid
     * @return void
     */
    public static function delete_instance_records(int $enrolid): void {
        global $DB;

        calendar_sync::remove($enrolid);

        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records_select(
            'enrol_event_answer',
            'regid IN (SELECT id FROM {enrol_event_reg} WHERE enrolid = :enrolid)',
            ['enrolid' => $enrolid]
        );
        $DB->delete_records('enrol_event_reg', ['enrolid' => $enrolid]);
        $DB->delete_records('enrol_event_question', ['enrolid' => $enrolid]);
        $DB->delete_records('enrol_event', ['enrolid' => $enrolid]);
        $transaction->allow_commit();
    }

    /**
     * Deletes the files of an instance.
     *
     * @param int $contextid course context
     * @param int $enrolid
     * @return void
     */
    public static function delete_instance_files(int $contextid, int $enrolid): void {
        $fs = get_file_storage();
        foreach (self::FILEAREAS as $filearea) {
            $fs->delete_area_files($contextid, 'enrol_event', $filearea, $enrolid);
        }
    }

    /**
     * Deletes the data left by the instances of a deleted course.
     *
     * Core calls delete_instance() only for enabled plugins, so a disabled plugin leaves its rows behind.
     * The files need no handling here: core deletes every file of the course context with the context,
     * before the course_deleted event is triggered.
     *
     * @param int $courseid
     * @return void
     */
    public static function delete_course_data(int $courseid): void {
        global $DB;

        $enrolids = $DB->get_fieldset_select('enrol_event', 'enrolid', 'courseid = :courseid', ['courseid' => $courseid]);

        $transaction = $DB->start_delegated_transaction();
        foreach ($enrolids as $enrolid) {
            self::delete_instance_records((int) $enrolid);
        }
        $transaction->allow_commit();
    }
}
