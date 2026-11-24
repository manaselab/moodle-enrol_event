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
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use enrol_event\local\event_status;

/**
 * Tests for the privacy provider.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \enrol_event\privacy\provider
 */
final class provider_test extends provider_testcase {
    /**
     * Creates an instance, with a text, a checkbox and a country question.
     *
     * @param \stdClass $course
     * @return array enrol instance, questions indexed by qtype
     */
    private function create_instance(\stdClass $course): array {
        $generator = $this->getDataGenerator()->get_plugin_generator('enrol_event');
        $instance = $generator->create_instance(['courseid' => $course->id, 'name' => 'Open day']);
        $questions = [
            'text' => $generator->create_question(['enrolid' => $instance->id, 'label' => 'Diet']),
            'checkbox' => $generator->create_question([
                'enrolid' => $instance->id,
                'qtype' => 'checkbox',
                'label' => 'Sessions',
                'options' => "Morning\nAfternoon",
            ]),
            'country' => $generator->create_question(['enrolid' => $instance->id, 'qtype' => 'country', 'label' => 'Origin']),
        ];
        return [$instance, $questions];
    }

    /**
     * Registers a user with an answer to each question.
     *
     * @param \stdClass $instance
     * @param array $questions
     * @param \stdClass $user
     * @param array $reg extra registration fields
     * @return \stdClass the registration
     */
    private function register(\stdClass $instance, array $questions, \stdClass $user, array $reg = []): \stdClass {
        global $DB;

        $generator = $this->getDataGenerator()->get_plugin_generator('enrol_event');
        $registration = $generator->create_registration(['enrolid' => $instance->id, 'userid' => $user->id] + $reg);
        $values = ['text' => 'Vegan', 'checkbox' => json_encode(['Morning', 'Afternoon']), 'country' => 'ES'];
        foreach ($questions as $type => $question) {
            $DB->insert_record('enrol_event_answer', [
                'regid' => $registration->id,
                'questionid' => $question->id,
                'value' => $values[$type],
            ]);
        }
        return $registration;
    }

    /**
     * Two courses, each with an instance and registered users u1 and u2. User u3 is only in the second one.
     *
     * @return array
     */
    private function scenario(): array {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course1 = $generator->create_course();
        $course2 = $generator->create_course();
        [$instance1, $questions1] = $this->create_instance($course1);
        [$instance2, $questions2] = $this->create_instance($course2);
        $users = [];
        foreach (['u1', 'u2', 'u3'] as $name) {
            $users[$name] = $generator->create_user();
        }
        $this->register($instance1, $questions1, $users['u1']);
        $this->register($instance1, $questions1, $users['u2']);
        $this->register($instance2, $questions2, $users['u1']);
        $this->register($instance2, $questions2, $users['u3']);
        return [
            'users' => $users,
            'contexts' => [\context_course::instance($course1->id), \context_course::instance($course2->id)],
            'instances' => [$instance1, $instance2],
            'questions' => [$questions1, $questions2],
        ];
    }

    /**
     * Counts the registrations and answers of a course.
     *
     * @param int $courseid
     * @return int[] registrations, answers
     */
    private function count_rows(int $courseid): array {
        global $DB;

        $params = ['courseid' => $courseid];
        $regs = $DB->count_records_sql(
            'SELECT COUNT(1) FROM {enrol_event_reg} r JOIN {enrol} e ON e.id = r.enrolid WHERE e.courseid = :courseid',
            $params
        );
        $answers = $DB->count_records_sql(
            'SELECT COUNT(1) FROM {enrol_event_answer} a
               JOIN {enrol_event_reg} r ON r.id = a.regid
               JOIN {enrol} e ON e.id = r.enrolid
              WHERE e.courseid = :courseid',
            $params
        );
        return [$regs, $answers];
    }

    public function test_get_metadata(): void {
        $collection = provider::get_metadata(new collection('enrol_event'));
        $names = array_map(static fn($item) => $item->get_name(), $collection->get_collection());

        $this->assertEqualsCanonicalizing(
            ['enrol_event', 'enrol_event_reg', 'enrol_event_answer', 'core_message', 'core_enrol'],
            $names
        );
        foreach ($collection->get_collection() as $item) {
            if ($item->get_name() === 'enrol_event_reg') {
                $this->assertEqualsCanonicalizing(
                    ['userid', 'status', 'source', 'timeconsented', 'attended', 'timeregistered',
                        'timecancelled', 'timereminded', 'timecreated', 'timemodified'],
                    array_keys($item->get_privacy_fields())
                );
            }
        }
    }

