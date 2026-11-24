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
 * Restore of the event registration instances.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use enrol_event\local\calendar_sync;

/**
 * Restores the settings, questions and registrations of an instance.
 *
 * The core enrol row is created by {@see enrol_event_plugin::restore_instance()}. When the course
 * has an instance already, it keeps its own settings, questions and registrations, and the
 * backup data of that instance is ignored.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_enrol_event_plugin extends restore_enrol_plugin {
    /** @var int[] Ids of the instances created by this restore. */
    private $created = [];

    /** @var int New enrol id of the instance being restored, 0 when its data is ignored. */
    private $current = 0;

    /** @var int New id of the registration being restored, 0 when it was dropped. */
    private $currentreg = 0;

    /**
     * Declares the paths under the enrol element.
     *
     * @return restore_path_element[]
     */
    protected function define_enrol_plugin_structure() {
        $base = $this->connectionpoint->get_path() . '/enrol_event';
        return [
            new restore_path_element('enrol_event', $base),
            new restore_path_element('enrol_event_question', $base . '/questions/question'),
            new restore_path_element('enrol_event_registration', $base . '/registrations/registration'),
            new restore_path_element('enrol_event_answer', $base . '/registrations/registration/answers/answer'),
        ];
    }

    /**
     * Restores the settings of an instance.
     *
     * @param array|stdClass $data
     * @return void
     */
    public function process_enrol_event($data) {
        global $DB;

        $this->current = 0;
        $this->currentreg = 0;

        $enrolid = (int) $this->get_mappingid('enrol', $this->get_old_parentid('enrol'));
        $instance = $this->find_instance_without_event($enrolid);
        if (!$instance) {
            return;
        }

        $DB->insert_record('enrol_event', $this->build_event_row((object) $data, $instance));
        $this->current = $enrolid;
        $this->created[] = $enrolid;
        $this->set_mapping('enrol_event_enrol', $this->get_old_parentid('enrol'), $enrolid, true);
    }

    /**
     * Returns the event instance created by the restore that has no event settings yet.
     *
     * @param int $enrolid new enrol id, 0 when the instance was not restored
     * @return stdClass|null null when the instance is missing or keeps its own settings
     */
    private function find_instance_without_event(int $enrolid): ?stdClass {
        global $DB;

        $instance = $enrolid ? $DB->get_record('enrol', ['id' => $enrolid, 'enrol' => 'event']) : false;
        if (!$instance || $DB->record_exists('enrol_event', ['enrolid' => $enrolid])) {
            return null;
        }
        return $instance;
    }

    /**
     * Builds the enrol_event row from the backup data, with defaults for what the backup lacks.
     *
     * @param stdClass $data backup data
     * @param stdClass $instance restored enrol row
     * @return stdClass
     */
    private function build_event_row(stdClass $data, stdClass $instance): stdClass {
        global $DB, $USER;

        $now = time();
        $row = (object) [
            'enrolid' => (int) $instance->id,
            'courseid' => (int) $instance->courseid,
            'timestart' => 0,
            'timeend' => 0,
            'timezone' => '99',
            'modality' => enrol_event_plugin::MODALITY_ONLINE,
            'descriptionformat' => FORMAT_HTML,
            'visibility' => enrol_event_plugin::VISIBILITY_PUBLIC,
            'maxplaces' => 0,
            'waitlist' => 0,
            'privacynoticeformat' => FORMAT_HTML,
            'emailbodyformat' => FORMAT_HTML,
            'reminderhours' => 0,
            'sitecalendar' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
            'usermodified' => (int) ($USER->id ?? 0),
        ];
        $columns = [
            'slug', 'timestart', 'timeend', 'timezone', 'modality', 'location', 'meetingurl', 'summary',
            'description', 'descriptionformat', 'visibility', 'maxplaces', 'waitlist', 'privacynotice',
            'privacynoticeformat', 'emailsubject', 'emailbody', 'emailbodyformat', 'reminderhours', 'sitecalendar',
            'timecreated',
        ];
        foreach ($columns as $column) {
            if (property_exists($data, $column)) {
                $row->$column = $data->$column;
            }
        }

        $row->slug = isset($row->slug) && trim($row->slug) !== '' ? trim($row->slug) : null;
        if ($row->slug !== null && $DB->record_exists('enrol_event', ['slug' => $row->slug])) {
            $row->slug = null;
        }
        if (trim((string) ($row->timezone ?? '')) === '') {
            $row->timezone = '99';
        }
        return $row;
    }

    /**
     * Restores a question.
     *
     * @param array|stdClass $data
     * @return void
     */
    public function process_enrol_event_question($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        if (!$this->current) {
            return;
        }

        $now = time();
        $record = (object) [
            'enrolid' => $this->current,
            'qtype' => $data->qtype,
            'label' => $data->label,
            'options' => $data->options ?? null,
            'required' => (int) ($data->required ?? 0),
            'sortorder' => (int) ($data->sortorder ?? 0),
            'timecreated' => $data->timecreated ?? $now,
            'timemodified' => $now,
        ];
        $this->set_mapping('enrol_event_question', $oldid, $DB->insert_record('enrol_event_question', $record));
    }

    /**
     * Restores a registration, dropping the ones of users that were not restored.
     *
     * @param array|stdClass $data
     * @return void
     */
    public function process_enrol_event_registration($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $this->currentreg = 0;
        if (!$this->current) {
            return;
        }

        $userid = $this->get_mappingid('user', $data->userid);
        if (!$userid || !$DB->record_exists('user', ['id' => $userid, 'deleted' => 0])) {
            return;
        }
        if ($DB->record_exists('enrol_event_reg', ['enrolid' => $this->current, 'userid' => $userid])) {
            return;
        }

        $now = time();
        $record = (object) [
            'enrolid' => $this->current,
            'userid' => $userid,
            'status' => (int) ($data->status ?? 0),
            'source' => (int) ($data->source ?? 0),
            'timeconsented' => (int) ($data->timeconsented ?? 0),
            'attended' => (int) ($data->attended ?? 0),
            'timeregistered' => (int) ($data->timeregistered ?? 0),
            'timecancelled' => (int) ($data->timecancelled ?? 0),
            'timereminded' => (int) ($data->timereminded ?? 0),
            'timecreated' => (int) ($data->timecreated ?? $now),
            'timemodified' => (int) ($data->timemodified ?? $now),
        ];
        $this->currentreg = $DB->insert_record('enrol_event_reg', $record);
        $this->set_mapping('enrol_event_registration', $oldid, $this->currentreg);
    }

    /**
     * Restores an answer of a restored registration to a restored question.
     *
     * @param array|stdClass $data
     * @return void
     */
    public function process_enrol_event_answer($data) {
        global $DB;

        $data = (object) $data;
        $regid = $this->currentreg;
        $questionid = $this->get_mappingid('enrol_event_question', $data->questionid);
        if (!$this->current || !$regid || !$questionid) {
            return;
        }
        if ($DB->record_exists('enrol_event_answer', ['regid' => $regid, 'questionid' => $questionid])) {
            return;
        }

        $DB->insert_record('enrol_event_answer', (object) [
            'regid' => $regid,
            'questionid' => $questionid,
            'value' => $data->value ?? null,
        ]);
    }

    /**
     * Restores the files of the instances created by this restore.
     *
     * @return void
     */
    public function after_execute_enrol() {
        foreach (\enrol_event\local\cleanup::FILEAREAS as $filearea) {
            $this->add_related_files('enrol_event', $filearea, 'enrol_event_enrol');
        }
    }

    /**
     * Creates the calendar events once the course and its enrol instances are complete.
     *
     * @return void
     */
    public function after_restore_enrol() {
        foreach ($this->created as $enrolid) {
            calendar_sync::sync($enrolid);
        }
    }
}
