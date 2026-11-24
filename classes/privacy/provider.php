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

namespace enrol_event\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use enrol_event\local\event_status;
use enrol_event\local\question_manager;

/**
 * Privacy provider for enrol_event.
 *
 * Deleting a registration only removes personal data. It never promotes the waiting list, sends a
 * message or unenrols the user: the enrolment belongs to core enrol, which has its own privacy handling.
 * The rate limit cache holds counters that expire in ten minutes and no export is possible, so it is not declared.
 *
 * @package    enrol_event
 * @category   privacy
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describes the personal data stored by the plugin.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('enrol_event', [
            'usermodified' => 'privacy:metadata:enrol_event:usermodified',
        ], 'privacy:metadata:enrol_event');

        $collection->add_database_table('enrol_event_reg', [
            'userid' => 'privacy:metadata:enrol_event_reg:userid',
            'status' => 'privacy:metadata:enrol_event_reg:status',
            'source' => 'privacy:metadata:enrol_event_reg:source',
            'timeconsented' => 'privacy:metadata:enrol_event_reg:timeconsented',
            'attended' => 'privacy:metadata:enrol_event_reg:attended',
            'timeregistered' => 'privacy:metadata:enrol_event_reg:timeregistered',
            'timecancelled' => 'privacy:metadata:enrol_event_reg:timecancelled',
            'timereminded' => 'privacy:metadata:enrol_event_reg:timereminded',
            'timecreated' => 'privacy:metadata:enrol_event_reg:timecreated',
            'timemodified' => 'privacy:metadata:enrol_event_reg:timemodified',
        ], 'privacy:metadata:enrol_event_reg');

        $collection->add_database_table('enrol_event_answer', [
            'value' => 'privacy:metadata:enrol_event_answer:value',
        ], 'privacy:metadata:enrol_event_answer');

        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
        $collection->add_subsystem_link('core_enrol', [], 'privacy:metadata:core_enrol');

        return $collection;
    }

    /**
     * Gets the course contexts with an event registration of the user.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $sql = "SELECT DISTINCT ctx.id
                  FROM {context} ctx
                  JOIN {enrol} e ON e.courseid = ctx.instanceid AND e.enrol = :enrol
                  JOIN {enrol_event_reg} r ON r.enrolid = e.id
                 WHERE ctx.contextlevel = :contextlevel AND r.userid = :userid";
        $contextlist->add_from_sql($sql, [
            'enrol' => 'event',
            'contextlevel' => CONTEXT_COURSE,
            'userid' => $userid,
        ]);
        return $contextlist;
    }

    /**
     * Gets the users with an event registration in a context.
     *
     * @param userlist $userlist
     * @return void
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof \context_course) {
            return;
        }
        $sql = "SELECT r.userid
                  FROM {enrol_event_reg} r
                  JOIN {enrol} e ON e.id = r.enrolid AND e.enrol = :enrol
                 WHERE e.courseid = :courseid";
        $userlist->add_from_sql('userid', $sql, ['enrol' => 'event', 'courseid' => $context->instanceid]);
    }

    /**
     * Exports the registrations and answers of the user, one subcontext per event instance.
     *
     * @param approved_contextlist $contextlist
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;

        if (!count($contextlist)) {
            return;
        }
        $userid = $contextlist->get_user()->id;
        $plugin = enrol_get_plugin('event');
        $countries = get_string_manager()->get_list_of_countries(false);

        [$insql, $inparams] = $DB->get_in_or_equal($contextlist->get_contextids(), SQL_PARAMS_NAMED);
        $sql = "SELECT r.*, ctx.id AS contextid
                  FROM {enrol_event_reg} r
                  JOIN {enrol} e ON e.id = r.enrolid AND e.enrol = :enrol
                  JOIN {context} ctx ON ctx.instanceid = e.courseid AND ctx.contextlevel = :contextlevel
                 WHERE r.userid = :userid AND ctx.id $insql
              ORDER BY r.id";
        $registrations = $DB->get_records_sql($sql, [
            'enrol' => 'event',
            'contextlevel' => CONTEXT_COURSE,
            'userid' => $userid,
        ] + $inparams);

        $statuses = [
            event_status::REG_REGISTERED => 'statusregistered',
            event_status::REG_WAITING => 'statuswaiting',
            event_status::REG_CANCELLED => 'statuscancelled',
        ];
        $time = static fn(int $value): ?string => $value ? transform::datetime($value) : null;

        foreach ($registrations as $reg) {
            $context = \context::instance_by_id($reg->contextid);
            $instance = $DB->get_record('enrol', ['id' => $reg->enrolid], '*', MUST_EXIST);
            $name = $plugin->get_instance_name($instance) . ' (' . $instance->id . ')';

            $answers = [];
            $sql = "SELECT q.id, q.qtype, q.label, a.value
                      FROM {enrol_event_answer} a
                      JOIN {enrol_event_question} q ON q.id = a.questionid
                     WHERE a.regid = :regid
                  ORDER BY q.sortorder, q.id";
            foreach ($DB->get_records_sql($sql, ['regid' => $reg->id]) as $answer) {
                $value = (string) $answer->value;
                if ($answer->qtype === question_manager::TYPE_CHECKBOX) {
                    $list = json_decode($value, true);
                    $value = is_array($list) ? implode(', ', array_map('strval', $list)) : $value;
                } else if ($answer->qtype === question_manager::TYPE_COUNTRY) {
                    $value = $countries[$value] ?? $value;
                }
                $answers[] = [
                    'question' => question_manager::format_text($answer->label, $context),
                    'answer' => $value,
                ];
            }

            writer::with_context($context)->export_data([get_string('pluginname', 'enrol_event'), $name], (object) [
                'status' => get_string($statuses[(int) $reg->status] ?? 'statusregistered', 'enrol_event'),
                'source' => get_string($reg->source ? 'sourcemanager' : 'sourceself', 'enrol_event'),
                'timeregistered' => $time((int) $reg->timeregistered),
                'timeconsented' => $time((int) $reg->timeconsented),
                'attended' => transform::yesno($reg->attended),
                'timecancelled' => $time((int) $reg->timecancelled),
                'timereminded' => $time((int) $reg->timereminded),
                'timecreated' => $time((int) $reg->timecreated),
                'timemodified' => $time((int) $reg->timemodified),
                'answers' => $answers,
            ]);
        }
    }

    /**
     * Deletes the registrations and answers of all users in a context. Instances, questions and files stay.
     *
     * @param \context $context
     * @return void
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        if (!$context instanceof \context_course) {
            return;
        }
        self::delete_registrations('e.courseid = :courseid', ['courseid' => $context->instanceid]);
    }

    /**
     * Deletes the registrations and answers of a user in the approved contexts.
     *
     * @param approved_contextlist $contextlist
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;

        $courseids = self::get_course_ids($contextlist->get_contextids());
        if (!$courseids) {
            return;
        }
        [$insql, $inparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        self::delete_registrations(
            "e.courseid $insql AND r.userid = :userid",
            $inparams + ['userid' => $contextlist->get_user()->id]
        );
    }

    /**
     * Deletes the registrations and answers of several users in a context.
     *
     * @param approved_userlist $userlist
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;

        $context = $userlist->get_context();
        $userids = $userlist->get_userids();
        if (!$context instanceof \context_course || !$userids) {
            return;
        }
        [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        self::delete_registrations(
            "e.courseid = :courseid AND r.userid $insql",
            $inparams + ['courseid' => $context->instanceid]
        );
    }

    /**
     * Maps course context ids to course ids, ignoring any other context level.
     *
     * @param int[] $contextids
     * @return int[]
     */
    private static function get_course_ids(array $contextids): array {
        global $DB;

        if (!$contextids) {
            return [];
        }
        [$insql, $inparams] = $DB->get_in_or_equal($contextids, SQL_PARAMS_NAMED);
        return $DB->get_fieldset_select(
            'context',
            'instanceid',
            "contextlevel = :contextlevel AND id $insql",
            ['contextlevel' => CONTEXT_COURSE] + $inparams
        );
    }

    /**
     * Deletes the registrations matching a condition, with their answers.
     *
     * @param string $where condition on the aliases r (enrol_event_reg) and e (enrol)
     * @param array $params
     * @return void
     */
    private static function delete_registrations(string $where, array $params): void {
        global $DB;

        $sql = "SELECT r.id
                  FROM {enrol_event_reg} r
                  JOIN {enrol} e ON e.id = r.enrolid AND e.enrol = :enrol
                 WHERE $where";
        $regids = $DB->get_fieldset_sql($sql, ['enrol' => 'event'] + $params);
        if (!$regids) {
            return;
        }
        $transaction = $DB->start_delegated_transaction();
        foreach (array_chunk($regids, 500) as $chunk) {
            [$insql, $inparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $DB->delete_records_select('enrol_event_answer', "regid $insql", $inparams);
            $DB->delete_records_select('enrol_event_reg', "id $insql", $inparams);
        }
        $transaction->allow_commit();
    }
}