    public function test_get_contexts_for_userid(): void {
        $data = $this->scenario();
        [$context1, $context2] = $data['contexts'];

        $this->assertEqualsCanonicalizing(
            [$context1->id, $context2->id],
            provider::get_contexts_for_userid($data['users']['u1']->id)->get_contextids()
        );
        $this->assertEquals([$context2->id], provider::get_contexts_for_userid($data['users']['u3']->id)->get_contextids());
        $nodata = $this->getDataGenerator()->create_user();
        $this->assertEmpty(provider::get_contexts_for_userid($nodata->id)->get_contextids());
    }

    public function test_get_users_in_context(): void {
        $data = $this->scenario();
        [$context1, $context2] = $data['contexts'];

        $userlist = new userlist($context1, 'enrol_event');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$data['users']['u1']->id, $data['users']['u2']->id], $userlist->get_userids());

        $userlist = new userlist($context2, 'enrol_event');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$data['users']['u1']->id, $data['users']['u3']->id], $userlist->get_userids());

        $userlist = new userlist(\context_system::instance(), 'enrol_event');
        provider::get_users_in_context($userlist);
        $this->assertEmpty($userlist->get_userids());
    }

    public function test_export_user_data(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        [$instance, $questions] = $this->create_instance($course);
        [$otherinstance, $otherquestions] = $this->create_instance($other);
        $user = $this->getDataGenerator()->create_user();
        $another = $this->getDataGenerator()->create_user();
        $this->register($instance, $questions, $user, [
            'status' => event_status::REG_WAITING,
            'source' => 1,
            'attended' => 1,
            'timeconsented' => 1700000000,
            'timeregistered' => 1700000100,
            'timecancelled' => 0,
            'timereminded' => 1700000200,
            'timecreated' => 1700000300,
            'timemodified' => 1700000400,
        ]);
        $this->register($instance, $questions, $another);
        $this->register($otherinstance, $otherquestions, $user);
        $context = \context_course::instance($course->id);

        $this->export_context_data_for_user($user->id, $context, 'enrol_event');
        $writer = writer::with_context($context);
        $this->assertTrue($writer->has_any_data());
        $subcontext = [get_string('pluginname', 'enrol_event'), 'Open day (' . $instance->id . ')'];
        $data = $writer->get_data($subcontext);

        $this->assertEquals(get_string('statuswaiting', 'enrol_event'), $data->status);
        $this->assertEquals(get_string('sourcemanager', 'enrol_event'), $data->source);
        $this->assertEquals(transform::datetime(1700000100), $data->timeregistered);
        $this->assertEquals(transform::datetime(1700000000), $data->timeconsented);
        $this->assertEquals(transform::yesno(1), $data->attended);
        $this->assertNull($data->timecancelled);
        $this->assertEquals(transform::datetime(1700000200), $data->timereminded);
        $this->assertEquals(transform::datetime(1700000300), $data->timecreated);
        $this->assertEquals(transform::datetime(1700000400), $data->timemodified);
        $this->assertEquals([
            ['question' => 'Diet', 'answer' => 'Vegan'],
            ['question' => 'Sessions', 'answer' => 'Morning, Afternoon'],
            ['question' => 'Origin', 'answer' => get_string_manager()->get_list_of_countries(false)['ES']],
        ], $data->answers);

        $othercontext = \context_course::instance($other->id);
        $this->assertFalse(writer::with_context($othercontext)->has_any_data());
        $this->assertEquals(3, $DB->count_records('enrol_event_answer', ['regid' => $DB->get_field(
            'enrol_event_reg',
            'id',
            ['enrolid' => $instance->id, 'userid' => $another->id]
        )]));
    }

    public function test_export_user_data_without_registration(): void {
        $data = $this->scenario();
        $user = $this->getDataGenerator()->create_user();

        $this->export_context_data_for_user($user->id, $data['contexts'][0], 'enrol_event');
        $this->assertFalse(writer::with_context($data['contexts'][0])->has_any_data());
    }

    public function test_delete_data_for_all_users_in_context(): void {
        global $DB;

        $data = $this->scenario();
        [$context1, $context2] = $data['contexts'];
        $course1 = $context1->instanceid;
        $course2 = $context2->instanceid;
        $instance = $data['instances'][0];

        provider::delete_data_for_all_users_in_context($context1);

        $this->assertEquals([0, 0], $this->count_rows($course1));
        $this->assertEquals([2, 6], $this->count_rows($course2));
        $this->assertTrue($DB->record_exists('enrol_event', ['enrolid' => $instance->id]));
        $this->assertEquals(3, $DB->count_records('enrol_event_question', ['enrolid' => $instance->id]));

        provider::delete_data_for_all_users_in_context(\context_system::instance());
        $this->assertEquals([2, 6], $this->count_rows($course2));
    }

    public function test_delete_data_for_all_users_keeps_instance_files(): void {
        $data = $this->scenario();
        $context = $data['contexts'][0];
        $instance = $data['instances'][0];
        $fs = get_file_storage();
        $fs->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'enrol_event',
            'filearea' => 'banner',
            'itemid' => $instance->id,
            'filepath' => '/',
            'filename' => 'banner.png',
        ], 'content');

        provider::delete_data_for_all_users_in_context($context);

        $this->assertCount(1, $fs->get_area_files($context->id, 'enrol_event', 'banner', $instance->id, 'id', false));
    }

    public function test_delete_data_for_user(): void {
        $data = $this->scenario();
        [$context1, $context2] = $data['contexts'];
        $u1 = $data['users']['u1'];

        $contextlist = new approved_contextlist($u1, 'enrol_event', [$context1->id]);
        provider::delete_data_for_user($contextlist);

        $this->assertEquals([1, 3], $this->count_rows($context1->instanceid));
        $this->assertEquals([2, 6], $this->count_rows($context2->instanceid));
        $this->assertEquals([$context2->id], provider::get_contexts_for_userid($u1->id)->get_contextids());

        $contextids = [$context1->id, $context2->id, \context_system::instance()->id];
        $contextlist = new approved_contextlist($u1, 'enrol_event', $contextids);
        provider::delete_data_for_user($contextlist);
        $this->assertEquals([1, 3], $this->count_rows($context2->instanceid));
        $this->assertEmpty(provider::get_contexts_for_userid($u1->id)->get_contextids());
    }

    public function test_delete_data_for_users(): void {
        global $DB;

        $data = $this->scenario();
        [$context1, $context2] = $data['contexts'];
        $users = $data['users'];

        $userlist = new approved_userlist($context2, 'enrol_event', [$users['u1']->id, $users['u3']->id]);
        provider::delete_data_for_users($userlist);

        $this->assertEquals([0, 0], $this->count_rows($context2->instanceid));
        $this->assertEquals([2, 6], $this->count_rows($context1->instanceid));
        $this->assertEquals(0, $DB->count_records_select('enrol_event_answer', 'regid NOT IN (SELECT id FROM {enrol_event_reg})'));

        provider::delete_data_for_users(new approved_userlist($context1, 'enrol_event', []));
        $this->assertEquals([2, 6], $this->count_rows($context1->instanceid));
    }

    public function test_delete_does_not_touch_enrolments_or_promote(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('enrol_event');
        $instance = $generator->create_instance(['courseid' => $course->id, 'maxplaces' => 1, 'waitlist' => 1]);
        $registered = $this->getDataGenerator()->create_user();
        $waiting = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($registered->id, $course->id, null, 'event');
        $generator->create_registration(['enrolid' => $instance->id, 'userid' => $registered->id]);
        $generator->create_registration([
            'enrolid' => $instance->id,
            'userid' => $waiting->id,
            'status' => event_status::REG_WAITING,
        ]);
        $sink = $this->redirectMessages();

        $context = \context_course::instance($course->id);
        provider::delete_data_for_user(new approved_contextlist($registered, 'enrol_event', [$context->id]));

        $this->assertEquals(0, $sink->count());
        $this->assertTrue(is_enrolled($context, $registered));
        $this->assertEquals(
            event_status::REG_WAITING,
            $DB->get_field('enrol_event_reg', 'status', ['enrolid' => $instance->id, 'userid' => $waiting->id])
        );
    }
}
