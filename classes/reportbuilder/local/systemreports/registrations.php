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

declare(strict_types=1);

namespace enrol_event\reportbuilder\local\systemreports;

use context_course;
use core_reportbuilder\local\entities\user;
use core_reportbuilder\local\helpers\database;
use core_reportbuilder\local\report\action;
use core_reportbuilder\local\report\column;
use core_reportbuilder\system_report;
use enrol_event\local\event_status;
use enrol_event\local\question_manager;
use enrol_event\reportbuilder\local\entities\registration;
use lang_string;
use moodle_url;
use pix_icon;
use stdClass;

/**
 * Registrations of an event instance, with one column per registration question.
 *
 * Parameter: enrolid. The report context is the course of the instance. Only users who can view the
 * registrations see it, so only they see the answers.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class registrations extends system_report {
    /** @var stdClass|null enrol row of the instance, null when it is not an event instance of the report course */
    private ?stdClass $instance = null;

    #[\Override]
    protected function initialise(): void {
        $this->instance = $this->find_instance();

        $regentity = new registration();
        $regalias = $regentity->get_table_alias('enrol_event_reg');
        $this->set_main_table('enrol_event_reg', $regalias);
        $this->add_entity($regentity);

        $userentity = new user();
        $useralias = $userentity->get_table_alias('user');
        $this->add_entity($userentity->add_join("JOIN {user} {$useralias} ON {$useralias}.id = {$regalias}.userid"));

        $this->add_base_condition_simple("{$regalias}.enrolid", $this->instance->id ?? 0);
        $this->add_base_fields("{$regalias}.id, {$regalias}.userid, {$regalias}.status, {$regalias}.attended");

        $this->add_columns_from_entities([
            'user:fullnamewithlink',
            'user:email',
            'registration:status',
            'registration:source',
            'registration:timeregistered',
            'registration:timeconsented',
            'registration:attended',
            'registration:timecancelled',
        ]);
        $this->add_question_columns($regentity);
        $this->set_initial_sort_column('registration:timeregistered', SORT_ASC);

        $this->add_filters_from_entities([
            'registration:status',
            'registration:source',
            'registration:attended',
            'registration:timeregistered',
            'user:fullname',
            'user:email',
        ]);

        if ($this->instance && has_capability('enrol/event:manage', $this->get_context())) {
            $this->add_actions();
        }
        $this->set_downloadable(true, 'registrations');
    }

    #[\Override]
    protected function can_view(): bool {
        $context = $this->get_context();
        $instance = $this->find_instance();
        return $instance !== null
            && $context->contextlevel === CONTEXT_COURSE
            && has_capability('enrol/event:viewregistrations', $context);
    }

    /**
     * Returns the instance of the report, only when it is an event instance of the course of the report.
     *
     * @return stdClass|null
     */
    private function find_instance(): ?stdClass {
        global $DB;

        $context = $this->get_context();
        if ($context->contextlevel !== CONTEXT_COURSE) {
            return null;
        }
        $enrolid = (int) $this->get_parameter('enrolid', 0, PARAM_INT);
        $instance = $DB->get_record('enrol', ['id' => $enrolid, 'enrol' => 'event', 'courseid' => $context->instanceid]);
        return $instance ?: null;
    }

    /**
     * Adds one column per question of the instance, in the display order of the questions.
     *
     * @param registration $regentity
     * @return void
     */
    private function add_question_columns(registration $regentity): void {
        if (!$this->instance) {
            return;
        }
        $context = context_course::instance((int) $this->instance->courseid);
        $regalias = $regentity->get_table_alias('enrol_event_reg');
        foreach (question_manager::get_questions((int) $this->instance->id) as $question) {
            $answeralias = database::generate_alias();
            $title = new lang_string('questioncolumn', 'enrol_event', question_manager::format_text($question->label, $context));
            $column = (new column('question' . (int) $question->id, $title, $regentity->get_entity_name()))
                ->add_join("LEFT JOIN {enrol_event_answer} {$answeralias}
                                   ON {$answeralias}.regid = {$regalias}.id AND {$answeralias}.questionid = " . (int) $question->id)
                ->set_type(column::TYPE_LONGTEXT)
                ->add_field("{$answeralias}.value", 'answer')
                ->set_is_sortable(!in_array($question->qtype, [question_manager::TYPE_CHECKBOX, question_manager::TYPE_TEXTAREA]))
                ->add_callback(static fn(?string $value): string => self::format_answer($question, $value));
            $this->add_column($column);
        }
    }

    /**
     * Formats a stored answer to be read: checkbox lists are joined, countries are named, text is escaped.
     *
     * @param stdClass $question
     * @param string|null $value stored value
     * @return string
     */
    public static function format_answer(stdClass $question, ?string $value): string {
        if ($value === null || $value === '') {
            return '';
        }
        if ($question->qtype === question_manager::TYPE_CHECKBOX) {
            $list = json_decode($value, true);
            return is_array($list) ? s(implode(', ', array_map('strval', $list))) : s($value);
        }
        if ($question->qtype === question_manager::TYPE_COUNTRY) {
            return s(get_string_manager()->get_list_of_countries(false)[$value] ?? $value);
        }
        return s($value);
    }

    /**
     * Adds the manual actions. Each one opens a confirmation page, nothing changes on a GET.
     *
     * @return void
     */
    private function add_actions(): void {
        $base = ['enrolid' => (int) $this->instance->id, 'regid' => ':id'];
        $status = static fn(stdClass $row): int => (int) $row->status;

        $definitions = [
            ['attended', 'i/checked', 'attendedmark', static fn(stdClass $row): bool =>
                $status($row) === event_status::REG_REGISTERED && !$row->attended],
            ['unattended', 'i/unchecked', 'attendedunmark', static fn(stdClass $row): bool =>
                $status($row) === event_status::REG_REGISTERED && (bool) $row->attended],
            ['promote', 't/up', 'promote', static fn(stdClass $row): bool => $status($row) === event_status::REG_WAITING],
            ['resend', 'i/email', 'resendmessage', static fn(stdClass $row): bool =>
                $status($row) !== event_status::REG_CANCELLED],
            ['cancel', 'i/delete', 'cancelregistrationaction', static fn(stdClass $row): bool =>
                $status($row) !== event_status::REG_CANCELLED],
        ];
        foreach ($definitions as [$name, $icon, $string, $visible]) {
            $this->add_action((new action(
                new moodle_url('/enrol/event/registrations.php', $base + ['action' => $name]),
                new pix_icon($icon, '', 'core'),
                [],
                false,
                new lang_string($string, 'enrol_event')
            ))->add_callback($visible));
        }
    }
}
