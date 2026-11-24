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
 * Tests for the placeholders of the registration messages.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \enrol_event\local\message_template
 */
final class message_template_test extends \advanced_testcase {
    /** @var int Event start used by the tests: 2100-01-01 00:00 UTC. */
    private const START = 4102444800;

    /** @var string Meeting URL of the test events. */
    private const MEETING = 'https://meet.example.com/room-1';

    #[\Override]
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/enrol/event/lib.php');
    }

    /**
     * Creates a course with an event instance.
     *
     * @param array $record instance fields
     * @return \stdClass the enrol instance
     */
    private function create_instance(array $record = []): \stdClass {
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Spring meetup']);
        return $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_instance($record + [
            'courseid' => $course->id,
            'timestart' => self::START,
            'timeend' => self::START + HOURSECS,
            'timezone' => 'Asia/Tokyo',
            'modality' => \enrol_event_plugin::MODALITY_ONLINE,
            'meetingurl' => self::MEETING,
            'maxplaces' => 0,
            'waitlist' => 1,
        ]);
    }

    /**
     * Creates a user.
     *
     * @return \stdClass
     */
    private function create_user(): \stdClass {
        return $this->getDataGenerator()->create_user(['firstname' => 'Ada']);
    }

    public function test_meeting_url_is_only_given_to_registered_users(): void {
        $instance = $this->create_instance(['modality' => \enrol_event_plugin::MODALITY_HYBRID, 'location' => 'Room 4']);
        $landing = landing_locator::find((int) $instance->id);
        $user = $this->create_user();

        $registered = message_template::get_values($landing, $user, true);
        $other = message_template::get_values($landing, $user, false);

        $this->assertSame(self::MEETING, $registered['meetingurl']);
        $this->assertSame('', $other['meetingurl']);
        $this->assertSame('Room 4', $registered['location']);
        $this->assertSame('Room 4', $other['location']);
        $this->assertSame('Spring meetup', $registered['eventname']);
        $this->assertSame('Ada', $registered['firstname']);
    }

    public function test_on_site_events_have_no_meeting_url(): void {
        $instance = $this->create_instance(['modality' => \enrol_event_plugin::MODALITY_ONSITE, 'location' => 'Main hall']);
        $landing = landing_locator::find((int) $instance->id);

        $values = message_template::get_values($landing, $this->create_user(), true);

        $this->assertSame('', $values['meetingurl']);
        $this->assertSame('Main hall', $values['location']);
    }

    public function test_render_escapes_html_and_leaves_unknown_placeholders(): void {
        $values = ['firstname' => '<b>Ada</b>', 'cancelurl' => 'https://example.com/c?a=1&b=2', 'meetingurl' => ''];
        $text = '{firstname} {cancelurl} [{meetingurl}] {other} {firstname';

        $url = 'https://example.com/c?a=1&amp;b=2';
        $this->assertSame(
            '&lt;b&gt;Ada&lt;/b&gt; <a href="' . $url . '">' . $url . '</a> [] {other} {firstname',
            message_template::render($text, $values, true)
        );
        $this->assertSame(
            '&lt;b&gt;Ada&lt;/b&gt; https://example.com/c?a=1&amp;b=2 [] {other} {firstname',
            message_template::render_without_links($text, $values)
        );
        $this->assertSame(
            '<b>Ada</b> https://example.com/c?a=1&b=2 [] {other} {firstname',
            message_template::render($text, $values, false)
        );
    }

    public function test_render_drops_a_label_whose_value_is_empty(): void {
        $text = '<p>Hi</p><p>Location: {location}</p><p>Link: {link}</p><p>Note {location}, see you</p>';

        $this->assertSame(
            '<p>Hi</p><p>Link: x</p><p>Note , see you</p>',
            message_template::render($text, ['location' => '', 'link' => 'x'], true)
        );
        $this->assertSame(
            '<p>Hi</p><p>Location: Hall</p><p>Link: x</p><p>Note Hall, see you</p>',
            message_template::render($text, ['location' => 'Hall', 'link' => 'x'], true)
        );
    }
}
