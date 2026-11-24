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

use enrol_event\local\cleanup;

/**
 * Tests for the instance storage and validation of the event registration plugin.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \enrol_event_plugin
 */
final class lib_test extends \advanced_testcase {
    /**
     * Returns the generator of the plugin.
     *
     * @return \enrol_event_generator
     */
    private function generator(): \enrol_event_generator {
        return $this->getDataGenerator()->get_plugin_generator('enrol_event');
    }

    /**
     * Returns valid form data for the validation tests.
     *
     * @return array
     */
    private function valid_form_data(): array {
        $start = time() + DAYSECS;
        return [
            'timestart' => $start,
            'timeend' => $start + HOURSECS,
            'enrolstartdate' => 0,
            'enrolenddate' => 0,
            'timezone' => '99',
            'modality' => 0,
            'meetingurl' => '',
            'slug' => '',
            'maxplaces' => 0,
            'reminderhours' => 24,
            'emailsubject' => 'Hello {firstname}',
            'emailbody_editor' => ['text' => '<p>{eventname} on {eventdate}</p>', 'format' => FORMAT_HTML, 'itemid' => 0],
        ];
    }

    /**
     * Creates a file in a new draft area of the current user.
     *
     * @param string $filename
     * @param string $content
     * @return int draft item id
     */
    private function create_draft_file(string $filename, string $content): int {
        global $USER;

        $itemid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $itemid,
            'filepath' => '/',
            'filename' => $filename,
        ], $content);
        return $itemid;
    }

    /**
     * Adds a question, a registration, an answer and files to an instance.
     *
     * @param \stdClass $enrol
     * @param int $userid
     * @return void
     */
    private function add_instance_data(\stdClass $enrol, int $userid): void {
        global $DB;

        $now = time();
        $context = \context_course::instance($enrol->courseid);
        $question = $DB->insert_record('enrol_event_question', [
            'enrolid' => $enrol->id, 'qtype' => 'text', 'label' => 'Q', 'required' => 0, 'sortorder' => 1,
            'timecreated' => $now, 'timemodified' => $now,
        ]);
        $reg = $DB->insert_record('enrol_event_reg', [
            'enrolid' => $enrol->id, 'userid' => $userid, 'status' => 0, 'source' => 0, 'timeconsented' => $now,
            'attended' => 0, 'timeregistered' => $now, 'timecancelled' => 0, 'timereminded' => 0,
            'timecreated' => $now, 'timemodified' => $now,
        ]);
        $DB->insert_record('enrol_event_answer', ['regid' => $reg, 'questionid' => $question, 'value' => 'A']);

        $fs = get_file_storage();
        foreach (['banner', 'description', 'privacynotice'] as $filearea) {
            $fs->create_file_from_string([
                'contextid' => $context->id, 'component' => 'enrol_event', 'filearea' => $filearea,
                'itemid' => $enrol->id, 'filepath' => '/', 'filename' => 'f.txt',
            ], 'x');
        }
        $this->assertEquals(3, $DB->count_records_select('files', 'component = ? AND itemid = ? AND filename <> ?', ['enrol_event', $enrol->id, '.']));
    }

    /**
     * Asserts that nothing of an instance is left.
     *
     * @param int $enrolid
     * @return void
     */
    private function assert_instance_data_gone(int $enrolid): void {
        global $DB;

        $this->assertFalse($DB->record_exists('enrol', ['id' => $enrolid]));
        $this->assertFalse($DB->record_exists('enrol_event', ['enrolid' => $enrolid]));
        $this->assertFalse($DB->record_exists('enrol_event_question', ['enrolid' => $enrolid]));
        $this->assertFalse($DB->record_exists('enrol_event_reg', ['enrolid' => $enrolid]));
        $this->assertEquals(0, $DB->count_records('enrol_event_answer'));
        $this->assertEquals(0, $DB->count_records_select(
            'files',
            'component = ? AND itemid = ? AND filename <> ?',
            ['enrol_event', $enrolid, '.']
        ));
    }

    /**
     * Returns an unsaved instance as the add form receives it.
     *
     * @param \stdClass $course
     * @return \stdClass
     */
    private function new_instance(\stdClass $course): \stdClass {
        $instance = (object) enrol_get_plugin('event')->get_instance_defaults();
        $instance->id = null;
        $instance->courseid = $course->id;
        return $instance;
    }

    /**
     * Splits a date and time into the values of a date selector.
     *
     * @param string $datetime
     * @return array
     */
    private static function wall(string $datetime): array {
        $dt = new \DateTimeImmutable($datetime);
        return [
            'day' => (int) $dt->format('j'),
            'month' => (int) $dt->format('n'),
            'year' => (int) $dt->format('Y'),
            'hour' => (int) $dt->format('G'),
            'minute' => (int) $dt->format('i'),
        ];
    }

    /**
     * Submits the instance form as a user would and returns the processed data.
     *
     * @param \stdClass $instance instance as the form receives it
     * @param array $data submitted values, merged over a valid submission
     * @return \stdClass|null null when the form rejects the data
     */
    private function submit_instance_form(\stdClass $instance, array $data): ?\stdClass {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/enrol/editinstance_form.php');

        $submission = $data + [
            'id' => (int) $instance->id,
            'courseid' => $instance->courseid,
            'type' => 'event',
            'name' => '',
            'status' => ENROL_INSTANCE_ENABLED,
            'roleid' => $DB->get_field('role', 'id', ['shortname' => 'student']),
            'visibility' => 0,
            'slug' => '',
            'modality' => 0,
            'location' => '',
            'meetingurl' => '',
            'summary' => '',
            'maxplaces' => 0,
            'waitlist' => 0,
            'reminderhours' => 0,
            'sitecalendar' => 1,
            'emailsubject' => 'Hi {firstname}',
            'banner_filemanager' => file_get_unused_draft_itemid(),
            'description_editor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid()],
            'privacynotice_editor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid()],
            'emailbody_editor' => ['text' => '<p>{eventname}</p>', 'format' => FORMAT_HTML, 'itemid' => 0],
        ];
        \enrol_instance_edit_form::mock_submit($submission);
        return $this->build_instance_form($instance)->get_data();
    }

    /**
     * Builds the instance form.
     *
     * @param \stdClass $instance
     * @return \enrol_instance_edit_form
     */
    private function build_instance_form(\stdClass $instance): \enrol_instance_edit_form {
        global $CFG, $PAGE;
        require_once($CFG->dirroot . '/enrol/editinstance_form.php');

        $PAGE->set_url('/enrol/editinstance.php');
        $context = \context_course::instance($instance->courseid);
        return new \enrol_instance_edit_form(null, [
            $instance, enrol_get_plugin('event'), $context, 'event', '/enrol/instances.php',
        ]);
    }

    /**
     * Returns the values shown by a date selector of an unsubmitted form.
     *
     * @param \stdClass $instance
     * @param string $element timestart or timeend
     * @return int[] day, month, year, hour and minute
     */
    private function displayed_time(\stdClass $instance, string $element): array {
        $_POST = [];
        $form = $this->build_instance_form($instance);
        $mform = (new \ReflectionProperty(\moodleform::class, '_form'))->getValue($form);
        $value = $mform->getElement($element)->getValue();
        return array_map(fn($v) => (int) (is_array($v) ? reset($v) : $v), array_intersect_key(
            $value,
            array_flip(['day', 'month', 'year', 'hour', 'minute'])
        ));
    }

    public function test_add_instance_persists_settings(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        $start = time() + DAYSECS;
        $enrol = $this->generator()->create_instance([
            'courseid' => $course->id,
            'name' => 'Spring meetup',
            'roleid' => $roleid,
            'enrolstartdate' => $start - DAYSECS,
            'enrolenddate' => $start - HOURSECS,
            'timestart' => $start,
            'timeend' => $start + 2 * HOURSECS,
            'timezone' => 'Europe/Madrid',
            'modality' => 2,
            'location' => 'Room 1',
            'meetingurl' => 'https://example.com/meet',
            'summary' => 'Short summary',
            'maxplaces' => 30,
            'waitlist' => 1,
            'slug' => 'spring-meetup',
        ]);

        $this->assertEquals('event', $enrol->enrol);
        $this->assertEquals('Spring meetup', $enrol->name);
        $this->assertEquals($roleid, $enrol->roleid);
        $this->assertEquals($start - DAYSECS, $enrol->enrolstartdate);
        $this->assertEquals($start - HOURSECS, $enrol->enrolenddate);

        $row = $DB->get_record('enrol_event', ['enrolid' => $enrol->id], '*', MUST_EXIST);
        $this->assertEquals($course->id, $row->courseid);
        $this->assertEquals($start, $row->timestart);
        $this->assertEquals($start + 2 * HOURSECS, $row->timeend);
        $this->assertEquals('Europe/Madrid', $row->timezone);
        $this->assertEquals(2, $row->modality);
        $this->assertEquals('Room 1', $row->location);
        $this->assertEquals('https://example.com/meet', $row->meetingurl);
        $this->assertEquals('Short summary', $row->summary);
        $this->assertEquals(30, $row->maxplaces);
        $this->assertEquals(1, $row->waitlist);
        $this->assertEquals('spring-meetup', $row->slug);
        $this->assertEquals(get_admin()->id, $row->usermodified);
    }

    public function test_add_instance_defaults(): void {
        global $DB;
        $this->resetAfterTest();
        enrol_get_plugin('event')->set_config('reminderhours', 12);

        $public = $this->getDataGenerator()->create_course();
        $private = $this->getDataGenerator()->create_course();
        $a = $this->generator()->create_instance(['courseid' => $public->id]);
        $b = $this->generator()->create_instance(['courseid' => $private->id, 'visibility' => 1]);

        $rowa = $DB->get_record('enrol_event', ['enrolid' => $a->id], '*', MUST_EXIST);
        $this->assertEquals(0, $rowa->visibility);
        $this->assertEquals(1, $rowa->sitecalendar);
        $this->assertEquals(12, $rowa->reminderhours);
        $this->assertEquals(0, $rowa->maxplaces);
        $this->assertEquals(0, $rowa->waitlist);
        $this->assertEquals(\core_date::get_user_timezone(), $rowa->timezone);
        $this->assertNotEquals('99', $rowa->timezone);
        $this->assertNull($rowa->description);
        $this->assertEquals(ENROL_INSTANCE_ENABLED, $a->status);

        $rowb = $DB->get_record('enrol_event', ['enrolid' => $b->id], '*', MUST_EXIST);
        $this->assertEquals(0, $rowb->sitecalendar);
    }

    public function test_explicit_sitecalendar_is_respected(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $enrol = $this->generator()->create_instance(['courseid' => $course->id, 'sitecalendar' => 0]);
        $this->assertEquals(0, $DB->get_field('enrol_event', 'sitecalendar', ['enrolid' => $enrol->id]));
    }

    public function test_instance_defaults_for_the_form(): void {
        $this->resetAfterTest();

        $defaults = enrol_get_plugin('event')->get_instance_defaults();
        $this->assertEquals(1, $defaults['sitecalendar']);
        $this->assertEquals(\enrol_event_plugin::VISIBILITY_PUBLIC, $defaults['visibility']);
        $this->assertGreaterThan(time(), $defaults['timestart']);
        $this->assertGreaterThan($defaults['timestart'], $defaults['timeend']);
        $this->assertNull($defaults['slug']);
    }

    public function test_only_one_instance_per_course(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $plugin = enrol_get_plugin('event');

        $this->assertTrue($plugin->can_add_instance($course->id));
        $this->generator()->create_instance(['courseid' => $course->id]);
        $this->assertFalse($plugin->can_add_instance($course->id));

        try {
            $plugin->add_instance($course, ['timestart' => time(), 'timeend' => time() + HOURSECS]);
            $this->fail('A second instance in the same course must be rejected.');
        } catch (\moodle_exception $e) {
            $this->assertEquals('oneinstancepercourse', $e->errorcode);
        }
        $this->assertEquals(1, $DB->count_records('enrol', ['courseid' => $course->id, 'enrol' => 'event']));
        $this->assertEquals(1, $DB->count_records('enrol_event', ['courseid' => $course->id]));

        $this->generator()->create_instance(['courseid' => $other->id]);
        $this->assertEquals(2, $DB->count_records('enrol_event'));
    }

    public function test_missing_slug_is_stored_as_null(): void {
        global $DB;
        $this->resetAfterTest();

        $ids = [];
        foreach ([null, '', '   '] as $slug) {
            $course = $this->getDataGenerator()->create_course();
            $record = ['courseid' => $course->id];
            if ($slug !== null) {
                $record['slug'] = $slug;
            }
            $ids[] = $this->generator()->create_instance($record)->id;
        }

        foreach ($ids as $id) {
            $this->assertNull($DB->get_field('enrol_event', 'slug', ['enrolid' => $id]));
        }
        $this->assertEquals(3, $DB->count_records_select('enrol_event', 'slug IS NULL'));
    }

    public function test_slug_must_be_valid_and_unique(): void {
        $this->resetAfterTest();

        $course1 = $this->getDataGenerator()->create_course();
        $course2 = $this->getDataGenerator()->create_course();
        $this->generator()->create_instance(['courseid' => $course1->id, 'slug' => 'my-event']);

        try {
            $this->generator()->create_instance(['courseid' => $course2->id, 'slug' => 'my-event']);
            $this->fail('Duplicate slug must be rejected.');
        } catch (\moodle_exception $e) {
            $this->assertEquals('slugtaken', $e->errorcode);
        }

        foreach (['ab', 'UPPER', 'with space', 'under_score', str_repeat('a', 101)] as $slug) {
            try {
                $this->generator()->create_instance(['courseid' => $course2->id, 'slug' => $slug]);
                $this->fail("Slug '$slug' must be rejected.");
            } catch (\moodle_exception $e) {
                $this->assertEquals('invalidslug', $e->errorcode);
            }
        }
        $this->assertDebuggingNotCalled();
    }

    public function test_update_instance(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $enrol = $this->generator()->create_instance(['courseid' => $course->id, 'slug' => 'first-slug', 'name' => 'Old']);
        $plugin = enrol_get_plugin('event');

        $data = (object) [
            'name' => 'New',
            'status' => ENROL_INSTANCE_DISABLED,
            'timestart' => 2000000000,
            'timeend' => 2000003600,
            'slug' => 'second-slug',
            'maxplaces' => 5,
            'visibility' => 1,
            'enrolstartdate' => 0,
            'enrolenddate' => 1999990000,
        ];
        $this->assertTrue($plugin->update_instance($enrol, $data));

        $enrol = $DB->get_record('enrol', ['id' => $enrol->id], '*', MUST_EXIST);
        $this->assertEquals('New', $enrol->name);
        $this->assertEquals(ENROL_INSTANCE_DISABLED, $enrol->status);
        $this->assertEquals(1999990000, $enrol->enrolenddate);

        $row = $DB->get_record('enrol_event', ['enrolid' => $enrol->id], '*', MUST_EXIST);
        $this->assertEquals(2000000000, $row->timestart);
        $this->assertEquals('second-slug', $row->slug);
        $this->assertEquals(5, $row->maxplaces);
        $this->assertEquals(1, $row->visibility);
        $this->assertEquals(1, $DB->count_records('enrol_event', ['enrolid' => $enrol->id]));

        $plugin->update_instance($enrol, (object) ['slug' => '']);
        $this->assertNull($DB->get_field('enrol_event', 'slug', ['enrolid' => $enrol->id]));
        $this->assertEquals(5, $DB->get_field('enrol_event', 'maxplaces', ['enrolid' => $enrol->id]));
    }

    public function test_update_keeps_own_slug(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $enrol = $this->generator()->create_instance(['courseid' => $course->id, 'slug' => 'same-slug']);
        $this->assertTrue(enrol_get_plugin('event')->update_instance($enrol, (object) ['slug' => 'same-slug']));
    }

    public function test_editors_and_banner_are_saved(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $fs = get_file_storage();

        $enrol = $this->create_instance_with_files($course);

        $row = $DB->get_record('enrol_event', ['enrolid' => $enrol->id], '*', MUST_EXIST);
        $this->assertStringContainsString('agenda.txt', $row->description);
        $this->assertEquals('<p>Notice</p>', $row->privacynotice);
        $this->assertEquals('<p>Body {firstname}</p>', $row->emailbody);
        $this->assertTrue($fs->file_exists($context->id, 'enrol_event', 'banner', $enrol->id, '/', 'banner.png'));
        $this->assertTrue($fs->file_exists($context->id, 'enrol_event', 'description', $enrol->id, '/', 'agenda.txt'));
    }

    /**
     * Creates an instance with a banner and a description with an attached file.
     *
     * @param \stdClass $course
     * @return \stdClass
     */
    private function create_instance_with_files(\stdClass $course): \stdClass {
        return $this->generator()->create_instance([
            'courseid' => $course->id,
            'banner_filemanager' => $this->create_draft_file('banner.png', 'banner'),
            'description_editor' => [
                'text' => '<p>Agenda <a href="@@PLUGINFILE@@/agenda.txt">file</a></p>',
                'format' => FORMAT_HTML,
                'itemid' => $this->create_draft_file('agenda.txt', 'agenda'),
            ],
            'privacynotice_editor' => ['text' => '<p>Notice</p>', 'format' => FORMAT_HTML, 'itemid' => 0],
            'emailbody_editor' => ['text' => '<p>Body {firstname}</p>', 'format' => FORMAT_HTML, 'itemid' => 0],
        ]);
    }

    public function test_update_instance_saves_editor_and_banner_changes(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $fs = get_file_storage();
        $enrol = $this->create_instance_with_files($course);

        enrol_get_plugin('event')->update_instance($enrol, (object) [
            'banner_filemanager' => $this->create_draft_file('banner2.png', 'banner2'),
            'description_editor' => [
                'text' => '<p><a href="@@PLUGINFILE@@/new.txt">new</a></p>',
                'format' => FORMAT_HTML,
                'itemid' => $this->create_draft_file('new.txt', 'new'),
            ],
            'privacynotice_editor' => ['text' => '<p>Changed</p>', 'format' => FORMAT_HTML, 'itemid' => 0],
            'emailbody_editor' => ['text' => '<p>{eventname}</p>', 'format' => FORMAT_HTML, 'itemid' => 0],
        ]);

        $row = $DB->get_record('enrol_event', ['enrolid' => $enrol->id], '*', MUST_EXIST);
        $this->assertStringContainsString('new.txt', $row->description);
        $this->assertEquals('<p>Changed</p>', $row->privacynotice);
        $this->assertEquals('<p>{eventname}</p>', $row->emailbody);
        $this->assertTrue($fs->file_exists($context->id, 'enrol_event', 'banner', $enrol->id, '/', 'banner2.png'));
        $this->assertFalse($fs->file_exists($context->id, 'enrol_event', 'banner', $enrol->id, '/', 'banner.png'));
        $this->assertTrue($fs->file_exists($context->id, 'enrol_event', 'description', $enrol->id, '/', 'new.txt'));
        $this->assertFalse($fs->file_exists($context->id, 'enrol_event', 'description', $enrol->id, '/', 'agenda.txt'));
    }

    public function test_edit_form_loads_the_stored_instance(): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $enrol = $this->create_instance_with_files($course);
        $instance = $DB->get_record('enrol', ['id' => $enrol->id], '*', MUST_EXIST);

        $_POST = [];
        $this->build_instance_form($instance);

        $usercontext = \context_user::instance($USER->id);
        $fs = get_file_storage();
        $this->assertStringContainsString('agenda.txt', $instance->description_editor['text']);
        $this->assertNotEmpty($instance->description_editor['itemid']);
        $this->assertTrue($fs->file_exists(
            $usercontext->id,
            'user',
            'draft',
            $instance->description_editor['itemid'],
            '/',
            'agenda.txt'
        ));
        $this->assertNotEmpty($instance->banner_filemanager);
        $this->assertTrue($fs->file_exists($usercontext->id, 'user', 'draft', $instance->banner_filemanager, '/', 'banner.png'));
        $this->assertEquals('<p>Notice</p>', $instance->privacynotice_editor['text']);
        $this->assertEquals('<p>Body {firstname}</p>', $instance->emailbody_editor['text']);
    }

    public function test_edit_form_builds_without_missing_strings(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $_POST = [];
        $this->build_instance_form($this->new_instance($course));
        $enrol = $this->generator()->create_instance(['courseid' => $course->id]);
        $this->build_instance_form($DB->get_record('enrol', ['id' => $enrol->id], '*', MUST_EXIST));

        $this->assertDebuggingNotCalled();
    }

    public function test_action_icons_link_to_the_registrations_report(): void {
        global $PAGE;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->generator()->create_instance(['courseid' => $course->id]);
        $PAGE->set_url('/');
        $plugin = enrol_get_plugin('event');
        $report = 'enrol/event/registrations.php?enrolid=' . $instance->id;

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        $this->assertStringContainsString($report, implode('', $plugin->get_action_icons($instance)));

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'teacher'));
        $icons = implode('', $plugin->get_action_icons($instance));
        $this->assertStringContainsString($report, $icons);
        $this->assertStringNotContainsString('questions.php', $icons);

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $this->assertSame([], $plugin->get_action_icons($instance));
    }

    public function test_instance_form_links_to_the_registrations_report(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->generator()->create_instance(['courseid' => $course->id]);
        $_POST = [];

        $form = $this->build_instance_form($DB->get_record('enrol', ['id' => $instance->id], '*', MUST_EXIST));
        $mform = (new \ReflectionProperty(\moodleform::class, '_form'))->getValue($form);

        $html = $mform->getElement('viewregistrations')->toHtml();
        $this->assertStringContainsString('registrations.php?enrolid=' . $instance->id, $html);
    }

    /**
     * Returns the slug shown by the form of a new instance, or of an existing one.
     *
     * @param \stdClass $instance
     * @return string
     */
    private function displayed_slug(\stdClass $instance): string {
        $_POST = [];
        $form = $this->build_instance_form($instance);
        $mform = (new \ReflectionProperty(\moodleform::class, '_form'))->getValue($form);
        return (string) $mform->getElement('slug')->getValue();
    }

    public function test_add_form_suggests_a_slug_from_the_course_short_name(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['shortname' => 'Jornada Pedagògica 27']);

        $instance = (object) ['id' => null, 'courseid' => $course->id, 'roleid' => 5];
        $this->assertSame('jornada-pedagogica-27', $this->displayed_slug($instance));
    }

    public function test_add_form_does_not_suggest_a_slug_without_a_valid_one(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['shortname' => '!!']);

        $this->assertSame('', $this->displayed_slug((object) ['id' => null, 'courseid' => $course->id, 'roleid' => 5]));
    }

    public function test_edit_form_does_not_prefill_an_empty_slug(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['shortname' => 'springmeetup']);
        $instance = $this->generator()->create_instance(['courseid' => $course->id]);

        $record = $DB->get_record('enrol', ['id' => $instance->id], '*', MUST_EXIST);
        $this->assertSame('', $this->displayed_slug($record));
    }

    public function test_cleared_suggested_slug_is_stored_as_null(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['shortname' => 'springmeetup']);
        $instance = $this->generator()->create_instance(['courseid' => $course->id, 'slug' => '']);

        $this->assertNull($DB->get_field('enrol_event', 'slug', ['enrolid' => $instance->id]));
    }

    /**
     * Renders the instance form of a new instance.
     *
     * @return string
     */
    private function render_add_form(): string {
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $_POST = [];
        return $this->build_instance_form((object) ['id' => null, 'courseid' => $course->id, 'roleid' => 5])->render();
    }

    public function test_form_warns_when_self_registration_is_disabled(): void {
        $this->resetAfterTest();
        set_config('registerauth', '');

        $html = $this->render_add_form();
        $this->assertStringContainsString(get_string('registrationneedsaccount', 'enrol_event'), $html);
        // The CLI renderer used by PHPUnit wraps warning notifications in "!!".
        $this->assertStringContainsString('!! ' . get_string('registrationneedsaccount', 'enrol_event'), $html);
    }

    public function test_form_does_not_warn_when_self_registration_is_enabled(): void {
        $this->resetAfterTest();
        set_config('registerauth', 'email');

        $this->assertStringNotContainsString(
            get_string('registrationneedsaccount', 'enrol_event'),
            $this->render_add_form()
        );
    }

    public function test_warning_also_shows_on_the_edit_form_and_does_not_block_saving(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('registerauth', '');
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->generator()->create_instance(['courseid' => $course->id]);
        $_POST = [];

        $form = $this->build_instance_form($DB->get_record('enrol', ['id' => $instance->id], '*', MUST_EXIST));
        $this->assertStringContainsString(get_string('registrationneedsaccount', 'enrol_event'), $form->render());
        $this->assertNotEmpty($DB->get_record('enrol_event', ['enrolid' => $instance->id]));
    }

    public function test_every_string_used_by_the_plugin_exists(): void {
        $dir = \core_component::get_component_directory('enrol_event');
        $files = [$dir . '/lib.php', $dir . '/settings.php', $dir . '/questions.php', $dir . '/registrations.php'];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir . '/classes')) as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        $keys = [];
        foreach ($files as $file) {
            $source = file_get_contents($file);
            $patterns = [
                "/(?:get_string|lang_string|moodle_exception)\(\s*'([a-z0-9_:]+)'\s*,\s*'enrol_event'/",
                "/self::error\(\s*'([a-z0-9_]+)'/",
                // Literal [identifier, parameter] pairs returned by the validators.
                "/\[\s*'(error[a-z0-9_]+)'\s*,/",
                // Identifiers kept in a map.
                "/=>\s*'(questiontype[a-z0-9_]*)'/",
                "/=>\s*'(confirm[a-z0-9_]*)'/",
                // Identifiers chosen with a ternary or a null coalescing operator inside get_string().
                "/get_string\([^;]*?\?\s*'([a-z0-9_]+)'\s*:\s*'[a-z0-9_]+'\s*,\s*'enrol_event'/",
                "/get_string\([^;]*?\?\s*'[a-z0-9_]+'\s*:\s*'([a-z0-9_]+)'\s*,\s*'enrol_event'/",
                "/get_string\([^;]*?\?\?\s*'([a-z0-9_]+)'\s*,\s*'enrol_event'/",
            ];
            foreach ($patterns as $pattern) {
                preg_match_all($pattern, $source, $matches);
                foreach ($matches[1] as $key) {
                    $keys[$key] = basename($file);
                }
            }
            preg_match_all("/addHelpButton\(\s*'[^']+'\s*,\s*'([a-z0-9_]+)'\s*,\s*'enrol_event'/", $source, $matches);
            foreach ($matches[1] as $key) {
                $keys[$key] = basename($file);
                $keys[$key . '_help'] = basename($file);
            }
        }
        $expectedkeys = ['errorquestionnotfound', 'errorquestiontypelocked', 'errorquestionoptionslocked', 'questionadd'];
        foreach ($expectedkeys as $expected) {
            $this->assertArrayHasKey($expected, $keys, "The scan must find '$expected'.");
        }
        $this->assertGreaterThan(40, count($keys));

        $capabilities = [];
        require($dir . '/db/access.php');
        foreach (array_keys($capabilities) as $capability) {
            $keys[substr($capability, strlen('enrol/'))] = 'db/access.php';
        }

        $manager = get_string_manager();
        foreach ($keys as $key => $file) {
            $this->assertTrue($manager->string_exists($key, 'enrol_event'), "Missing string '$key' used in $file");
        }
    }

    public function test_delete_instance_cleans_related_data(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        $plugin = enrol_get_plugin('event');
        $enrol = $this->generator()->create_instance(['courseid' => $course->id]);
        $keep = $this->generator()->create_instance(['courseid' => $other->id]);
        $this->add_instance_data($enrol, $user->id);
        $plugin->enrol_user($enrol, $user->id, $roleid);
        $keepquestion = $DB->insert_record('enrol_event_question', [
            'enrolid' => $keep->id, 'qtype' => 'text', 'label' => 'Q', 'required' => 0, 'sortorder' => 1,
            'timecreated' => time(), 'timemodified' => time(),
        ]);

        $plugin->delete_instance($enrol);

        $this->assert_instance_data_gone($enrol->id);
        $this->assertFalse($DB->record_exists('user_enrolments', ['enrolid' => $enrol->id]));
        $this->assertTrue($DB->record_exists('enrol_event', ['enrolid' => $keep->id]));
        $this->assertTrue($DB->record_exists('enrol_event_question', ['id' => $keepquestion]));
    }

    public function test_deleting_the_course_removes_the_instance_data(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->enrol_plugins_enabled = 'event';

        $user = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $enrol = $this->generator()->create_instance(['courseid' => $course->id]);
        $this->add_instance_data($enrol, $user->id);

        delete_course($course, false);

        $this->assert_instance_data_gone($enrol->id);
    }

    public function test_deleting_the_course_removes_the_instance_data_when_the_plugin_is_disabled(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $CFG->enrol_plugins_enabled = 'manual';
        $this->assertArrayNotHasKey('event', enrol_get_plugins(true));

        $user = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $enrol = $this->generator()->create_instance(['courseid' => $course->id]);
        $keep = $this->generator()->create_instance(['courseid' => $other->id]);
        $this->add_instance_data($enrol, $user->id);

        delete_course($course, false);

        $this->assert_instance_data_gone($enrol->id);
        $this->assertTrue($DB->record_exists('enrol_event', ['enrolid' => $keep->id]));
    }

    public function test_course_cleanup_is_idempotent(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $user = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $enrol = $this->generator()->create_instance(['courseid' => $course->id]);
        $this->add_instance_data($enrol, $user->id);

        enrol_get_plugin('event')->delete_instance($enrol);
        cleanup::delete_course_data($course->id);
        cleanup::delete_course_data($course->id);

        $this->assert_instance_data_gone($enrol->id);
        $this->assertEquals(0, $DB->count_records('enrol_event'));
    }

    public function test_validation_accepts_valid_data(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $enrol = $this->generator()->create_instance(['courseid' => $course->id, 'slug' => 'my-event']);
        $context = \context_course::instance($course->id);
        $plugin = enrol_get_plugin('event');

        $data = $this->valid_form_data();
        $this->assertSame([], $plugin->edit_instance_validation($data, [], (object) ['id' => null], $context));

        $data['slug'] = 'my-event';
        $this->assertSame([], $plugin->edit_instance_validation($data, [], $enrol, $context));

        $data['enrolstartdate'] = time();
        $data['enrolenddate'] = $data['timeend'];
        $data['meetingurl'] = 'https://example.com/room?id=1';
        $data['timezone'] = 'Europe/Madrid';
        $data['modality'] = 2;
        $this->assertSame([], $plugin->edit_instance_validation($data, [], $enrol, $context));
    }

    /**
     * Invalid values and the element that must report the error.
     *
     * @return array
     */
    public static function invalid_data_provider(): array {
        return [
            'end equals start' => [fn($d) => ['timeend' => $d['timestart']], 'timeend'],
            'end before start' => [fn($d) => ['timeend' => $d['timestart'] - 60], 'timeend'],
            'close before open' => [fn($d) => ['enrolstartdate' => $d['timestart'], 'enrolenddate' => $d['timestart'] - 60],
                'enrolenddate'],
            'close after event end' => [fn($d) => ['enrolenddate' => $d['timeend'] + 60], 'enrolenddate'],
            'open after event end' => [fn($d) => ['enrolstartdate' => $d['timeend'] + 60], 'enrolstartdate'],
            'url without scheme' => [fn($d) => ['meetingurl' => 'example.com/meet'], 'meetingurl'],
            'url with other scheme' => [fn($d) => ['meetingurl' => 'ftp://example.com/meet'], 'meetingurl'],
            'url with spaces' => [fn($d) => ['meetingurl' => 'https://example.com/a b'], 'meetingurl'],
            'slug too short' => [fn($d) => ['slug' => 'ab'], 'slug'],
            'slug uppercase' => [fn($d) => ['slug' => 'My-Event'], 'slug'],
            'slug with underscore' => [fn($d) => ['slug' => 'my_event'], 'slug'],
            'url too long' => [fn($d) => ['meetingurl' => 'https://example.com/' . str_repeat('a', 1314)], 'meetingurl'],
            'hybrid with invalid url' => [fn($d) => ['modality' => 2, 'meetingurl' => 'ftp://example.com'], 'meetingurl'],
            'summary too long' => [fn($d) => ['summary' => str_repeat('a', 1334)], 'summary'],
            'subject too long' => [fn($d) => ['emailsubject' => str_repeat('a', 256)], 'emailsubject'],
            'on-site location too long' => [fn($d) => ['modality' => 1, 'location' => str_repeat('a', 256)], 'location'],
            'too many places' => [fn($d) => ['maxplaces' => \enrol_event_plugin::MAXPLACES + 1], 'maxplaces'],
            'fractional places' => [fn($d) => ['maxplaces' => '1.5'], 'maxplaces'],
            'negative places' => [fn($d) => ['maxplaces' => -1], 'maxplaces'],
            'non numeric places' => [fn($d) => ['maxplaces' => 'many'], 'maxplaces'],
            'negative reminder' => [fn($d) => ['reminderhours' => -1], 'reminderhours'],
            'huge reminder' => [fn($d) => ['reminderhours' => 10000], 'reminderhours'],
            'unknown timezone' => [fn($d) => ['timezone' => 'Mars/Olympus'], 'timezone'],
            'unknown modality' => [fn($d) => ['modality' => 7], 'modality'],
            'unknown subject placeholder' => [fn($d) => ['emailsubject' => 'Hi {nickname}'], 'emailsubject'],
            'unbalanced subject braces' => [fn($d) => ['emailsubject' => 'Hi {firstname'], 'emailsubject'],
            'unknown body placeholder' => [
                fn($d) => ['emailbody_editor' => ['text' => '<p>{room}</p>', 'format' => FORMAT_HTML, 'itemid' => 0]],
                'emailbody_editor',
            ],
            'unbalanced body braces' => [
                fn($d) => ['emailbody_editor' => ['text' => '<p>}{</p>', 'format' => FORMAT_HTML, 'itemid' => 0]],
                'emailbody_editor',
            ],
        ];
    }

    /**
     * Invalid data produces an error on the expected element.
     *
     * @dataProvider invalid_data_provider
     * @param callable $change returns the fields to override
     * @param string $element element expected in the errors
     */
    public function test_validation_rejects_invalid_data(callable $change, string $element): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);

        $data = $this->valid_form_data();
        $data = array_merge($data, $change($data));
        $errors = enrol_get_plugin('event')->edit_instance_validation($data, [], (object) ['id' => null], $context);

        $this->assertArrayHasKey($element, $errors);
    }

    public function test_validation_rejects_slug_used_by_another_instance(): void {
        $this->resetAfterTest();
        $course1 = $this->getDataGenerator()->create_course();
        $course2 = $this->getDataGenerator()->create_course();
        $this->generator()->create_instance(['courseid' => $course1->id, 'slug' => 'taken-slug']);
        $mine = $this->generator()->create_instance(['courseid' => $course2->id]);
        $context = \context_course::instance($course2->id);

        $data = $this->valid_form_data();
        $data['slug'] = 'taken-slug';
        $errors = enrol_get_plugin('event')->edit_instance_validation($data, [], $mine, $context);
        $this->assertArrayHasKey('slug', $errors);
    }

    /**
     * Local times in the event timezone, whatever the timezone of the editor is.
     *
     * @return array editor timezone, event timezone, local start
     */
    public static function eventtimezone_provider(): array {
        return [
            'summer, editor ahead of the event' => ['Australia/Perth', 'America/New_York', '2027-07-15 10:00'],
            'winter' => ['Australia/Perth', 'America/New_York', '2027-01-15 10:00'],
            'day clocks go forward' => ['Australia/Perth', 'America/New_York', '2027-03-14 12:00'],
            'day clocks go back' => ['Australia/Perth', 'America/New_York', '2027-11-07 03:00'],
            'editor behind the event' => ['America/Los_Angeles', 'Europe/Madrid', '2027-10-30 09:00'],
            'event in UTC' => ['America/Los_Angeles', 'UTC', '2027-06-01 18:30'],
            'user timezone option' => ['Europe/London', '99', '2027-08-01 09:00'],
        ];
    }

    /**
     * The times typed in the form are stored as UTC for the event timezone and shown back the same way.
     *
     * @dataProvider eventtimezone_provider
     * @param string $editortz
     * @param string $eventtz
     * @param string $localstart
     */
    public function test_form_times_are_interpreted_in_the_event_timezone(
        string $editortz,
        string $eventtz,
        string $localstart
    ): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $USER->timezone = $editortz;

        $course = $this->getDataGenerator()->create_course();
        $effective = new \DateTimeZone($eventtz === '99' ? $editortz : $eventtz);
        $start = new \DateTimeImmutable($localstart, $effective);
        $end = $start->modify('+1 hour');

        $data = $this->submit_instance_form($this->new_instance($course), [
            'timezone' => $eventtz,
            'timestart' => self::wall($localstart),
            'timeend' => self::wall($end->format('Y-m-d H:i')),
        ]);
        $this->assertNotNull($data, 'The form must accept the data.');
        $this->assertSame($start->getTimestamp(), $data->timestart);
        $this->assertSame($end->getTimestamp(), $data->timeend);

        $enrolid = enrol_get_plugin('event')->add_instance($course, (array) $data);
        $row = $DB->get_record('enrol_event', ['enrolid' => $enrolid], '*', MUST_EXIST);
        $this->assertEquals($start->getTimestamp(), $row->timestart);
        $this->assertEquals($end->getTimestamp(), $row->timeend);
        $this->assertEquals($eventtz === '99' ? $editortz : $eventtz, $row->timezone);

        $shown = $this->displayed_time($DB->get_record('enrol', ['id' => $enrolid], '*', MUST_EXIST), 'timestart');
        $this->assertEquals([
            'day' => (int) $start->format('j'),
            'month' => (int) $start->format('n'),
            'year' => (int) $start->format('Y'),
            'hour' => (int) $start->format('G'),
            'minute' => (int) $start->format('i'),
        ], $shown);
    }

    public function test_saving_the_form_unchanged_keeps_the_stored_times(): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $USER->timezone = 'Asia/Tokyo';

        $course = $this->getDataGenerator()->create_course();
        $start = (new \DateTimeImmutable('2027-03-14 12:00', new \DateTimeZone('America/New_York')))->getTimestamp();
        $enrol = $this->generator()->create_instance([
            'courseid' => $course->id,
            'timezone' => 'America/New_York',
            'timestart' => $start,
            'timeend' => $start + HOURSECS,
        ]);
        $instance = $DB->get_record('enrol', ['id' => $enrol->id], '*', MUST_EXIST);

        $startparts = $this->displayed_time($instance, 'timestart');
        $endparts = $this->displayed_time($instance, 'timeend');
        $data = $this->submit_instance_form($instance, [
            'timezone' => 'America/New_York',
            'timestart' => $startparts,
            'timeend' => $endparts,
        ]);

        $this->assertNotNull($data, 'The form must accept the data.');
        $this->assertSame($start, $data->timestart);
        $this->assertSame($start + HOURSECS, $data->timeend);
    }

    public function test_changing_the_timezone_reinterprets_the_typed_times(): void {
        global $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $USER->timezone = 'Europe/Paris';

        $course = $this->getDataGenerator()->create_course();
        $enrol = $this->generator()->create_instance(['courseid' => $course->id, 'timezone' => 'America/New_York']);

        $data = $this->submit_instance_form($enrol, [
            'timezone' => 'Asia/Tokyo',
            'timestart' => self::wall('2027-05-01 20:00'),
            'timeend' => self::wall('2027-05-01 21:00'),
        ]);

        $this->assertNotNull($data, 'The form must accept the data.');
        $expected = (new \DateTimeImmutable('2027-05-01 20:00', new \DateTimeZone('Asia/Tokyo')))->getTimestamp();
        $this->assertSame($expected, $data->timestart);
    }

    public function test_legacy_timezone_is_accepted_only_for_the_instance_that_has_it(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $enrol = $this->generator()->create_instance(['courseid' => $course->id]);
        $DB->set_field('enrol_event', 'timezone', 'Legacy/Zone', ['enrolid' => $enrol->id]);
        $plugin = enrol_get_plugin('event');
        $data = $this->valid_form_data();
        $data['timezone'] = 'Legacy/Zone';

        $errors = $plugin->edit_instance_validation($data, [], $enrol, \context_course::instance($course->id));
        $this->assertArrayNotHasKey('timezone', $errors);

        $errors = $plugin->edit_instance_validation($data, [], (object) ['id' => null], \context_course::instance($other->id));
        $this->assertArrayHasKey('timezone', $errors);
    }

    public function test_url_of_an_on_site_event_is_not_validated_and_not_stored(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $plugin = enrol_get_plugin('event');

        $data = $this->valid_form_data();
        $data['meetingurl'] = 'not a url';
        $onsite = array_merge($data, ['modality' => 1]);
        $this->assertSame([], $plugin->edit_instance_validation($onsite, [], (object) ['id' => null], $context));
        $data['modality'] = 0;
        $this->assertArrayHasKey('meetingurl', $plugin->edit_instance_validation($data, [], (object) ['id' => null], $context));

        $enrol = $this->generator()->create_instance([
            'courseid' => $course->id,
            'modality' => 1,
            'location' => 'Room 1',
            'meetingurl' => 'not a url',
        ]);
        $row = $DB->get_record('enrol_event', ['enrolid' => $enrol->id], '*', MUST_EXIST);
        $this->assertNull($row->meetingurl);
        $this->assertEquals('Room 1', $row->location);
    }

    public function test_changing_the_modality_clears_the_field_that_no_longer_applies(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $plugin = enrol_get_plugin('event');
        $enrol = $this->generator()->create_instance([
            'courseid' => $course->id,
            'modality' => 2,
            'location' => 'Room 1',
            'meetingurl' => 'https://example.com/meet',
        ]);
        $row = $DB->get_record('enrol_event', ['enrolid' => $enrol->id], '*', MUST_EXIST);
        $this->assertEquals('Room 1', $row->location);
        $this->assertEquals('https://example.com/meet', $row->meetingurl);

        $plugin->update_instance($enrol, (object) [
            'modality' => 1,
            'location' => 'Room 2',
            'meetingurl' => 'https://example.com/meet',
        ]);
        $row = $DB->get_record('enrol_event', ['enrolid' => $enrol->id], '*', MUST_EXIST);
        $this->assertEquals('Room 2', $row->location);
        $this->assertNull($row->meetingurl);

        $plugin->update_instance($enrol, (object) [
            'modality' => 0,
            'location' => 'Room 2',
            'meetingurl' => 'https://example.com/b',
        ]);
        $row = $DB->get_record('enrol_event', ['enrolid' => $enrol->id], '*', MUST_EXIST);
        $this->assertNull($row->location);
        $this->assertEquals('https://example.com/b', $row->meetingurl);
    }

    /**
     * Invalid values for the programmatic methods and the error they must raise.
     *
     * @return array
     */
    public static function invalid_fields_provider(): array {
        return [
            'url with other scheme' => [['meetingurl' => 'ftp://example.com/meet'], 'errorinvalidurl'],
            'javascript url' => [['meetingurl' => 'javascript:alert(1)'], 'errorinvalidurl'],
            'url too long' => [['meetingurl' => 'https://example.com/' . str_repeat('a', 1314)], 'errortoolong'],
            'end before start' => [['timeend' => 1000], 'errorendbeforestart'],
            'unknown modality' => [['modality' => 9], 'errorinvalidmodality'],
            'unknown timezone' => [['timezone' => 'Mars/Olympus'], 'errorinvalidtimezone'],
            'too many places' => [['maxplaces' => \enrol_event_plugin::MAXPLACES + 1], 'errorinvalidplaces'],
            'negative places' => [['maxplaces' => -3], 'errorinvalidplaces'],
            'unknown placeholder' => [['emailsubject' => 'Hi {nickname}'], 'errorunknownplaceholder'],
            'summary too long' => [['summary' => str_repeat('a', 1334)], 'errortoolong'],
        ];
    }

    /**
     * add_instance and update_instance apply the form rules.
     *
     * @dataProvider invalid_fields_provider
     * @param array $fields
     * @param string $errorcode
     */
    public function test_programmatic_changes_are_validated(array $fields, string $errorcode): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $plugin = enrol_get_plugin('event');
        $start = time() + DAYSECS;
        $fields += ['timestart' => $start, 'timeend' => $start + HOURSECS];

        try {
            $plugin->add_instance($course, $fields);
            $this->fail('Invalid fields must be rejected.');
        } catch (\moodle_exception $e) {
            $this->assertEquals($errorcode, $e->errorcode);
        }
        $this->assertEquals(0, $DB->count_records('enrol', ['courseid' => $course->id, 'enrol' => 'event']));
        $this->assertEquals(0, $DB->count_records('enrol_event'));

        $enrol = $this->generator()->create_instance([
            'courseid' => $other->id,
            'timestart' => $start,
            'timeend' => $start + HOURSECS,
        ]);
        $before = $DB->get_record('enrol_event', ['enrolid' => $enrol->id], '*', MUST_EXIST);
        try {
            $plugin->update_instance($enrol, (object) $fields);
            $this->fail('Invalid fields must be rejected.');
        } catch (\moodle_exception $e) {
            $this->assertEquals($errorcode, $e->errorcode);
        }
        $this->assertEquals($before, $DB->get_record('enrol_event', ['enrolid' => $enrol->id], '*', MUST_EXIST));
    }

    public function test_text_settings_are_trimmed(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();

        $enrol = $this->generator()->create_instance([
            'courseid' => $course->id,
            'slug' => "  trimmed-slug\n",
            'modality' => 2,
            'location' => '  Room 1 ',
            'meetingurl' => "  https://example.com/meet\n",
            'summary' => ' Summary ',
            'timezone' => ' Europe/Madrid ',
        ]);

        $row = $DB->get_record('enrol_event', ['enrolid' => $enrol->id], '*', MUST_EXIST);
        $this->assertEquals('trimmed-slug', $row->slug);
        $this->assertEquals('Room 1', $row->location);
        $this->assertEquals('https://example.com/meet', $row->meetingurl);
        $this->assertEquals('Summary', $row->summary);
        $this->assertEquals('Europe/Madrid', $row->timezone);
    }

    public function test_slug_format(): void {
        $this->assertTrue(\enrol_event_plugin::is_valid_slug('my-event-2027'));
        $this->assertFalse(\enrol_event_plugin::is_valid_slug("my-event\n"));
        $this->assertFalse(\enrol_event_plugin::is_valid_slug('ab'));
        $this->assertFalse(\enrol_event_plugin::is_valid_slug('My-Event'));
    }

    public function test_update_cannot_take_the_slug_of_another_instance(): void {
        global $DB;
        $this->resetAfterTest();
        $course1 = $this->getDataGenerator()->create_course();
        $course2 = $this->getDataGenerator()->create_course();
        $this->generator()->create_instance(['courseid' => $course1->id, 'slug' => 'taken-slug']);
        $mine = $this->generator()->create_instance(['courseid' => $course2->id, 'slug' => 'my-slug']);

        try {
            enrol_get_plugin('event')->update_instance($mine, (object) ['slug' => 'taken-slug']);
            $this->fail('A slug used by another instance must be rejected.');
        } catch (\moodle_exception $e) {
            $this->assertEquals('slugtaken', $e->errorcode);
        }
        $this->assertEquals('my-slug', $DB->get_field('enrol_event', 'slug', ['enrolid' => $mine->id]));
    }

    public function test_update_changes_the_status(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $enrol = $this->generator()->create_instance(['courseid' => $course->id]);
        $plugin = enrol_get_plugin('event');

        $plugin->update_instance($enrol, (object) ['status' => ENROL_INSTANCE_DISABLED]);
        $this->assertEquals(ENROL_INSTANCE_DISABLED, $DB->get_field('enrol', 'status', ['id' => $enrol->id]));

        $plugin->update_instance($enrol, (object) ['status' => ENROL_INSTANCE_ENABLED]);
        $this->assertEquals(ENROL_INSTANCE_ENABLED, $DB->get_field('enrol', 'status', ['id' => $enrol->id]));
    }

    public function test_placeholder_detection(): void {
        $this->assertSame([], \enrol_event_plugin::find_unknown_placeholders('Hi {firstname}, {eventname} {cancelurl}'));
        $this->assertSame([], \enrol_event_plugin::find_unknown_placeholders('No placeholders'));
        $this->assertSame(['{foo}'], \enrol_event_plugin::find_unknown_placeholders('{foo} {foo} {firstname}'));
        $this->assertNull(\enrol_event_plugin::find_unknown_placeholders('{firstname'));
        $this->assertNull(\enrol_event_plugin::find_unknown_placeholders('{{firstname}}'));
    }

    /**
     * The landing URL uses the slug when there is one.
     */
    public function test_landing_url_uses_slug(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->generator()->create_instance(['courseid' => $course->id, 'slug' => 'spring-meetup']);

        $url = enrol_get_plugin('event')->get_landing_url($instance->id);
        $this->assertInstanceOf(\moodle_url::class, $url);
        $this->assertStringEndsWith('/enrol/event/view.php', $url->get_path());
        $this->assertSame(['e' => 'spring-meetup'], $url->params());
    }

    /**
     * Without a slug the landing URL uses the instance id.
     */
    public function test_landing_url_falls_back_to_id(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->generator()->create_instance(['courseid' => $course->id]);

        $url = enrol_get_plugin('event')->get_landing_url($instance->id);
        $this->assertStringEndsWith('/enrol/event/view.php', $url->get_path());
        $this->assertSame(['id' => (string) $instance->id], array_map('strval', $url->params()));
    }

    /**
     * There is no landing URL for an unknown instance.
     */
    public function test_landing_url_unknown_instance(): void {
        $this->resetAfterTest();
        $this->assertNull(enrol_get_plugin('event')->get_landing_url(987654));
    }

    public function test_the_editor_timezone_is_resolved_when_saving(): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $USER->timezone = 'Asia/Tokyo';

        $first = $this->getDataGenerator()->create_course();
        $second = $this->getDataGenerator()->create_course();
        $third = $this->getDataGenerator()->create_course();
        $explicit = $this->generator()->create_instance(['courseid' => $first->id, 'timezone' => '99']);
        $omitted = $this->generator()->create_instance(['courseid' => $second->id]);
        $named = $this->generator()->create_instance(['courseid' => $third->id, 'timezone' => 'Europe/Madrid']);

        $this->assertSame('Asia/Tokyo', $DB->get_field('enrol_event', 'timezone', ['enrolid' => $explicit->id]));
        $this->assertSame('Asia/Tokyo', $DB->get_field('enrol_event', 'timezone', ['enrolid' => $omitted->id]));
        $this->assertSame('Europe/Madrid', $DB->get_field('enrol_event', 'timezone', ['enrolid' => $named->id]));

        // Another editor, other timezone: a saved zone stays, an explicit 99 is resolved for the new editor.
        $USER->timezone = 'America/Lima';
        $plugin = enrol_get_plugin('event');
        $plugin->update_instance($named, (object) ['name' => 'Renamed']);
        $this->assertSame('Europe/Madrid', $DB->get_field('enrol_event', 'timezone', ['enrolid' => $named->id]));
        $plugin->update_instance($named, (object) ['timezone' => '99']);
        $this->assertSame('America/Lima', $DB->get_field('enrol_event', 'timezone', ['enrolid' => $named->id]));
    }

    public function test_a_legacy_99_timezone_is_resolved_on_the_next_save(): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $USER->timezone = 'Europe/Paris';

        $course = $this->getDataGenerator()->create_course();
        $enrol = $this->generator()->create_instance(['courseid' => $course->id, 'timezone' => 'Europe/Madrid']);
        $DB->set_field('enrol_event', 'timezone', '99', ['enrolid' => $enrol->id]);

        enrol_get_plugin('event')->update_instance($enrol, (object) ['name' => 'Renamed']);
        $this->assertSame('Europe/Paris', $DB->get_field('enrol_event', 'timezone', ['enrolid' => $enrol->id]));
    }

    public function test_the_form_never_stores_99(): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $USER->timezone = 'Pacific/Auckland';

        $course = $this->getDataGenerator()->create_course();
        $data = $this->submit_instance_form($this->new_instance($course), [
            'timezone' => '99',
            'timestart' => self::wall('2027-05-01 20:00'),
            'timeend' => self::wall('2027-05-01 21:00'),
        ]);
        $this->assertNotNull($data);
        $enrolid = enrol_get_plugin('event')->add_instance($course, (array) $data);

        $this->assertSame('Pacific/Auckland', $DB->get_field('enrol_event', 'timezone', ['enrolid' => $enrolid]));
    }

    public function test_adding_an_instance_requires_the_event_times(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $plugin = enrol_get_plugin('event');

        foreach ([[], ['timestart' => 0, 'timeend' => 0], ['timestart' => time() + DAYSECS]] as $fields) {
            try {
                $plugin->add_instance($course, $fields);
                $this->fail('An instance without event times must be rejected.');
            } catch (\moodle_exception $e) {
                $this->assertSame('errormissingtimes', $e->errorcode);
            }
        }
        $this->assertEquals(0, $DB->count_records('enrol_event'));
    }

    /**
     * Text typed in the numeric fields that must reach the validation.
     *
     * @return array
     */
    public static function bad_number_provider(): array {
        $values = ['many', '1.5', '1e3', '-1', '12abc', '', ' 1 2 '];
        $cases = [];
        foreach (['maxplaces', 'reminderhours'] as $field) {
            foreach ($values as $value) {
                $cases["$field '$value'"] = [$field, $value];
            }
        }
        return $cases;
    }

    /**
     * The form rejects text in the numeric fields instead of turning it into 0.
     *
     * @dataProvider bad_number_provider
     * @param string $field
     * @param string $value
     */
    public function test_the_form_rejects_non_numeric_places_and_hours(string $field, string $value): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();

        $data = $this->submit_instance_form($this->new_instance($course), [
            'timezone' => 'Europe/Madrid',
            'timestart' => self::wall('2027-05-01 20:00'),
            'timeend' => self::wall('2027-05-01 21:00'),
            $field => $value,
        ]);

        $this->assertNull($data);
    }

    public function test_the_form_stores_places_and_hours_as_integers(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();

        $data = $this->submit_instance_form($this->new_instance($course), [
            'timezone' => 'Europe/Madrid',
            'timestart' => self::wall('2027-05-01 20:00'),
            'timeend' => self::wall('2027-05-01 21:00'),
            'maxplaces' => ' 25 ',
            'reminderhours' => '48',
        ]);
        $this->assertNotNull($data);
        $enrolid = enrol_get_plugin('event')->add_instance($course, (array) $data);

        $row = $DB->get_record('enrol_event', ['enrolid' => $enrolid], '*', MUST_EXIST);
        $this->assertSame(25, (int) $row->maxplaces);
        $this->assertSame(48, (int) $row->reminderhours);
    }
}
