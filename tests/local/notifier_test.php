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
 * Tests for the registration messages.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \enrol_event\local\notifier
 * @covers     \enrol_event\observer
 */
final class notifier_test extends \advanced_testcase {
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
        // Messages of a disabled enrolment plugin are not delivered.
        \core\plugininfo\enrol::enable_plugin('event', 1);
        \cache::make('enrol_event', 'ratelimit')->purge();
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
     * @param array $record user fields
     * @return \stdClass
     */
    private function create_user(array $record = []): \stdClass {
        return $this->getDataGenerator()->create_user($record + ['firstname' => 'Ada']);
    }

    /**
     * Returns the captured messages of a type.
     *
     * @param \phpunit_message_sink $sink
     * @param string|null $type message provider, null for all
     * @return \stdClass[]
     */
    private function messages(\phpunit_message_sink $sink, ?string $type = null): array {
        return array_values(array_filter(
            $sink->get_messages(),
            static fn($message) => $type === null || $message->eventtype === $type
        ));
    }

    /**
     * Returns the decoded text/calendar part of a captured email.
     *
     * @param \stdClass $email entry of the email sink
     * @return string empty when the email has no calendar part
     */
    private function calendar_part(\stdClass $email): string {
        $found = preg_match(
            '/Content-Type: text\/calendar[^\r\n]*\r?\nContent-Transfer-Encoding: quoted-printable\r?\n\r?\n(.*?)\r?\n--b1=/s',
            $email->body,
            $matches
        );
        return $found ? quoted_printable_decode($matches[1]) : '';
    }

    public function test_registering_sends_the_confirmation(): void {
        $instance = $this->create_instance();
        $user = $this->create_user();
        $sink = $this->redirectMessages();

        registration_manager::register((int) $instance->id, (int) $user->id, [], true);

        $messages = $this->messages($sink);
        $this->assertCount(1, $messages);
        $message = $messages[0];
        $this->assertSame(notifier::CONFIRMED, $message->eventtype);
        $this->assertSame('enrol_event', $message->component);
        $this->assertEquals($user->id, $message->useridto);
        $this->assertEquals(\core_user::get_noreply_user()->id, $message->useridfrom);
        $this->assertSame('Registration confirmed: Spring meetup', $message->subject);
        $this->assertStringContainsString('Hello Ada', $message->fullmessage);
        $this->assertStringContainsString(self::MEETING, $message->fullmessage);
        $this->assertStringContainsString(self::MEETING, $message->fullmessagehtml);
        $this->assertStringContainsString('<a href="' . self::MEETING . '">', $message->fullmessagehtml);
        $cancelurl = (new \moodle_url('/enrol/event/cancel.php', ['enrolid' => $instance->id]))->out(false);
        $this->assertStringContainsString($cancelurl, $message->fullmessage);
        $this->assertStringContainsString($cancelurl, $message->fullmessagehtml);
        $this->assertSame(
            enrol_get_plugin('event')->get_landing_url((int) $instance->id)->out(false),
            $message->contexturl
        );
    }

    public function test_confirmation_uses_the_text_of_the_instance(): void {
        global $DB;

        $instance = $this->create_instance([
            'emailsubject' => 'See you, {firstname}: {eventname}',
            'emailbody' => '<p>Join at {meetingurl}. Cancel: {cancelurl}.</p><p>Location: {location}</p>',
            'emailbodyformat' => FORMAT_HTML,
        ]);
        $body = '<p>Join at {meetingurl}. Cancel: {cancelurl}. {unknown}</p><p>Location: {location}</p>';
        $DB->set_field('enrol_event', 'emailbody', $body, ['enrolid' => $instance->id]);
        $user = $this->create_user(['firstname' => 'Tom & Jerry']);
        $sink = $this->redirectMessages();

        registration_manager::register((int) $instance->id, (int) $user->id, [], true);

        $message = $this->messages($sink, notifier::CONFIRMED)[0];
        $this->assertSame('See you, Tom & Jerry: Spring meetup', $message->subject);
        $this->assertStringContainsString('Join at ' . self::MEETING . '. Cancel:', $message->fullmessage);
        $this->assertStringContainsString('{unknown}', $message->fullmessage);
        $this->assertStringNotContainsString('Hello', $message->fullmessage);
        $this->assertStringNotContainsString('Location', $message->fullmessage);
    }

