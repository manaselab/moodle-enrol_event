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
 * Tests for the registration question manager.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \enrol_event\local\question_manager
 */
final class question_manager_test extends \advanced_testcase {
    /**
     * Creates a course with an instance.
     *
     * @return \stdClass the enrol instance
     */
    private function create_instance(): \stdClass {
        $course = $this->getDataGenerator()->create_course();
        return $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_instance(['courseid' => $course->id]);
    }

    /**
     * Returns the labels of the questions in order.
     *
     * @param int $enrolid
     * @return string[]
     */
    private function labels(int $enrolid): array {
        return array_values(array_map(fn($q) => $q->label, question_manager::get_questions($enrolid)));
    }

    /**
     * Stores an answer to a question.
     *
     * @param int $enrolid
     * @param int $questionid
     * @return int registration id
     */
    private function create_answer(int $enrolid, int $questionid): int {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $regid = $DB->insert_record('enrol_event_reg', [
            'enrolid' => $enrolid,
            'userid' => $user->id,
            'status' => 0,
            'source' => 0,
            'timeregistered' => time(),
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $DB->insert_record('enrol_event_answer', ['regid' => $regid, 'questionid' => $questionid, 'value' => 'x']);
        return $regid;
    }

    public function test_add_appends_in_order(): void {
        $this->resetAfterTest();
        $instance = $this->create_instance();

        $first = question_manager::add_question($instance->id, ['qtype' => 'text', 'label' => ' First ']);
        question_manager::add_question($instance->id, ['qtype' => 'country', 'label' => 'Second', 'required' => 1]);

        $this->assertSame(['First', 'Second'], $this->labels($instance->id));
        $questions = question_manager::get_questions($instance->id);
        $this->assertSame(1, (int) $questions[$first]->sortorder);
        $this->assertSame(2, (int) array_values($questions)[1]->sortorder);
        $this->assertSame(1, (int) array_values($questions)[1]->required);
        $this->assertSame(0, (int) $questions[$first]->required);
    }

    public function test_options_are_normalised(): void {
        $this->resetAfterTest();
        $instance = $this->create_instance();

        $id = question_manager::add_question($instance->id, [
            'qtype' => 'radio',
            'label' => 'Pick',
            'options' => "  A \r\n\r\nB\n C ",
        ]);
        $this->assertSame("A\nB\nC", question_manager::get_question($instance->id, $id)->options);

        $text = question_manager::add_question($instance->id, ['qtype' => 'text', 'label' => 'Name', 'options' => 'ignored']);
        $this->assertNull(question_manager::get_question($instance->id, $text)->options);
    }

    public function test_generator_creates_question(): void {
        $this->resetAfterTest();
        $instance = $this->create_instance();

        $question = $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_question([
            'enrolid' => $instance->id,
            'qtype' => 'select',
            'options' => "One\nTwo",
        ]);
        $this->assertSame('select', $question->qtype);
        $this->assertSame($instance->id, $question->enrolid);
    }

    /**
     * Invalid data and the element that reports it.
     *
     * @return array
     */
    public static function invalid_data_provider(): array {
        return [
            'unknown type' => [['qtype' => 'date', 'label' => 'X'], 'qtype'],
            'missing type' => [['label' => 'X'], 'qtype'],
            'empty label' => [['qtype' => 'text', 'label' => '  '], 'label'],
            'label too long' => [['qtype' => 'text', 'label' => str_repeat('a', 256)], 'label'],
            'radio without options' => [['qtype' => 'radio', 'label' => 'X', 'options' => " \n "], 'options'],
            'select without options' => [['qtype' => 'select', 'label' => 'X'], 'options'],
            'checkbox without options' => [['qtype' => 'checkbox', 'label' => 'X', 'options' => ''], 'options'],
            'duplicate options' => [['qtype' => 'radio', 'label' => 'X', 'options' => "A\nB\nA"], 'options'],
            'option too long' => [['qtype' => 'radio', 'label' => 'X', 'options' => str_repeat('a', 256)], 'options'],
        ];
    }

    /**
     * Invalid question data is rejected.
     *
     * @dataProvider invalid_data_provider
     * @param array $data
     * @param string $element
     */
    public function test_validation_rejects(array $data, string $element): void {
        $this->resetAfterTest();
        $instance = $this->create_instance();

        $this->assertArrayHasKey($element, question_manager::check_values($data));

        $this->expectException(\moodle_exception::class);
        question_manager::add_question($instance->id, $data);
    }

    public function test_validation_accepts_limits(): void {
        $this->assertSame([], question_manager::check_values(['qtype' => 'text', 'label' => str_repeat('a', 255)]));
        $this->assertSame([], question_manager::check_values(['qtype' => 'checkbox', 'label' => 'X', 'options' => 'A']));
        $this->assertSame([], question_manager::check_values(['qtype' => 'country', 'label' => 'X']));
    }

    public function test_update(): void {
        $this->resetAfterTest();
        $instance = $this->create_instance();
        $id = question_manager::add_question($instance->id, ['qtype' => 'text', 'label' => 'Old']);

        question_manager::update_question($instance->id, $id, [
            'qtype' => 'radio',
            'label' => 'New',
            'options' => "A\nB",
            'required' => 1,
        ]);

        $question = question_manager::get_question($instance->id, $id);
        $this->assertSame('New', $question->label);
        $this->assertSame('radio', $question->qtype);
        $this->assertSame("A\nB", $question->options);
        $this->assertSame(1, (int) $question->required);
    }

    public function test_update_validates(): void {
        $this->resetAfterTest();
        $instance = $this->create_instance();
        $id = question_manager::add_question($instance->id, ['qtype' => 'text', 'label' => 'Old']);

        $this->expectException(\moodle_exception::class);
        question_manager::update_question($instance->id, $id, ['qtype' => 'radio', 'label' => 'New']);
    }

    public function test_type_is_locked_when_answered(): void {
        $this->resetAfterTest();
        $instance = $this->create_instance();
        $id = question_manager::add_question($instance->id, ['qtype' => 'text', 'label' => 'Old']);
        $this->create_answer($instance->id, $id);

        question_manager::update_question($instance->id, $id, ['qtype' => 'text', 'label' => 'Renamed']);
        $this->assertSame('Renamed', question_manager::get_question($instance->id, $id)->label);

        $this->expectException(\moodle_exception::class);
        question_manager::update_question($instance->id, $id, ['qtype' => 'country', 'label' => 'Renamed']);
    }

    public function test_question_of_another_instance_is_not_found(): void {
        $this->resetAfterTest();
        $one = $this->create_instance();
        $two = $this->create_instance();
        $id = question_manager::add_question($one->id, ['qtype' => 'text', 'label' => 'Mine']);

        try {
            question_manager::update_question($two->id, $id, ['qtype' => 'text', 'label' => 'Stolen']);
            $this->fail('Expected exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('errorquestionnotfound', $e->errorcode);
        }
        $this->expectException(\moodle_exception::class);
        question_manager::delete_question($two->id, $id);
    }

    public function test_delete_removes_answers_and_closes_gap(): void {
        global $DB;
        $this->resetAfterTest();
        $instance = $this->create_instance();
        $a = question_manager::add_question($instance->id, ['qtype' => 'text', 'label' => 'A']);
        $b = question_manager::add_question($instance->id, ['qtype' => 'text', 'label' => 'B']);
        $c = question_manager::add_question($instance->id, ['qtype' => 'text', 'label' => 'C']);
        $this->create_answer($instance->id, $a);
        $this->create_answer($instance->id, $a);
        $this->create_answer($instance->id, $b);

        $this->assertSame(2, question_manager::count_answers($a));
        question_manager::delete_question($instance->id, $a);

        $this->assertFalse($DB->record_exists('enrol_event_question', ['id' => $a]));
        $this->assertSame(0, $DB->count_records('enrol_event_answer', ['questionid' => $a]));
        $this->assertSame(1, $DB->count_records('enrol_event_answer', ['questionid' => $b]));
        $questions = question_manager::get_questions($instance->id);
        $this->assertSame([$b, $c], array_keys($questions));
        $this->assertSame([1, 2], array_map(fn($q) => (int) $q->sortorder, array_values($questions)));
    }

    public function test_move(): void {
        $this->resetAfterTest();
        $instance = $this->create_instance();
        $a = question_manager::add_question($instance->id, ['qtype' => 'text', 'label' => 'A']);
        $b = question_manager::add_question($instance->id, ['qtype' => 'text', 'label' => 'B']);
        $c = question_manager::add_question($instance->id, ['qtype' => 'text', 'label' => 'C']);

        $this->assertTrue(question_manager::move_question($instance->id, $c, question_manager::MOVE_UP));
        $this->assertSame(['A', 'C', 'B'], $this->labels($instance->id));

        $this->assertTrue(question_manager::move_question($instance->id, $a, question_manager::MOVE_DOWN));
        $this->assertSame(['C', 'A', 'B'], $this->labels($instance->id));

        $this->assertFalse(question_manager::move_question($instance->id, $c, question_manager::MOVE_UP));
        $this->assertFalse(question_manager::move_question($instance->id, $b, question_manager::MOVE_DOWN));
        $this->assertSame(['C', 'A', 'B'], $this->labels($instance->id));
    }

    public function test_move_repairs_duplicate_sort_order(): void {
        global $DB;
        $this->resetAfterTest();
        $instance = $this->create_instance();
        $a = question_manager::add_question($instance->id, ['qtype' => 'text', 'label' => 'A']);
        $b = question_manager::add_question($instance->id, ['qtype' => 'text', 'label' => 'B']);
        $DB->set_field('enrol_event_question', 'sortorder', 5, ['id' => $a]);
        $DB->set_field('enrol_event_question', 'sortorder', 5, ['id' => $b]);

        $this->assertTrue(question_manager::move_question($instance->id, $b, question_manager::MOVE_UP));
        $this->assertSame(['B', 'A'], $this->labels($instance->id));
    }

    public function test_move_rejects_invalid_direction(): void {
        $this->resetAfterTest();
        $instance = $this->create_instance();
        $id = question_manager::add_question($instance->id, ['qtype' => 'text', 'label' => 'A']);

        $this->expectException(\coding_exception::class);
        question_manager::move_question($instance->id, $id, 2);
    }

    public function test_instance_deletion_removes_questions_and_answers(): void {
        global $DB;
        $this->resetAfterTest();
        $instance = $this->create_instance();
        $id = question_manager::add_question($instance->id, ['qtype' => 'text', 'label' => 'A']);
        $this->create_answer($instance->id, $id);

        enrol_get_plugin('event')->delete_instance($instance);

        $this->assertSame(0, $DB->count_records('enrol_event_question', ['enrolid' => $instance->id]));
        $this->assertSame(0, $DB->count_records('enrol_event_answer', ['questionid' => $id]));
    }

    public function test_options_with_answers_cannot_be_removed_or_renamed(): void {
        $this->resetAfterTest();
        $instance = $this->create_instance();
        $id = question_manager::add_question($instance->id, ['qtype' => 'radio', 'label' => 'Pick', 'options' => "A\nB\nC"]);
        $this->create_answer($instance->id, $id);

        foreach (["A\nB", "A\nB\nCee", "A\nB\nc"] as $options) {
            try {
                $data = ['qtype' => 'radio', 'label' => 'Pick', 'options' => $options];
                question_manager::update_question($instance->id, $id, $data);
                $this->fail('Removing or renaming an answered option must be rejected.');
            } catch (\moodle_exception $e) {
                $this->assertSame('errorquestionoptionslocked', $e->errorcode);
            }
        }
        $this->assertSame("A\nB\nC", question_manager::get_question($instance->id, $id)->options);
    }

    public function test_options_with_answers_can_be_added_and_reordered(): void {
        $this->resetAfterTest();
        $instance = $this->create_instance();
        $id = question_manager::add_question($instance->id, ['qtype' => 'checkbox', 'label' => 'Pick', 'options' => "A\nB"]);
        $this->create_answer($instance->id, $id);

        question_manager::update_question($instance->id, $id, [
            'qtype' => 'checkbox',
            'label' => 'Pick',
            'options' => "C\nB\nA\nD",
        ]);
        $this->assertSame("C\nB\nA\nD", question_manager::get_question($instance->id, $id)->options);
    }

    public function test_options_without_answers_can_change_freely(): void {
        $this->resetAfterTest();
        $instance = $this->create_instance();
        $id = question_manager::add_question($instance->id, ['qtype' => 'radio', 'label' => 'Pick', 'options' => "A\nB"]);

        question_manager::update_question($instance->id, $id, ['qtype' => 'radio', 'label' => 'Pick', 'options' => 'Z']);
        $this->assertSame('Z', question_manager::get_question($instance->id, $id)->options);
    }

    public function test_find_removed_options(): void {
        $this->assertSame(['B'], question_manager::find_removed_options("A\nB", "A\nC"));
        $this->assertSame([], question_manager::find_removed_options("A\nB", "B\r\nA\n\nC"));
        $this->assertSame([], question_manager::find_removed_options(null, 'A'));
        $this->assertSame(['A'], question_manager::find_removed_options('A', null));
    }

    public function test_less_than_and_greater_than_survive_in_label_and_options(): void {
        $this->resetAfterTest();
        $instance = $this->create_instance();

        $id = question_manager::add_question($instance->id, [
            'qtype' => 'radio',
            'label' => 'Age <18 or A < B',
            'options' => "<18\n18-65\n>65\nA < B",
        ]);
        $question = question_manager::get_question($instance->id, $id);
        $this->assertSame('Age <18 or A < B', $question->label);
        $this->assertSame(['<18', '18-65', '>65', 'A < B'], question_manager::parse_options($question->options));
    }

    /**
     * Texts and what they look like in HTML.
     *
     * @return array
     */
    public static function format_text_provider(): array {
        return [
            'less than digit' => ['<18', '&lt;18'],
            'greater than' => ['>65', '&gt;65'],
            'spaced less than' => ['A < B', 'A &lt; B'],
            'ampersand' => ['R&D', 'R&amp;D'],
            'plain' => ['Age', 'Age'],
        ];
    }

    /**
     * The output keeps the characters visible and never leaves a raw angle bracket.
     *
     * @dataProvider format_text_provider
     * @param string $text
     * @param string $expected
     */
    public function test_format_text_escapes_angle_brackets(string $text, string $expected): void {
        global $CFG;
        $this->resetAfterTest();
        $context = \context_system::instance();

        foreach ([1, 0] as $striptags) {
            $CFG->formatstringstriptags = $striptags;
            \core\di::reset_container();
            $this->assertSame($expected, question_manager::format_text($text, $context));
        }
    }

    public function test_format_text_neutralises_markup(): void {
        $this->resetAfterTest();
        $output = question_manager::format_text('<script>alert(1)</script><b>x</b>', \context_system::instance());
        $this->assertStringNotContainsString('<script', $output);
    }
}
