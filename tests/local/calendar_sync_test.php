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
 * Tests for the calendar events of an event registration instance.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \enrol_event\local\calendar_sync
 * @covers     \enrol_event\observer
 */
final class calendar_sync_test extends \advanced_testcase {
    /** @var int Event start used by the tests. */
    private const START = 4102444800;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Creates an instance.
     *
     * @param array $record instance fields
     * @param array $course course fields
     * @return \stdClass the enrol instance
     */
    private function create_instance(array $record = [], array $course = []): \stdClass {
        $course = $this->getDataGenerator()->create_course($course);
        return $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_instance($record + [
            'courseid' => $course->id,
            'timestart' => self::START,
            'timeend' => self::START + 90 * MINSECS,
        ]);
    }

    /**
     * Returns the settings row.
     *
     * @param \stdClass $instance
     * @return \stdClass
     */
    private function row(\stdClass $instance): \stdClass {
        global $DB;
        return $DB->get_record('enrol_event', ['enrolid' => $instance->id], '*', MUST_EXIST);
    }

    /**
     * Returns the calendar events of the plugin for an instance.
     *
     * @param \stdClass $instance
     * @return \stdClass[] indexed by event type
     */
    private function events(\stdClass $instance): array {
        global $DB;
        $records = $DB->get_records('event', ['component' => 'enrol_event', 'instance' => $instance->id]);
        return array_column($records, null, 'eventtype');
    }

    /**
     * Returns the names of the plugin events a user sees in the calendar.
     *
     * @param int $userid
     * @return string[] event type => name
     */
    private function visible_to(int $userid): array {
        $this->setUser($userid);
        $courses = array_unique(array_merge([SITEID], array_keys(calendar_get_default_courses())));
        $events = calendar_get_events(self::START - DAYSECS, self::START + DAYSECS, true, true, $courses);
        $found = [];
        foreach ($events as $event) {
            if (($event->component ?? '') === 'enrol_event') {
                $found[$event->eventtype] = $event->name;
            }
        }
        return $found;
    }

    public function test_adding_an_instance_creates_a_course_event_and_a_site_event(): void {
        $instance = $this->create_instance(['summary' => 'Short summary']);
        $row = $this->row($instance);
        $events = $this->events($instance);

        $this->assertCount(2, $events);
        $course = get_course($instance->courseid);
        $this->assertEquals($row->calendareventid, $events['course']->id);
        $this->assertEquals($row->sitecalendareventid, $events['site']->id);
        $this->assertEquals($course->id, $events['course']->courseid);
        $this->assertEquals(SITEID, $events['site']->courseid);
        foreach ($events as $event) {
            $this->assertSame($course->fullname, $event->name);
            $this->assertEquals(self::START, $event->timestart);
            $this->assertEquals(0, $event->modulename);
            $this->assertEquals(1, $event->visible);
            $this->assertStringContainsString('Short summary', $event->description);
        }
        $this->assertStringContainsString(
            enrol_get_plugin('event')->get_landing_url((int) $instance->id)->out(false),
            $events['site']->description
        );
        $this->assertStringContainsString('/course/view.php?id=' . $course->id, $events['course']->description);
    }

    public function test_duration_is_the_difference_between_end_and_start(): void {
        $instance = $this->create_instance(['timeend' => self::START + 5400]);
        foreach ($this->events($instance) as $event) {
            $this->assertEquals(5400, $event->timeduration);
        }
    }

    public function test_stored_times_are_utc_instants_whatever_the_event_timezone(): void {
        $instance = $this->create_instance(['timezone' => 'Pacific/Auckland']);
        $this->assertSame('Pacific/Auckland', $this->row($instance)->timezone);
        foreach ($this->events($instance) as $event) {
            $this->assertEquals(self::START, $event->timestart);
        }
    }

    public function test_date_change_updates_both_events_in_place(): void {
        $instance = $this->create_instance();
        $before = $this->events($instance);

        enrol_get_plugin('event')->update_instance($instance, (object) [
            'timestart' => self::START + DAYSECS,
            'timeend' => self::START + DAYSECS + HOURSECS,
        ]);

        $after = $this->events($instance);
        foreach (['course', 'site'] as $type) {
            $this->assertEquals($before[$type]->id, $after[$type]->id);
            $this->assertEquals(self::START + DAYSECS, $after[$type]->timestart);
            $this->assertEquals(HOURSECS, $after[$type]->timeduration);
        }
    }

    public function test_course_rename_updates_the_event_name(): void {
        $instance = $this->create_instance();
        $course = get_course($instance->courseid);
        $course->fullname = 'Renamed course';
        update_course($course);

        foreach ($this->events($instance) as $event) {
            $this->assertSame('Renamed course', $event->name);
        }
    }

    public function test_course_event_links_to_the_course_page_and_site_event_to_the_landing_page(): void {
        $instance = $this->create_instance();
        enrol_get_plugin('event')->update_instance($instance, (object) ['slug' => 'my-event']);

        foreach ($this->events($instance) as $event) {
            if ($event->eventtype === 'site') {
                $this->assertStringContainsString('view.php?e=my-event', $event->description);
                $this->assertStringNotContainsString('/course/view.php', $event->description);
            } else {
                $this->assertStringContainsString('/course/view.php?id=' . $instance->courseid, $event->description);
                $this->assertStringNotContainsString('view.php?e=', $event->description);
            }
        }
    }

