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
use stdClass;

/**
 * Validates and normalises the answers submitted to the questions of an event.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class answer_validator {
    /** @var int Longest short text answer. */
    public const MAXTEXT = 255;

    /** @var int Longest long text answer. */
    public const MAXTEXTAREA = 5000;

    /** @var array Result of an answer that is not valid. */
    private const INVALID = [null, ['errorinvalidanswer', null]];

    /**
     * Checks the consent and the answers.
     *
     * @param int $enrolid
     * @param array $answers question id => submitted value (a string, or a list of strings for checkboxes)
     * @param bool $consent whether the consent box was ticked
     * @return array [errors, values]: errors as consent first, 'consent' or question id => [string identifier, parameter],
     *               values question id => string to store
     */
    public static function check(int $enrolid, array $answers, bool $consent): array {
        $errors = [];
        $values = [];
        if (!$consent) {
            $errors['consent'] = ['errorconsentrequired', null];
        }
        foreach (question_manager::get_questions($enrolid) as $question) {
            [$value, $error] = self::normalise($question, $answers[$question->id] ?? null);
            $error ??= self::missing_error($question, $value);
            if ($error) {
                $errors[$question->id] = $error;
            } else if ($value !== null) {
                $values[(int) $question->id] = $value;
            }
        }
        return [$errors, $values];
    }

    /**
     * Normalises one answer.
     *
     * Checkbox answers become a JSON list of option strings, in the order of the options.
     *
     * @param stdClass $question
     * @param mixed $raw submitted value
     * @return array [string to store or null when empty, error or null], error as [identifier, parameter]
     */
    public static function normalise(stdClass $question, $raw): array {
        $type = $question->qtype;
        $list = self::to_list($type, $raw);
        if ($list === null) {
            return self::INVALID;
        }
        if (!$list) {
            return [null, null];
        }
        return match ($type) {
            question_manager::TYPE_TEXT => self::text($list[0], self::MAXTEXT),
            question_manager::TYPE_TEXTAREA => self::text($list[0], self::MAXTEXTAREA),
            question_manager::TYPE_RADIO, question_manager::TYPE_SELECT => self::option($question, $list[0]),
            question_manager::TYPE_CHECKBOX => self::checkboxes($question, $list),
            question_manager::TYPE_COUNTRY => self::country($list[0]),
            default => self::INVALID,
        };
    }

    /**
     * Error of a required question left empty.
     *
     * @param stdClass $question
     * @param string|null $value normalised answer
     * @return array|null
     */
    private static function missing_error(stdClass $question, ?string $value): ?array {
        return $value === null && !empty($question->required) ? ['errorrequiredanswer', null] : null;
    }

    /**
     * Turns the raw value into a list of trimmed, non empty strings.
     *
     * @param string $type question type
     * @param mixed $raw submitted value
     * @return string[]|null null when an array was submitted to a question that takes a single value
     */
    private static function to_list(string $type, $raw): ?array {
        if (is_array($raw) && $type !== question_manager::TYPE_CHECKBOX) {
            return null;
        }
        $list = is_array($raw) ? $raw : [$raw];
        $list = array_map(static fn($item) => is_scalar($item) ? trim((string) $item) : '', $list);
        return array_values(array_filter($list, static fn($item) => $item !== ''));
    }

    /**
     * Normalises a text answer.
     *
     * @param string $value
     * @param int $max longest accepted length
     * @return array
     */
    private static function text(string $value, int $max): array {
        return core_text::strlen($value) > $max ? [null, ['errortoolong', $max]] : [$value, null];
    }

    /**
     * Normalises a single choice answer.
     *
     * @param stdClass $question
     * @param string $value
     * @return array
     */
    private static function option(stdClass $question, string $value): array {
        return in_array($value, question_manager::parse_options($question->options), true) ? [$value, null] : self::INVALID;
    }

    /**
     * Normalises a multiple choice answer.
     *
     * @param stdClass $question
     * @param string[] $list
     * @return array
     */
    private static function checkboxes(stdClass $question, array $list): array {
        $options = question_manager::parse_options($question->options);
        if (array_diff($list, $options)) {
            return self::INVALID;
        }
        $chosen = array_values(array_intersect($options, $list));
        return [json_encode($chosen, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), null];
    }

    /**
     * Normalises a country answer.
     *
     * @param string $value country code
     * @return array
     */
    private static function country(string $value): array {
        return array_key_exists($value, get_string_manager()->get_list_of_countries(false)) ? [$value, null] : self::INVALID;
    }
}
