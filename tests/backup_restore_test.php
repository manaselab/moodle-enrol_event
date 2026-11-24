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

namespace enrol_event;

use backup;
use backup_controller;
use restore_controller;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/enrol/event/lib.php');

/**
 * Tests for the backup and restore of event registration instances.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_enrol_event_plugin
 * @covers     \restore_enrol_event_plugin
 * @covers     \enrol_event_plugin::restore_instance
 */
final class backup_restore_test extends \advanced_testcase {
    /** @var int Start of the test event. */
    private const START = 2000000000;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        \core\plugininfo\enrol::enable_plugin('event', 1);
        $this->setAdminUser();
    }

    /**
     * Returns the generator of the plugin.
     *
     * @return \enrol_event_generator
     */
    private function generator(): \enrol_event_generator {
        return $this->getDataGenerator()->get_plugin_generator('enrol_event');
    }

    /**
     * Creates a course with a fully configured instance, questions, files and registrations.
     *
     * @return array [course, instance, questions, registrations, users]
     */
    private function create_source(): array {
        global $DB;

        $dg = $this->getDataGenerator();
        $course = $dg->create_course();
        $instance = $this->generator()->create_instance([
            'courseid' => $course->id,
            'name' => 'Spring meetup',
            'timestart' => self::START,
            'timeend' => self::START + 2 * HOURSECS,
            'timezone' => 'Asia/Tokyo',
            'modality' => \enrol_event_plugin::MODALITY_HYBRID,
            'location' => 'Room 4',
            'meetingurl' => 'https://example.com/meet',
            'summary' => 'Short summary',
            'description_editor' => ['text' => '<p>Agenda</p>', 'format' => FORMAT_HTML, 'itemid' => 0],
            'privacynotice_editor' => ['text' => '<p>Privacy</p>', 'format' => FORMAT_HTML, 'itemid' => 0],
            'visibility' => \enrol_event_plugin::VISIBILITY_LOGGEDIN,
            'maxplaces' => 5,
            'waitlist' => 1,
            'emailsubject' => 'Hello {firstname}',
            'emailbody_editor' => ['text' => '<p>{eventname}</p>', 'format' => FORMAT_HTML, 'itemid' => 0],
            'reminderhours' => 12,
            'sitecalendar' => 1,
            'slug' => 'spring-meetup',
        ]);

        $context = \context_course::instance($course->id);
        $fs = get_file_storage();
        foreach (['banner', 'description', 'privacynotice'] as $filearea) {
            $fs->create_file_from_string([
                'contextid' => $context->id,
                'component' => 'enrol_event',
                'filearea' => $filearea,
                'itemid' => $instance->id,
                'filepath' => '/',
                'filename' => $filearea . '.txt',
            ], 'content of ' . $filearea);
        }

        $q1 = $this->generator()->create_question([
            'enrolid' => $instance->id, 'qtype' => 'text', 'label' => 'Your company', 'required' => 1,
        ]);
        $q2 = $this->generator()->create_question([
            'enrolid' => $instance->id, 'qtype' => 'radio', 'label' => 'Lunch', 'options' => "Meat\nVeggie",
        ]);

        $users = [
            'registered' => $dg->create_user(),
            'waiting' => $dg->create_user(),
            'gone' => $dg->create_user(),
        ];
        $regs = [
            'registered' => $this->generator()->create_registration([
                'enrolid' => $instance->id, 'userid' => $users['registered']->id, 'status' => 0, 'timereminded' => 1234,
            ]),
            'waiting' => $this->generator()->create_registration([
                'enrolid' => $instance->id, 'userid' => $users['waiting']->id, 'status' => 1,
            ]),
            'gone' => $this->generator()->create_registration([
                'enrolid' => $instance->id, 'userid' => $users['gone']->id, 'status' => 0,
            ]),
        ];
        enrol_get_plugin('event')->enrol_user($instance, $users['registered']->id, $instance->roleid);
        enrol_get_plugin('event')->enrol_user($instance, $users['gone']->id, $instance->roleid);
        foreach ($regs as $reg) {
            $DB->insert_record('enrol_event_answer', ['regid' => $reg->id, 'questionid' => $q1->id, 'value' => 'Acme']);
            $DB->insert_record('enrol_event_answer', ['regid' => $reg->id, 'questionid' => $q2->id, 'value' => 'Veggie']);
        }

        return [$course, $instance, [$q1, $q2], $regs, $users];
    }

    /**
     * Backs a course up.
     *
     * @param int $courseid
     * @param bool $users whether the user data is included
     * @return string path of the backup file
     */
    private function backup(int $courseid, bool $users): string {
        global $CFG, $USER;

        $CFG->backup_file_logger_level = backup::LOG_NONE;
        $bc = new backup_controller(
            backup::TYPE_1COURSE,
            $courseid,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value($users);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $bc->destroy();

        $path = make_request_directory() . '/backup.mbz';
        $file->copy_content_to($path);
        $file->delete();

        return $path;
    }

    /**
     * Unzips a backup file, a restore consumes its directory.
     *
     * @param string $path
     * @return string name of the directory with the unzipped backup
     */
    private function unzip(string $path): string {
        global $CFG;

        $dir = 'enrol_event_' . uniqid();
        get_file_packer('application/vnd.moodle.backup')->extract_to_pathname($path, $CFG->tempdir . '/backup/' . $dir);

        return $dir;
    }

    /**
     * Restores an unzipped backup.
     *
     * @param string $dir directory with the unzipped backup
     * @param int $courseid target course
     * @param int $target backup::TARGET_xxx
     * @return void
     */
    private function restore(string $dir, int $courseid, int $target = backup::TARGET_NEW_COURSE): void {
        global $CFG, $USER;

        $CFG->backup_file_logger_level = backup::LOG_NONE;
        $rc = new restore_controller(
            $dir,
            $courseid,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id,
            $target
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->get_plan()->get_setting('enrolments')->set_value(backup::ENROL_ALWAYS);
        $rc->execute_plan();
        $rc->destroy();
    }

    /**
     * Creates an empty course to restore into.
     *
     * @return \stdClass
     */
    private function create_target(): \stdClass {
        return $this->getDataGenerator()->create_course();
    }

    /**
     * Returns the registrations of an instance indexed by user id.
     *
     * @param int $enrolid
     * @return \stdClass[]
     */
    private function registrations_by_user(int $enrolid): array {
        global $DB;
        return array_column($DB->get_records('enrol_event_reg', ['enrolid' => $enrolid]), null, 'userid');
    }

    /**
     * Returns the event instance of a course.
     *
     * @param int $courseid
     * @return \stdClass
     */
    private function get_instance(int $courseid): \stdClass {
        global $DB;
        return $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'event'], '*', MUST_EXIST);
    }

    /**
     * Restores the backup of a source course into a new course and returns the new course id.
     *
     * @param string $path backup file
     * @return int
     */
    private function restore_new_course(string $path): int {
        global $DB;

        $categoryid = $DB->get_field('course_categories', 'id', [], IGNORE_MULTIPLE);
        $courseid = \restore_dbops::create_new_course('Restored', 'RESTORED' . uniqid(), $categoryid);
        $this->restore($this->unzip($path), $courseid, backup::TARGET_NEW_COURSE);
        return $courseid;
    }

    /**
     * The settings, questions and files are restored, with and without user data.
     *
     * @dataProvider userdata_provider
     * @param bool $users
     */
    public function test_round_trip_settings_questions_and_files(bool $users): void {
        global $DB;

        [$course, $instance, $questions] = $this->create_source();
        $row = $DB->get_record('enrol_event', ['enrolid' => $instance->id], '*', MUST_EXIST);
        $zip = $this->backup($course->id, $users);
        $newid = $this->restore_new_course($zip);

        $newinstance = $this->get_instance($newid);
        $this->assertNotEquals($instance->id, $newinstance->id);
        $this->assertEquals($instance->roleid, $newinstance->roleid);
        $this->assertEquals('Spring meetup', $newinstance->name);
        $this->assertEquals(ENROL_INSTANCE_ENABLED, $newinstance->status);

        $new = $DB->get_record('enrol_event', ['enrolid' => $newinstance->id], '*', MUST_EXIST);
        $this->assertEquals($newid, $new->courseid);
        foreach (
            [
                'timestart', 'timeend', 'timezone', 'modality', 'location', 'meetingurl', 'summary', 'description',
                'descriptionformat', 'visibility', 'maxplaces', 'waitlist', 'privacynotice', 'privacynoticeformat',
                'emailsubject', 'emailbody', 'emailbodyformat', 'reminderhours', 'sitecalendar',
            ] as $field
        ) {
            $this->assertEquals($row->$field, $new->$field, $field);
        }
        $this->assertSame('Asia/Tokyo', $new->timezone);

        $newquestions = array_values($DB->get_records('enrol_event_question', ['enrolid' => $newinstance->id], 'sortorder, id'));
        $this->assertCount(2, $newquestions);
        $this->assertSame('Your company', $newquestions[0]->label);
        $this->assertEquals(1, $newquestions[0]->required);
        $this->assertSame('radio', $newquestions[1]->qtype);
        $this->assertSame("Meat\nVeggie", $newquestions[1]->options);
        $this->assertNotEquals($questions[0]->id, $newquestions[0]->id);

        $context = \context_course::instance($newid);
        $fs = get_file_storage();
        foreach (['banner', 'description', 'privacynotice'] as $filearea) {
            $file = $fs->get_file($context->id, 'enrol_event', $filearea, $newinstance->id, '/', $filearea . '.txt');
            $this->assertNotFalse($file, $filearea);
            $this->assertSame('content of ' . $filearea, $file->get_content());
            $this->assertFalse($fs->get_file($context->id, 'enrol_event', $filearea, $instance->id, '/', $filearea . '.txt'));
        }

        if (!$users) {
            $this->assertSame(0, $DB->count_records('enrol_event_reg', ['enrolid' => $newinstance->id]));
            $this->assertSame(0, $DB->count_records_select(
                'enrol_event_answer',
                'questionid IN (SELECT id FROM {enrol_event_question} WHERE enrolid = ?)',
                [$newinstance->id]
            ));
        }
    }

    /**
     * Provides the user data flag.
     *
     * @return array
     */
    public static function userdata_provider(): array {
        return ['with user data' => [true], 'without user data' => [false]];
    }

    /**
     * Registrations and answers are restored with user data, mapped to the restored questions.
     */
    public function test_registrations_and_answers_are_mapped(): void {
        global $DB;

        [$course, $instance, , $regs, $users] = $this->create_source();
        $zip = $this->backup($course->id, true);
        $newid = $this->restore_new_course($zip);
        $newinstance = $this->get_instance($newid);

        $newregs = $this->registrations_by_user($newinstance->id);
        $this->assertCount(3, $newregs);
        $this->assertEquals(0, $newregs[$users['registered']->id]->status);
        $this->assertEquals(1, $newregs[$users['waiting']->id]->status);
        $this->assertEquals(1234, $newregs[$users['registered']->id]->timereminded);
        $this->assertNotEquals($regs['registered']->id, $newregs[$users['registered']->id]->id);

        $questionids = $DB->get_fieldset_select('enrol_event_question', 'id', 'enrolid = ?', [$newinstance->id]);
        $answers = $DB->get_records('enrol_event_answer', ['regid' => $newregs[$users['registered']->id]->id], 'questionid');
        $this->assertCount(2, $answers);
        foreach ($answers as $answer) {
            $this->assertContains((int) $answer->questionid, array_map('intval', $questionids));
        }
        $this->assertSame(['Acme', 'Veggie'], array_values(array_map(fn($a) => $a->value, $answers)));

        // The original rows are untouched.
        $this->assertSame(3, $DB->count_records('enrol_event_reg', ['enrolid' => $instance->id]));
        $this->assertSame(6, $DB->count_records_select(
            'enrol_event_answer',
            'regid IN (SELECT id FROM {enrol_event_reg} WHERE enrolid = ?)',
            [$instance->id]
        ));
        $this->assertTrue(is_enrolled(\context_course::instance($newid), $users['registered']));
    }

    /**
     * The registrations of users that cannot be mapped are dropped, with their answers.
     */
    public function test_registration_of_missing_user_is_dropped(): void {
        global $DB;

        [$course, , , , $users] = $this->create_source();
        $zip = $this->backup($course->id, true);
        delete_user($users['gone']);
        $newid = $this->restore_new_course($zip);
        $newinstance = $this->get_instance($newid);

        $newregs = $this->registrations_by_user($newinstance->id);
        $this->assertCount(2, $newregs);
        $this->assertArrayNotHasKey($users['gone']->id, $newregs);
        $this->assertSame(4, $DB->count_records_select(
            'enrol_event_answer',
            'regid IN (SELECT id FROM {enrol_event_reg} WHERE enrolid = ?)',
            [$newinstance->id]
        ));
    }

    /**
     * A slug that another instance owns is cleared to null, a free one is kept.
     */
    public function test_slug_collision_is_cleared(): void {
        global $DB;

        [$course, $instance] = $this->create_source();
        $zip = $this->backup($course->id, false);

        $newid = $this->restore_new_course($zip);
        $newinstance = $this->get_instance($newid);
        $this->assertNull($DB->get_field('enrol_event', 'slug', ['enrolid' => $newinstance->id]));
        $this->assertSame('spring-meetup', $DB->get_field('enrol_event', 'slug', ['enrolid' => $instance->id]));

        enrol_get_plugin('event')->delete_instance($instance);
        $otherid = $this->restore_new_course($zip);
        $this->assertSame('spring-meetup', $DB->get_field('enrol_event', 'slug', ['enrolid' => $this->get_instance($otherid)->id]));
    }

    /**
     * New calendar events are created and their ids stored, the ones of the source are not reused.
     */
    public function test_calendar_events_are_recreated(): void {
        global $DB;

        [$course, $instance] = $this->create_source();
        $original = $DB->get_record('enrol_event', ['enrolid' => $instance->id], '*', MUST_EXIST);
        $this->assertNotEmpty($original->calendareventid);
        $zip = $this->backup($course->id, false);
        $newid = $this->restore_new_course($zip);
        $newinstance = $this->get_instance($newid);

        $new = $DB->get_record('enrol_event', ['enrolid' => $newinstance->id], '*', MUST_EXIST);
        $this->assertNotEmpty($new->calendareventid);
        $this->assertNotEmpty($new->sitecalendareventid);
        $this->assertNotEquals($original->calendareventid, $new->calendareventid);
        $this->assertNotEquals($original->sitecalendareventid, $new->sitecalendareventid);

        $event = $DB->get_record('event', ['id' => $new->calendareventid], '*', MUST_EXIST);
        $this->assertEquals($newid, $event->courseid);
        $this->assertSame('enrol_event', $event->component);
        $this->assertEquals($newinstance->id, $event->instance);
        $this->assertEquals(self::START, $event->timestart);
        $this->assertEquals(2 * HOURSECS, $event->timeduration);
        $site = $DB->get_record('event', ['id' => $new->sitecalendareventid], '*', MUST_EXIST);
        $this->assertEquals(SITEID, $site->courseid);
        $this->assertSame(1, $DB->count_records('event', ['id' => $original->calendareventid]));
    }

    /**
     * A disabled instance is restored disabled and has no calendar events.
     */
    public function test_disabled_instance_stays_disabled(): void {
        global $DB;

        [$course, $instance] = $this->create_source();
        enrol_get_plugin('event')->update_status($instance, ENROL_INSTANCE_DISABLED);
        $zip = $this->backup($course->id, false);
        $newid = $this->restore_new_course($zip);

        $newinstance = $this->get_instance($newid);
        $this->assertEquals(ENROL_INSTANCE_DISABLED, $newinstance->status);
        $new = $DB->get_record('enrol_event', ['enrolid' => $newinstance->id], '*', MUST_EXIST);
        $this->assertNull($new->calendareventid);
        $this->assertNull($new->sitecalendareventid);
    }

    /**
     * Restoring into another existing course adds the instance.
     */
    public function test_restore_into_existing_course_without_instance(): void {
        global $DB;

        [$course, $instance] = $this->create_source();
        $zip = $this->backup($course->id, true);
        $target = $this->create_target();
        $this->restore($this->unzip($zip), $target->id, backup::TARGET_EXISTING_ADDING);

        $newinstance = $this->get_instance($target->id);
        $this->assertNotEquals($instance->id, $newinstance->id);
        $this->assertSame(2, $DB->count_records('enrol_event_question', ['enrolid' => $newinstance->id]));
        $this->assertSame(3, $DB->count_records('enrol_event_reg', ['enrolid' => $newinstance->id]));
    }

    /**
     * A course that has an instance already keeps one instance and its own data.
     *
     * @dataProvider existing_targets_provider
     * @param int $target
     */
    public function test_existing_instance_is_not_duplicated(int $target): void {
        global $DB;

        [$course] = $this->create_source();
        $zip = $this->backup($course->id, true);

        $targetcourse = $this->create_target();
        $existing = $this->generator()->create_instance([
            'courseid' => $targetcourse->id,
            'slug' => 'existing',
            'maxplaces' => 7,
            'timestart' => self::START,
            'timeend' => self::START + HOURSECS,
        ]);
        $this->generator()->create_question(['enrolid' => $existing->id, 'label' => 'Kept question']);

        $this->restore($this->unzip($zip), $targetcourse->id, $target);

        $this->assertSame(1, $DB->count_records('enrol', ['courseid' => $targetcourse->id, 'enrol' => 'event']));
        $instance = $this->get_instance($targetcourse->id);
        $this->assertSame(1, $DB->count_records('enrol_event', ['courseid' => $targetcourse->id]));
        $row = $DB->get_record('enrol_event', ['enrolid' => $instance->id], '*', MUST_EXIST);
        if ($target === backup::TARGET_EXISTING_ADDING) {
            $this->assertEquals($existing->id, $instance->id);
            $this->assertSame('existing', $row->slug);
            $this->assertEquals(7, $row->maxplaces);
            $this->assertSame(['Kept question'], array_values($DB->get_fieldset_select(
                'enrol_event_question',
                'label',
                'enrolid = ?',
                [$instance->id]
            )));
            $this->assertSame(0, $DB->count_records('enrol_event_reg', ['enrolid' => $instance->id]));
        } else {
            // Deleting the course content removes the old instance, the restored one takes its place.
            $this->assertSame(2, $DB->count_records('enrol_event_question', ['enrolid' => $instance->id]));
        }
    }

    /**
     * Provides the targets of a restore into a course with an instance.
     *
     * @return array
     */
    public static function existing_targets_provider(): array {
        return [
            'merge' => [backup::TARGET_EXISTING_ADDING],
            'delete content' => [backup::TARGET_EXISTING_DELETING],
        ];
    }

    /**
     * An old backup that lacks the optional columns restores with the defaults.
     */
    public function test_backup_without_optional_columns(): void {
        global $CFG, $DB;

        [$course] = $this->create_source();
        $zip = $this->backup($course->id, false);

        $unzipped = $this->unzip($zip);
        $file = $CFG->tempdir . '/backup/' . $unzipped . '/course/enrolments.xml';
        $xml = file_get_contents($file);
        foreach (['reminderhours', 'sitecalendar', 'waitlist', 'visibility', 'timezone', 'slug', 'emailbodyformat'] as $tag) {
            $xml = preg_replace('~<' . $tag . '>.*?</' . $tag . '>\s*~s', '', $xml);
        }
        file_put_contents($file, $xml);

        $categoryid = $DB->get_field('course_categories', 'id', [], IGNORE_MULTIPLE);
        $newid = \restore_dbops::create_new_course('Old', 'OLD' . uniqid(), $categoryid);
        $this->restore($unzipped, $newid);
        $new = $DB->get_record('enrol_event', ['enrolid' => $this->get_instance($newid)->id], '*', MUST_EXIST);
        $this->assertEquals(0, $new->reminderhours);
        $this->assertEquals(0, $new->sitecalendar);
        $this->assertEquals(0, $new->waitlist);
        $this->assertEquals(\enrol_event_plugin::VISIBILITY_PUBLIC, $new->visibility);
        $this->assertSame('99', $new->timezone);
        $this->assertNull($new->slug);
        $this->assertEquals(FORMAT_HTML, $new->emailbodyformat);
        $this->assertEquals(self::START, $new->timestart);
    }

    /**
     * Restoring sends no message and fires no registration event, and reminders stay as they were.
     */
    public function test_restore_sends_no_notifications(): void {
        global $DB;

        [$course, , , , $users] = $this->create_source();
        $zip = $this->backup($course->id, true);

        $messages = $this->redirectMessages();
        $events = $this->redirectEvents();
        $newid = $this->restore_new_course($zip);
        $like = $DB->sql_like('classname', ':name');
        $this->assertSame(0, $DB->count_records_select('task_adhoc', $like, ['name' => '%enrol_event%']));

        $this->assertCount(0, $messages->get_messages());
        foreach ($events->get_events() as $event) {
            $this->assertStringStartsNotWith('\\enrol_event\\event\\registration_', '\\' . ltrim($event::class, '\\'));
        }
        $newinstance = $this->get_instance($newid);
        $reg = $DB->get_record('enrol_event_reg', ['enrolid' => $newinstance->id, 'userid' => $users['registered']->id]);
        $this->assertEquals(1234, $reg->timereminded);
    }
}
