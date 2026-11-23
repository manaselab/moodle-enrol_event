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

use core_text;
use moodle_exception;
use stdClass;

/**
 * Persistence and validation of the registration questions of an instance.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_manager {
    /** @var string Single line text. */
    public const TYPE_TEXT = 'text';
    /** @var string Multiple line text. */
    public const TYPE_TEXTAREA = 'textarea';
    /** @var string Radio buttons. */
    public const TYPE_RADIO = 'radio';
    /** @var string Dropdown. */
    public const TYPE_SELECT = 'select';
    /** @var string Checkboxes. */
    public const TYPE_CHECKBOX = 'checkbox';
    /** @var string Country dropdown. */
    public const TYPE_COUNTRY = 'country';

    /** @var int Longest label accepted. */
    public const MAXLABEL = 255;

    /** @var int Longest option accepted. */
    public const MAXOPTION = 255;

    /** @var int Move one position up. */
    public const MOVE_UP = -1;

    /** @var int Move one position down. */
    public const MOVE_DOWN = 1;

    /**
     * Returns the question types with their language string identifiers.
     *
     * @return string[] type => identifier in enrol_event
     */
    public static function get_types(): array {
        return [
            self::TYPE_TEXT => 'questiontypetext',
            self::TYPE_TEXTAREA => 'questiontypetextarea',
            self::TYPE_RADIO => 'questiontyperadio',
            self::TYPE_SELECT => 'questiontypeselect',
            self::TYPE_CHECKBOX => 'questiontypecheckbox',
            self::TYPE_COUNTRY => 'questiontypecountry',
        ];
    }

    /**
     * Returns the types that need a list of options.
     *
     * @return string[]
     */
    public static function get_option_types(): array {
        return [self::TYPE_RADIO, self::TYPE_SELECT, self::TYPE_CHECKBOX];
    }

    /**
     * Splits the options text in one option per line. Blank lines are dropped.
     *
     * @param string|null $text
     * @return string[]
     */
    public static function parse_options(?string $text): array {
        $lines = preg_split('/\R/u', (string) $text) ?: [];
        return array_values(array_filter(array_map('trim', $lines), static fn($line) => $line !== ''));
    }

    /**
     * Returns the stored options that are missing from the submitted ones.
     *
     * Options are compared exactly, so a renamed option counts as removed.
     *
     * @param string|null $stored options text of the saved question
     * @param string|null $submitted options text of the new data
     * @return string[]
     */
    public static function find_removed_options(?string $stored, ?string $submitted): array {
        return array_values(array_diff(self::parse_options($stored), self::parse_options($submitted)));
    }

    /**
     * Formats a label or option for output.
     *
     * format_string() strips everything after a lone "<" as if it were a tag, so a text such as
     * "<18" would vanish. A "<" that cannot start a tag is escaped first.
     *
     * @param string $text
     * @param \context $context
     * @return string
     */
    public static function format_text(string $text, \context $context): string {
        $text = preg_replace('/<(?![a-z\/])/i', '&lt;', $text);
        return format_string($text, true, ['context' => $context]);
    }

    /**
     * Checks the data of a question.
     *
     * @param array $data qtype, label, options
     * @return array element name => [string identifier, string parameter]
     */
    public static function check_values(array $data): array {
        $errors = [];

        $qtype = (string) ($data['qtype'] ?? '');
        if (!array_key_exists($qtype, self::get_types())) {
            $errors['qtype'] = ['errorquestiontype', null];
        }

        $label = trim((string) ($data['label'] ?? ''));
        if ($label === '') {
            $errors['label'] = ['errorquestionlabel', null];
        } else if (core_text::strlen($label) > self::MAXLABEL) {
            $errors['label'] = ['errortoolong', self::MAXLABEL];
        }

        if (in_array($qtype, self::get_option_types(), true)) {
            $options = self::parse_options($data['options'] ?? '');
            if (!$options) {
                $errors['options'] = ['errorquestionoptions', null];
            } else if (count(array_unique($options)) !== count($options)) {
                $errors['options'] = ['errorquestionduplicateoptions', null];
            } else {
                foreach ($options as $option) {
                    if (core_text::strlen($option) > self::MAXOPTION) {
                        $errors['options'] = ['errortoolong', self::MAXOPTION];
                        break;
                    }
                }
            }
        }

        return $errors;
    }

    /**
     * Returns the questions of an instance in display order.
     *
     * @param int $enrolid
     * @return stdClass[] id => question
     */
    public static function get_questions(int $enrolid): array {
        global $DB;

        return $DB->get_records('enrol_event_question', ['enrolid' => $enrolid], 'sortorder ASC, id ASC');
    }

    /**
     * Returns a question of an instance.
     *
     * @param int $enrolid
     * @param int $questionid
     * @return stdClass
     * @throws moodle_exception when the question does not belong to the instance
     */
    public static function get_question(int $enrolid, int $questionid): stdClass {
        global $DB;

        $question = $DB->get_record('enrol_event_question', ['id' => $questionid, 'enrolid' => $enrolid]);
        if (!$question) {
            throw new moodle_exception('errorquestionnotfound', 'enrol_event');
        }
        return $question;
    }

    /**
     * Counts the answers given to a question.
     *
     * @param int $questionid
     * @return int
     */
    public static function count_answers(int $questionid): int {
        global $DB;

        return $DB->count_records('enrol_event_answer', ['questionid' => $questionid]);
    }

    /**
     * Adds a question at the end of the list.
     *
     * @param int $enrolid
     * @param array|stdClass $data qtype, label, options, required
     * @return int id of the new question
     * @throws moodle_exception when the data is not valid
     */
    public static function add_question(int $enrolid, $data): int {
        global $DB;

        $data = (array) $data;
        self::assert_valid($data);

        $now = time();
        $record = self::build_record($data);
        $record->enrolid = $enrolid;
        $record->timecreated = $now;
        $record->timemodified = $now;

        $transaction = $DB->start_delegated_transaction();
        $max = $DB->get_field('enrol_event_question', 'MAX(sortorder)', ['enrolid' => $enrolid]);
        $record->sortorder = (int) $max + 1;
        $id = $DB->insert_record('enrol_event_question', $record);
        $transaction->allow_commit();

        return $id;
    }

    /**
     * Updates a question. Once the question has answers, the type cannot change and
     * the options cannot be removed or renamed. New options and a new order are allowed.
     *
     * @param int $enrolid
     * @param int $questionid
     * @param array|stdClass $data qtype, label, options, required
     * @return void
     * @throws moodle_exception when the data is not valid or the question is not found
     */
    public static function update_question(int $enrolid, int $questionid, $data): void {
        global $DB;

        $existing = self::get_question($enrolid, $questionid);
        $data = (array) $data;
        self::assert_valid($data);

        $record = self::build_record($data);
        if ($record->qtype !== $existing->qtype && self::count_answers($questionid)) {
            throw new moodle_exception('errorquestiontypelocked', 'enrol_event');
        }

        if (
            self::count_answers($questionid)
            && in_array($existing->qtype, self::get_option_types(), true)
            && in_array($record->qtype, self::get_option_types(), true)
        ) {
            $removed = self::find_removed_options($existing->options, $record->options);
            if ($removed) {
                throw new moodle_exception('errorquestionoptionslocked', 'enrol_event', '', implode(', ', $removed));
            }
        }

        $record->id = $questionid;
        $record->timemodified = time();
        $DB->update_record('enrol_event_question', $record);
    }

    /**
     * Deletes a question with its answers and closes the gap in the order.
     *
     * @param int $enrolid
     * @param int $questionid
     * @return void
     * @throws moodle_exception when the question is not found
     */
    public static function delete_question(int $enrolid, int $questionid): void {
        global $DB;

        self::get_question($enrolid, $questionid);

        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('enrol_event_answer', ['questionid' => $questionid]);
        $DB->delete_records('enrol_event_question', ['id' => $questionid]);
        self::resequence($enrolid);
        $transaction->allow_commit();
    }

    /**
     * Moves a question one position up or down.
     *
     * @param int $enrolid
     * @param int $questionid
     * @param int $direction {@see self::MOVE_UP} or {@see self::MOVE_DOWN}
     * @return bool false when the question is already at the edge
     * @throws moodle_exception when the question is not found
     */
    public static function move_question(int $enrolid, int $questionid, int $direction): bool {
        global $DB;

        if (!in_array($direction, [self::MOVE_UP, self::MOVE_DOWN], true)) {
            throw new \coding_exception('Invalid direction');
        }
        self::get_question($enrolid, $questionid);

        $transaction = $DB->start_delegated_transaction();
        self::resequence($enrolid);
        $ids = array_keys(self::get_questions($enrolid));
        $position = array_search($questionid, $ids);
        $target = $position + $direction;
        if (!isset($ids[$target])) {
            $transaction->allow_commit();
            return false;
        }

        $now = time();
        $DB->set_field('enrol_event_question', 'sortorder', $target + 1, ['id' => $questionid]);
        $DB->set_field('enrol_event_question', 'sortorder', $position + 1, ['id' => $ids[$target]]);
        $DB->set_field_select(
            'enrol_event_question',
            'timemodified',
            $now,
            'id IN (:a, :b)',
            ['a' => $questionid, 'b' => $ids[$target]]
        );
        $transaction->allow_commit();

        return true;
    }

    /**
     * Rewrites the sort order of an instance as 1..n, keeping the current order.
     *
     * @param int $enrolid
     * @return void
     */
    private static function resequence(int $enrolid): void {
        global $DB;

        $position = 1;
        foreach (self::get_questions($enrolid) as $question) {
            if ((int) $question->sortorder !== $position) {
                $DB->set_field('enrol_event_question', 'sortorder', $position, ['id' => $question->id]);
            }
            $position++;
        }
    }

    /**
     * Throws for the first invalid value.
     *
     * @param array $data
     * @return void
     */
    private static function assert_valid(array $data): void {
        $errors = self::check_values($data);
        if ($errors) {
            [$identifier, $a] = reset($errors);
            throw new moodle_exception($identifier, 'enrol_event', '', $a);
        }
    }

    /**
     * Builds the database record from valid data.
     *
     * @param array $data
     * @return stdClass
     */
    private static function build_record(array $data): stdClass {
        $qtype = (string) $data['qtype'];
        $options = null;
        if (in_array($qtype, self::get_option_types(), true)) {
            $options = implode("\n", self::parse_options($data['options'] ?? ''));
        }

        return (object) [
            'qtype' => $qtype,
            'label' => trim((string) $data['label']),
            'options' => $options,
            'required' => empty($data['required']) ? 0 : 1,
        ];
    }
}