    public function test_sync_without_changes_does_not_touch_the_events(): void {
        $instance = $this->create_instance();
        $before = $this->events($instance);
        $sink = $this->redirectEvents();

        calendar_sync::sync((int) $instance->id);

        $this->assertCount(0, $sink->get_events());
        $this->assertEquals($before, $this->events($instance));
    }

    public function test_site_event_follows_the_sitecalendar_option(): void {
        $instance = $this->create_instance(['sitecalendar' => 0]);
        $this->assertSame(['course'], array_keys($this->events($instance)));
        $this->assertNull($this->row($instance)->sitecalendareventid);

        enrol_get_plugin('event')->update_instance($instance, (object) ['sitecalendar' => 1]);
        $this->assertEqualsCanonicalizing(['course', 'site'], array_keys($this->events($instance)));
        $this->assertNotNull($this->row($instance)->sitecalendareventid);

        enrol_get_plugin('event')->update_instance($instance, (object) ['sitecalendar' => 0]);
        $this->assertSame(['course'], array_keys($this->events($instance)));
        $this->assertNull($this->row($instance)->sitecalendareventid);
    }

    public function test_site_calendar_defaults_on_for_public_and_off_for_logged_in_only_instances(): void {
        $public = $this->create_instance();
        $this->assertCount(2, $this->events($public));

        $private = $this->create_instance(['visibility' => \enrol_event_plugin::VISIBILITY_LOGGEDIN]);
        $this->assertSame(['course'], array_keys($this->events($private)));
    }

    public function test_disabling_removes_the_events_and_enabling_creates_them_again(): void {
        $instance = $this->create_instance();
        $plugin = enrol_get_plugin('event');

        $plugin->update_status($instance, ENROL_INSTANCE_DISABLED);
        $this->assertSame([], $this->events($instance));
        $row = $this->row($instance);
        $this->assertNull($row->calendareventid);
        $this->assertNull($row->sitecalendareventid);

        $plugin->update_status($instance, ENROL_INSTANCE_ENABLED);
        $this->assertCount(2, $this->events($instance));
        $this->assertNotNull($this->row($instance)->calendareventid);
    }

    public function test_an_instance_created_disabled_has_no_events(): void {
        $instance = $this->create_instance(['status' => ENROL_INSTANCE_DISABLED]);
        $this->assertSame([], $this->events($instance));
    }

    public function test_events_deleted_from_the_calendar_are_created_again(): void {
        global $DB;
        $instance = $this->create_instance();
        $old = $this->events($instance);
        $DB->delete_records('event', ['component' => 'enrol_event']);

        enrol_get_plugin('event')->update_instance($instance, (object) ['maxplaces' => 5]);

        $new = $this->events($instance);
        $this->assertCount(2, $new);
        $this->assertNotEquals($old['course']->id, $new['course']->id);
        $this->assertEquals($new['course']->id, $this->row($instance)->calendareventid);
        $this->assertEquals($new['site']->id, $this->row($instance)->sitecalendareventid);
    }

    public function test_deleting_the_instance_removes_the_events(): void {
        global $DB;
        $instance = $this->create_instance();
        $this->assertCount(2, $this->events($instance));

        enrol_get_plugin('event')->delete_instance($instance);

        $this->assertSame(0, $DB->count_records('event', ['component' => 'enrol_event']));
    }

    public function test_deleting_the_course_leaves_no_events_behind(): void {
        global $DB;
        $instance = $this->create_instance();
        $other = $this->create_instance();

        delete_course($instance->courseid, false);

        $this->assertSame([], $this->events($instance));
        $this->assertCount(2, $this->events($other));
        $this->assertSame(0, $DB->count_records('enrol_event', ['enrolid' => $instance->id]));
    }

    public function test_cleanup_of_a_deleted_course_tolerates_events_already_gone(): void {
        global $DB;
        $instance = $this->create_instance();
        $DB->delete_records('event', ['component' => 'enrol_event']);

        cleanup::delete_course_data((int) $instance->courseid);

        $this->assertSame(0, $DB->count_records('enrol_event', ['enrolid' => $instance->id]));
    }

    public function test_hidden_course_has_no_site_event(): void {
        $instance = $this->create_instance();
        $course = get_course($instance->courseid);
        $course->visible = 0;
        update_course($course);
        $this->assertSame(['course'], array_keys($this->events($instance)));

        $course->visible = 1;
        update_course($course);
        $this->assertCount(2, $this->events($instance));
    }

    public function test_enrolled_user_sees_the_course_event_and_others_see_the_site_event(): void {
        $instance = $this->create_instance();
        $enrolled = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($enrolled->id, $instance->courseid);
        $other = $this->getDataGenerator()->create_user();

        $this->assertArrayHasKey('course', $this->visible_to((int) $enrolled->id));
        $this->assertSame(['site'], array_keys($this->visible_to((int) $other->id)));
    }

    public function test_other_users_see_nothing_without_the_site_calendar(): void {
        $instance = $this->create_instance(['sitecalendar' => 0]);
        $enrolled = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($enrolled->id, $instance->courseid);
        $other = $this->getDataGenerator()->create_user();

        $this->assertSame(['course'], array_keys($this->visible_to((int) $enrolled->id)));
        $this->assertSame([], $this->visible_to((int) $other->id));
    }

    public function test_events_are_created_without_a_logged_in_user(): void {
        $this->setUser(0);
        $instance = $this->create_instance();
        $this->assertCount(2, $this->events($instance));
    }
}
