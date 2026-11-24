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
 * Backup of the event registration instances.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Backs up the settings, questions and, with user data, the registrations of an instance.
 *
 * The files (banner, description, privacy notice) are always included. The calendar event ids are
 * not saved, the restore creates new events.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_enrol_event_plugin extends backup_enrol_plugin {
    /**
     * Defines the structure attached to each enrol instance.
     *
     * @return void
     */
    protected function define_enrol_plugin_structure() {
        $plugin = $this->get_plugin_element(null, '../../enrol', 'event');

        $event = new backup_nested_element('enrol_event', ['id'], [
            'enrolid', 'slug', 'timestart', 'timeend', 'timezone', 'modality', 'location', 'meetingurl', 'summary',
            'description', 'descriptionformat', 'visibility', 'maxplaces', 'waitlist', 'privacynotice',
            'privacynoticeformat', 'emailsubject', 'emailbody', 'emailbodyformat', 'reminderhours', 'sitecalendar',
            'timecreated', 'timemodified',
        ]);
        $questions = new backup_nested_element('questions');
        $question = new backup_nested_element('question', ['id'], [
            'qtype', 'label', 'options', 'required', 'sortorder', 'timecreated', 'timemodified',
        ]);
        $registrations = new backup_nested_element('registrations');
        $registration = new backup_nested_element('registration', ['id'], [
            'userid', 'status', 'source', 'timeconsented', 'attended', 'timeregistered', 'timecancelled',
            'timereminded', 'timecreated', 'timemodified',
        ]);
        $answers = new backup_nested_element('answers');
        $answer = new backup_nested_element('answer', ['id'], ['questionid', 'value']);

        $plugin->add_child($event);
        $event->add_child($questions);
        $questions->add_child($question);
        $event->add_child($registrations);
        $registrations->add_child($registration);
        $registration->add_child($answers);
        $answers->add_child($answer);

        $event->set_source_table('enrol_event', ['enrolid' => backup::VAR_PARENTID]);
        $question->set_source_sql(
            'SELECT q.* FROM {enrol_event_question} q
               JOIN {enrol_event} e ON e.enrolid = q.enrolid
              WHERE e.id = ?
           ORDER BY q.sortorder, q.id',
            [backup::VAR_PARENTID]
        );

        if ($this->get_setting_value('users')) {
            $registration->set_source_sql(
                'SELECT r.* FROM {enrol_event_reg} r
                   JOIN {enrol_event} e ON e.enrolid = r.enrolid
                  WHERE e.id = ?
               ORDER BY r.id',
                [backup::VAR_PARENTID]
            );
            $answer->set_source_table('enrol_event_answer', ['regid' => backup::VAR_PARENTID]);
            $registration->annotate_ids('user', 'userid');
        }

        foreach (\enrol_event\local\cleanup::FILEAREAS as $filearea) {
            $event->annotate_files('enrol_event', $filearea, 'enrolid');
        }
    }
}