    public function test_empty_instance_text_falls_back_to_the_defaults(): void {
        global $DB;

        $instance = $this->create_instance();
        $DB->set_field('enrol_event', 'emailsubject', '', ['enrolid' => $instance->id]);
        $DB->set_field('enrol_event', 'emailbody', null, ['enrolid' => $instance->id]);
        $user = $this->create_user();
        $sink = $this->redirectMessages();

        registration_manager::register((int) $instance->id, (int) $user->id, [], true);

        $message = $this->messages($sink)[0];
        $this->assertSame('Registration confirmed: Spring meetup', $message->subject);
        $this->assertStringContainsString('Your registration for Spring meetup is confirmed.', $message->fullmessage);
    }

    /**
     * Local time of 2100-01-01 00:00 UTC in some timezones.
     *
     * @return array
     */
    public static function timezone_provider(): array {
        return [
            'Tokyo' => ['Asia/Tokyo', '09:00 - 10:00'],
            'New York' => ['America/New_York', '19:00 - 20:00'],
            'UTC' => ['UTC', '00:00 - 01:00'],
        ];
    }

    /**
     * Checks the time of the event in the timezone of the event.
     *
     * @param string $timezone
     * @param string $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('timezone_provider')]
    public function test_the_time_is_shown_in_the_event_timezone(string $timezone, string $expected): void {
        $instance = $this->create_instance(['timezone' => $timezone]);
        $user = $this->create_user(['timezone' => 'Pacific/Auckland']);
        $sink = $this->redirectMessages();

        registration_manager::register((int) $instance->id, (int) $user->id, [], true);

        $message = $this->messages($sink)[0];
        $this->assertStringContainsString($expected, $message->fullmessage);
        $this->assertStringContainsString('(' . \core_date::get_localised_timezone($timezone) . ')', $message->fullmessage);
    }

    public function test_waiting_list_message_has_no_meeting_url(): void {
        $instance = $this->create_instance(['maxplaces' => 1]);
        [$first, $second] = [$this->create_user(), $this->create_user()];
        $sink = $this->redirectMessages();

        registration_manager::register((int) $instance->id, (int) $first->id, [], true);
        registration_manager::register((int) $instance->id, (int) $second->id, [], true);

        $this->assertCount(1, $this->messages($sink, notifier::CONFIRMED));
        $waiting = $this->messages($sink, notifier::WAITLISTED);
        $this->assertCount(1, $waiting);
        $this->assertEquals($second->id, $waiting[0]->useridto);
        $this->assertSame('You are on the waiting list: Spring meetup', $waiting[0]->subject);
        $this->assertStringNotContainsString(self::MEETING, $waiting[0]->fullmessage);
        $this->assertStringNotContainsString(self::MEETING, $waiting[0]->fullmessagehtml);
        $this->assertStringContainsString('enrol/event/cancel.php?enrolid=' . $instance->id, $waiting[0]->fullmessage);
    }

    public function test_cancelling_sends_the_cancellation_and_promotes_the_next_user(): void {
        $instance = $this->create_instance(['maxplaces' => 1]);
        [$first, $second] = [$this->create_user(), $this->create_user()];
        registration_manager::register((int) $instance->id, (int) $first->id, [], true);
        registration_manager::register((int) $instance->id, (int) $second->id, [], true);
        $sink = $this->redirectMessages();

        registration_manager::cancel_own((int) $instance->id, (int) $first->id);

        $this->assertCount(2, $this->messages($sink));
        $cancelled = $this->messages($sink, notifier::CANCELLED);
        $this->assertCount(1, $cancelled);
        $this->assertEquals($first->id, $cancelled[0]->useridto);
        $this->assertSame('Registration cancelled: Spring meetup', $cancelled[0]->subject);
        $this->assertStringNotContainsString(self::MEETING, $cancelled[0]->fullmessage);
        $this->assertStringNotContainsString('cancel.php', $cancelled[0]->fullmessage);

        $promoted = $this->messages($sink, notifier::PROMOTED);
        $this->assertCount(1, $promoted);
        $this->assertEquals($second->id, $promoted[0]->useridto);
        $this->assertStringContainsString(self::MEETING, $promoted[0]->fullmessage);
        $this->assertStringContainsString('enrol/event/cancel.php?enrolid=' . $instance->id, $promoted[0]->fullmessage);
    }

    public function test_unenrolling_by_a_manager_sends_the_cancellation(): void {
        $instance = $this->create_instance();
        $user = $this->create_user();
        registration_manager::register((int) $instance->id, (int) $user->id, [], true);
        $sink = $this->redirectMessages();

        enrol_get_plugin('event')->unenrol_user($instance, (int) $user->id);

        $messages = $this->messages($sink);
        $this->assertCount(1, $messages);
        $this->assertSame(notifier::CANCELLED, $messages[0]->eventtype);
        $this->assertEquals($user->id, $messages[0]->useridto);
    }

    public function test_raising_the_places_notifies_each_promoted_user_once(): void {
        global $DB;

        $instance = $this->create_instance(['maxplaces' => 1]);
        [$first, $second, $third] = [$this->create_user(), $this->create_user(), $this->create_user()];
        foreach ([$first, $second, $third] as $user) {
            registration_manager::register((int) $instance->id, (int) $user->id, [], true);
        }
        $DB->set_field('enrol_event', 'maxplaces', 3, ['enrolid' => $instance->id]);
        $sink = $this->redirectMessages();

        waitlist_manager::promote_available((int) $instance->id);

        $promoted = $this->messages($sink, notifier::PROMOTED);
        $this->assertCount(2, $promoted);
        $this->assertEqualsCanonicalizing([$second->id, $third->id], array_column($promoted, 'useridto'));
        $this->assertCount(2, $this->messages($sink));
    }

    public function test_nothing_is_sent_when_the_registration_changed_meanwhile(): void {
        $instance = $this->create_instance();
        $user = $this->create_user();
        $reg = registration_manager::register((int) $instance->id, (int) $user->id, [], true);
        registration_manager::cancel((int) $instance->id, (int) $user->id, (int) $user->id);
        $sink = $this->redirectMessages();

        $this->assertFalse(notifier::send(notifier::CONFIRMED, (int) $reg->id));
        $this->assertFalse(notifier::send(notifier::REMINDER, (int) $reg->id));
        $this->assertFalse(notifier::send(notifier::WAITLISTED, (int) $reg->id));
        $this->assertSame([], $sink->get_messages());
    }

    public function test_nothing_is_sent_to_a_suspended_or_deleted_user(): void {
        global $DB;

        $instance = $this->create_instance();
        $suspended = $this->create_user(['suspended' => 1]);
        $deleted = $this->create_user();
        $regs = [];
        foreach ([$suspended, $deleted] as $user) {
            $regs[] = $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_registration([
                'enrolid' => $instance->id,
                'userid' => $user->id,
            ]);
        }
        $DB->set_field('user', 'deleted', 1, ['id' => $deleted->id]);
        $sink = $this->redirectMessages();

        foreach ($regs as $reg) {
            $this->assertFalse(notifier::send(notifier::CONFIRMED, (int) $reg->id));
        }
        $this->assertSame([], $sink->get_messages());
    }

    public function test_unknown_message_is_a_coding_error(): void {
        $this->expectException(\coding_exception::class);
        notifier::send('other', 1);
    }

    public function test_meeting_url_is_only_given_to_registered_users(): void {
        $instance = $this->create_instance(['modality' => \enrol_event_plugin::MODALITY_HYBRID, 'location' => 'Room 4']);
        $landing = landing_locator::find((int) $instance->id);
        $user = $this->create_user();

        $registered = notifier::get_values($landing, $user, true);
        $other = notifier::get_values($landing, $user, false);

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

        $values = notifier::get_values($landing, $this->create_user(), true);

        $this->assertSame('', $values['meetingurl']);
        $this->assertSame('Main hall', $values['location']);
    }

    public function test_render_escapes_html_and_leaves_unknown_placeholders(): void {
        $values = ['firstname' => '<b>Ada</b>', 'cancelurl' => 'https://example.com/c?a=1&b=2', 'meetingurl' => ''];
        $text = '{firstname} {cancelurl} [{meetingurl}] {other} {firstname';

        $url = 'https://example.com/c?a=1&amp;b=2';
        $this->assertSame(
            '&lt;b&gt;Ada&lt;/b&gt; <a href="' . $url . '">' . $url . '</a> [] {other} {firstname',
            notifier::render($text, $values, true)
        );
        $this->assertSame(
            '&lt;b&gt;Ada&lt;/b&gt; https://example.com/c?a=1&amp;b=2 [] {other} {firstname',
            notifier::render($text, $values, true, false)
        );
        $this->assertSame(
            '<b>Ada</b> https://example.com/c?a=1&b=2 [] {other} {firstname',
            notifier::render($text, $values, false)
        );
    }

    public function test_render_drops_a_label_whose_value_is_empty(): void {
        $text = '<p>Hi</p><p>Location: {location}</p><p>Link: {link}</p><p>Note {location}, see you</p>';

        $this->assertSame(
            '<p>Hi</p><p>Link: x</p><p>Note , see you</p>',
            notifier::render($text, ['location' => '', 'link' => 'x'], true)
        );
        $this->assertSame(
            '<p>Hi</p><p>Location: Hall</p><p>Link: x</p><p>Note Hall, see you</p>',
            notifier::render($text, ['location' => 'Hall', 'link' => 'x'], true)
        );
    }

    public function test_the_language_of_the_session_is_restored(): void {
        global $SESSION;

        $instance = $this->create_instance();
        $user = $this->create_user(['lang' => 'en']);
        $reg = $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_registration([
            'enrolid' => $instance->id,
            'userid' => $user->id,
        ]);
        $SESSION->forcelang = '';
        $this->redirectMessages();

        $this->assertTrue(notifier::send(notifier::CONFIRMED, (int) $reg->id));

        $this->assertSame('', $SESSION->forcelang ?? '');
    }

    public function test_the_confirmation_carries_the_calendar_file_and_it_is_removed(): void {
        global $DB;

        unset_config('noemailever');
        $instance = $this->create_instance(['slug' => 'spring-meetup']);
        $user = $this->create_user();
        $sink = $this->redirectEmails();

        registration_manager::register((int) $instance->id, (int) $user->id, [], true);

        $emails = $sink->get_messages();
        $this->assertCount(1, $emails);
        $ical = $this->calendar_part($emails[0]);
        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\n", $ical);
        $this->assertStringContainsString("DTSTART:21000101T000000Z\r\n", $ical);
        $this->assertStringContainsString("DTEND:21000101T010000Z\r\n", $ical);
        $this->assertStringContainsString('SUMMARY:Spring meetup', $ical);
        $this->assertStringContainsString('LOCATION:' . str_replace([',', ';'], ['\,', '\;'], self::MEETING), $ical);
        $this->assertStringContainsString("END:VEVENT\r\nEND:VCALENDAR\r\n", $ical);
        $this->assertSame(0, $DB->count_records('files', ['component' => 'enrol_event', 'filearea' => 'attachment']));
    }

    public function test_the_promotion_carries_the_calendar_file_and_the_waiting_message_does_not(): void {
        global $DB;

        unset_config('noemailever');
        $instance = $this->create_instance(['maxplaces' => 1]);
        [$first, $second] = [$this->create_user(), $this->create_user()];
        registration_manager::register((int) $instance->id, (int) $first->id, [], true);
        $sink = $this->redirectEmails();

        registration_manager::register((int) $instance->id, (int) $second->id, [], true);
        $emails = $sink->get_messages();
        $this->assertCount(1, $emails);
        $this->assertSame('', $this->calendar_part($emails[0]));
        $sink->clear();

        registration_manager::cancel((int) $instance->id, (int) $first->id, (int) $first->id);

        $byrecipient = [];
        foreach ($sink->get_messages() as $email) {
            $byrecipient[$email->to] = $email;
        }
        $this->assertCount(2, $byrecipient);
        $this->assertStringContainsString('BEGIN:VEVENT', $this->calendar_part($byrecipient[$second->email]));
        $this->assertSame('', $this->calendar_part($byrecipient[$first->email]));
        $this->assertSame(0, $DB->count_records('files', ['component' => 'enrol_event', 'filearea' => 'attachment']));
    }
}
