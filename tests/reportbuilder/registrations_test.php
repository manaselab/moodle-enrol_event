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

namespace enrol_event\reportbuilder;

use core_reportbuilder\exception\report_access_exception;
use core_reportbuilder\local\filters\boolean_select;
use core_reportbuilder\local\filters\date;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\filters\text;
use core_reportbuilder\system_report_factory;
use enrol_event\local\event_status;
use enrol_event\local\registration_manager;
use enrol_event\reportbuilder\local\systemreports\registrations;
use core_reportbuilder\local\helpers\user_filter_manager;
use core_reportbuilder\testable_system_report_table;

/**
 * Tests for the registrations system report.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \enrol_event\reportbuilder\local\systemreports\registrations
 * @covers     \enrol_event\reportbuilder\local\entities\registration
 */
final class registrations_test extends \advanced_testcase {
    /** @var int Event start used by the tests, in the future of every test run. */
    private const START = 4102444800;

    /** @var \stdClass enrol instance */
    private \stdClass $instance;

    /** @var \stdClass[] questions by type */
    private array $questions = [];

    /** @var \stdClass[] users by first name */
    private array $users = [];

    /** @var \stdClass[] registration rows by first name */
    private array $regs = [];

    #[\Override]
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/reportbuilder/tests/fixtures/testable_system_report_table.php');
        \cache::make('enrol_event', 'ratelimit')->purge();
    }

    /**
     * Creates the event with one question of each type and four registrations.
     *
     * Alice is registered with answers, Bob is waiting, Carol cancelled, Dave was added by a manager and attended.
     *
     * @return void
     */
    private function create_event(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $enrolgenerator = $generator->get_plugin_generator('enrol_event');
        $course = $generator->create_course();
        $this->instance = $enrolgenerator->create_instance([
            'courseid' => $course->id,
            'timestart' => self::START,
            'timeend' => self::START + HOURSECS,
            'maxplaces' => 2,
            'waitlist' => 1,
        ]);
        $options = "Red\nBlue\nGreen";
        $definitions = [
            'text' => ['Favourite colour', null],
            'textarea' => ['Comments', null],
            'radio' => ['Size', "Small\nLarge"],
            'select' => ['Shirt', "S\nM\nL"],
            'checkbox' => ['Colours', $options],
            'country' => ['Country', null],
        ];
        foreach ($definitions as $type => [$label, $opts]) {
            $this->questions[$type] = $enrolgenerator->create_question([
                'enrolid' => $this->instance->id, 'qtype' => $type, 'label' => $label, 'options' => $opts,
            ]);
        }

        foreach (['Alice', 'Bob', 'Carol', 'Dave'] as $name) {
            $this->users[$name] = $generator->create_user([
                'firstname' => $name,
                'lastname' => 'Tester',
                'email' => strtolower($name) . '@example.com',
            ]);
        }
        $q = $this->questions;
        $this->regs['Alice'] = registration_manager::register((int) $this->instance->id, (int) $this->users['Alice']->id, [
            $q['text']->id => 'Green & blue',
            $q['textarea']->id => "Line one\nLine two",
            $q['radio']->id => 'Large',
            $q['select']->id => 'M',
            $q['checkbox']->id => ['Red', 'Green'],
            $q['country']->id => 'ES',
        ], true);
        $this->regs['Carol'] = registration_manager::register((int) $this->instance->id, (int) $this->users['Carol']->id, [], true);
        $this->regs['Bob'] = registration_manager::register((int) $this->instance->id, (int) $this->users['Bob']->id, [], true);
        registration_manager::cancel((int) $this->instance->id, (int) $this->users['Carol']->id, 2);
        // Bob was waiting and took the place freed by Carol. Dave queues behind him.
        $this->regs['Dave'] = $enrolgenerator->create_registration([
            'enrolid' => $this->instance->id,
            'userid' => $this->users['Dave']->id,
            'status' => event_status::REG_WAITING,
            'source' => registration_manager::SOURCE_MANAGER,
            'attended' => 1,
        ]);
        $times = ['Alice' => 1000, 'Bob' => 2000, 'Carol' => 3000, 'Dave' => 4000];
        foreach ($times as $name => $time) {
            $DB->set_field('enrol_event_reg', 'timeregistered', self::START + $time, ['id' => $this->regs[$name]->id]);
        }
    }

    /**
     * Returns the report as the current user.
     *
     * @param \stdClass|null $instance defaults to the instance of the test
     * @param \context|null $context defaults to the course context of the instance
     * @return \core_reportbuilder\system_report
     */
    private function create_report(?\stdClass $instance = null, ?\context $context = null) {
        $instance ??= $this->instance;
        $context ??= \context_course::instance($instance->courseid);
        return system_report_factory::create(
            registrations::class,
            $context,
            'enrol_event',
            '',
            (int) $instance->id,
            ['enrolid' => (int) $instance->id]
        );
    }

    /**
     * Returns the rows of the report as the current user, keyed by first name.
     *
     * @param array $filters filter values
     * @param \stdClass|null $instance
     * @return array[] column name => formatted value
     */
    private function get_rows(array $filters = [], ?\stdClass $instance = null): array {
        $report = $this->create_report($instance);
        $reportid = $report->get_report_persistent()->get('id');
        user_filter_manager::set($reportid, $filters);
        $table = testable_system_report_table::create($reportid, ['enrolid' => (int) ($instance ?? $this->instance)->id]);
        return $table->get_table_rows();
    }

    /**
     * Returns the first names of the rows, in order.
     *
     * @param array[] $rows
     * @return string[]
     */
    private function names(array $rows): array {
        return array_map(static fn(array $row): string => trim(explode(' ', strip_tags($row['fullnamewithlink']))[0]), $rows);
    }

    /**
     * Logs in a new user with a role in the course.
     *
     * @param string $role shortname
     * @return \stdClass
     */
    private function login_as(string $role): \stdClass {
        $course = get_course($this->instance->courseid);
        $user = $this->getDataGenerator()->create_and_enrol($course, $role);
        $this->setUser($user);
        return $user;
    }

    public function test_rows_show_one_line_per_registration_with_the_core_columns(): void {
        $this->create_event();
        $this->login_as('editingteacher');

        $rows = $this->get_rows();

        $this->assertSame(['Alice', 'Bob', 'Carol', 'Dave'], $this->names($rows));
        $alice = $rows[0];
        $this->assertStringContainsString('<a ', $alice['fullnamewithlink']);
        $this->assertSame('alice@example.com', $alice['email']);
        $this->assertSame('Registered', $alice['status']);
        $this->assertSame('Self registration', $alice['source']);
        $this->assertSame(userdate(self::START + 1000), $alice['timeregistered']);
        $this->assertNotSame('', $alice['timeconsented']);
        $this->assertSame('No', $alice['attended']);
        $this->assertSame('', $alice['timecancelled']);

        $this->assertSame('Cancelled', $rows[2]['status']);
        $this->assertNotSame('', $rows[2]['timecancelled']);
        $this->assertSame('On the waiting list', $rows[3]['status']);
        $this->assertSame('Added by a manager', $rows[3]['source']);
        $this->assertSame('Yes', $rows[3]['attended']);
    }

    public function test_there_is_a_column_per_question_and_answers_are_readable(): void {
        $this->create_event();
        $this->login_as('editingteacher');
        $report = $this->create_report();
        $titles = array_map(static fn($column) => $column->get_title(), $report->get_columns());
        $q = $this->questions;

        foreach (['Favourite colour', 'Comments', 'Size', 'Shirt', 'Colours', 'Country'] as $label) {
            $this->assertContains($label, $titles);
        }

        $rows = $this->get_rows();
        $alice = $rows[0];
        $this->assertSame('Green &amp; blue', $alice['question' . $q['text']->id]);
        $this->assertSame("Line one\nLine two", $alice['question' . $q['textarea']->id]);
        $this->assertSame('Large', $alice['question' . $q['radio']->id]);
        $this->assertSame('M', $alice['question' . $q['select']->id]);
        $this->assertSame('Red, Green', $alice['question' . $q['checkbox']->id]);
        $this->assertSame('Spain', $alice['question' . $q['country']->id]);
        foreach ($q as $question) {
            $this->assertSame('', $rows[1]['question' . $question->id], 'Unanswered question stays empty');
        }
    }

    public function test_question_columns_follow_the_question_order_and_ignore_other_instances(): void {
        $this->create_event();
        $other = $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_instance([
            'courseid' => $this->getDataGenerator()->create_course()->id,
        ]);
        $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_question([
            'enrolid' => $other->id, 'label' => 'Secret question',
        ]);
        $this->login_as('editingteacher');

        $titles = array_values(array_map(static fn($column) => $column->get_title(), $this->create_report()->get_columns()));

        $this->assertNotContains('Secret question', $titles);
        $tail = array_slice($titles, -6);
        $this->assertSame(['Favourite colour', 'Comments', 'Size', 'Shirt', 'Colours', 'Country'], $tail);
    }

    public function test_the_report_has_no_rows_of_other_instances(): void {
        $this->create_event();
        $other = $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_instance([
            'courseid' => $this->getDataGenerator()->create_course()->id,
            'timestart' => self::START,
            'timeend' => self::START + HOURSECS,
        ]);
        $stranger = $this->getDataGenerator()->create_user(['firstname' => 'Zed']);
        registration_manager::register((int) $other->id, (int) $stranger->id, [], true);
        $this->login_as('editingteacher');

        $this->assertSame(['Alice', 'Bob', 'Carol', 'Dave'], $this->names($this->get_rows()));
    }

    public function test_status_filter(): void {
        $this->create_event();
        $this->login_as('editingteacher');

        $rows = $this->get_rows([
            'registration:status_operator' => select::EQUAL_TO,
            'registration:status_value' => event_status::REG_CANCELLED,
        ]);

        $this->assertSame(['Carol'], $this->names($rows));
    }

    public function test_source_filter(): void {
        $this->create_event();
        $this->login_as('editingteacher');

        $rows = $this->get_rows([
            'registration:source_operator' => select::EQUAL_TO,
            'registration:source_value' => registration_manager::SOURCE_MANAGER,
        ]);

        $this->assertSame(['Dave'], $this->names($rows));
    }

    public function test_attended_filter(): void {
        $this->create_event();
        $this->login_as('editingteacher');

        $rows = $this->get_rows(['registration:attended_operator' => boolean_select::CHECKED]);

        $this->assertSame(['Dave'], $this->names($rows));
    }

    public function test_registration_date_filter(): void {
        $this->create_event();
        $this->login_as('editingteacher');

        $rows = $this->get_rows([
            'registration:timeregistered_operator' => date::DATE_RANGE,
            'registration:timeregistered_from' => self::START + 1500,
            'registration:timeregistered_to' => self::START + 3500,
        ]);

        $this->assertSame(['Bob', 'Carol'], $this->names($rows));
    }

    public function test_name_and_email_search(): void {
        $this->create_event();
        $this->login_as('editingteacher');

        $byname = $this->get_rows(['user:fullname_operator' => text::CONTAINS, 'user:fullname_value' => 'Carol']);
        $byemail = $this->get_rows(['user:email_operator' => text::CONTAINS, 'user:email_value' => 'bob@']);

        $this->assertSame(['Carol'], $this->names($byname));
        $this->assertSame(['Bob'], $this->names($byemail));
    }

    public function test_report_is_downloadable(): void {
        $this->create_event();
        $this->login_as('editingteacher');

        $this->assertTrue($this->create_report()->can_be_downloaded());
    }

    public function test_viewers_without_the_capability_cannot_load_the_report(): void {
        $this->create_event();

        foreach (['student', null] as $role) {
            if ($role) {
                $this->login_as($role);
            } else {
                $this->setUser($this->getDataGenerator()->create_user());
            }
            try {
                $this->create_report();
                $this->fail('Expected an exception');
            } catch (report_access_exception $e) {
                $this->assertInstanceOf(report_access_exception::class, $e);
            }
        }
    }

    public function test_non_editing_teacher_sees_the_report_without_actions(): void {
        $this->create_event();
        $this->login_as('teacher');

        $report = $this->create_report();

        $this->assertFalse($report->has_actions());
        $this->assertSame(['Alice', 'Bob', 'Carol', 'Dave'], $this->names($this->get_rows()));
    }

    public function test_manager_role_sees_the_actions(): void {
        $this->create_event();
        $this->login_as('editingteacher');

        $this->assertCount(5, $this->create_report()->get_actions());
    }

    public function test_the_instance_must_belong_to_the_course_of_the_report(): void {
        $this->create_event();
        $other = $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_instance([
            'courseid' => $this->getDataGenerator()->create_course()->id,
        ]);
        $this->login_as('editingteacher');

        $this->expectException(report_access_exception::class);
        $this->create_report($other, \context_course::instance($this->instance->courseid));
    }

    public function test_an_unknown_instance_is_refused(): void {
        $this->create_event();
        $this->login_as('editingteacher');

        $this->expectException(report_access_exception::class);
        $this->create_report((object) ['id' => 999999, 'courseid' => $this->instance->courseid]);
    }
}
