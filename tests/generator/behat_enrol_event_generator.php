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
 * Behat data generator for enrol_event.
 *
 * Entities: "enrol_event > instances", "enrol_event > questions" and "enrol_event > registrations".
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_enrol_event_generator extends behat_generator_base {
    /** @var int Counter that gives every generated registration its own IP, so the rate limit never interferes. */
    private static int $registrations = 0;

    #[\Override]
    protected function get_creatable_entities(): array {
        return [
            'instances' => [
                'singular' => 'instance',
                'datagenerator' => 'instance',
                'required' => ['course'],
                'switchids' => ['course' => 'courseid'],
            ],
            'questions' => [
                'singular' => 'question',
                'datagenerator' => 'question',
                'required' => ['instance', 'label'],
                'switchids' => ['instance' => 'enrolid'],
            ],
            'registrations' => [
                'singular' => 'registration',
                'datagenerator' => 'registration',
                'required' => ['instance', 'user'],
                'switchids' => ['instance' => 'enrolid', 'user' => 'userid'],
            ],
        ];
    }

    /**
     * Gets the id of the event instance of a course.
     *
     * @param string $courseshortname course short name
     * @return int enrol instance id
     */
    protected function get_instance_id(string $courseshortname): int {
        global $DB;

        $courseid = $this->get_course_id($courseshortname);
        return (int) $DB->get_field('enrol', 'id', ['courseid' => $courseid, 'enrol' => 'event'], MUST_EXIST);
    }

    /**
     * Turns readable values of an instance into the stored ones.
     *
     * The start and end accept any date string, read in the event timezone (default Europe/Madrid).
     * The modality accepts online, onsite or hybrid and the visibility public or loggedin.
     *
     * @param array $data row of the step
     * @return array
     */
    protected function preprocess_instance(array $data): array {
        global $CFG;

        require_once($CFG->dirroot . '/enrol/event/lib.php');
        $timezone = new DateTimeZone($data['timezone'] ?? 'Europe/Madrid');
        $data['timezone'] = $timezone->getName();
        foreach (['timestart', 'timeend'] as $field) {
            if (isset($data[$field]) && !is_numeric($data[$field])) {
                $data[$field] = (new DateTime($data[$field], $timezone))->getTimestamp();
            }
        }
        if (isset($data['modality']) && !is_numeric($data['modality'])) {
            $modalities = [
                'online' => enrol_event_plugin::MODALITY_ONLINE,
                'onsite' => enrol_event_plugin::MODALITY_ONSITE,
                'hybrid' => enrol_event_plugin::MODALITY_HYBRID,
            ];
            $data['modality'] = $modalities[$data['modality']]
                ?? throw new coding_exception('Unknown modality ' . $data['modality']);
        }
        if (isset($data['visibility']) && !is_numeric($data['visibility'])) {
            $visibilities = [
                'public' => enrol_event_plugin::VISIBILITY_PUBLIC,
                'loggedin' => enrol_event_plugin::VISIBILITY_LOGGEDIN,
            ];
            $data['visibility'] = $visibilities[$data['visibility']]
                ?? throw new coding_exception('Unknown visibility ' . $data['visibility']);
        }
        return $data;
    }

    /**
     * Options of a question are separated with a semicolon in the step table.
     *
     * @param array $data row of the step
     * @return array
     */
    protected function preprocess_question(array $data): array {
        if (isset($data['options'])) {
            $data['options'] = implode("\n", array_map('trim', explode(';', $data['options'])));
        }
        return $data;
    }

    /**
     * Registers a user through the real registration service: consent given, required questions answered.
     *
     * The user is enrolled, or put on the waiting list when the event is full.
     *
     * @param array $data row of the step, with enrolid and userid
     * @return void
     */
    protected function process_registration(array $data): void {
        self::$registrations++;
        $answers = [];
        foreach (\enrol_event\local\question_manager::get_questions((int) $data['enrolid']) as $question) {
            if ($question->required) {
                $options = \enrol_event\local\question_manager::parse_options($question->options);
                $answers[(int) $question->id] = $options ? reset($options) : 'Behat';
            }
        }
        \enrol_event\local\registration_manager::register(
            (int) $data['enrolid'],
            (int) $data['userid'],
            $answers,
            true,
            null,
            'behat-generator-' . self::$registrations
        );
    }
}
