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
 * Tests for the .ics generator.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \enrol_event\local\ics_generator
 * @covers     \enrol_event\local\calendar_links
 */
final class ics_generator_test extends \advanced_testcase {
    /** @var int 2027-01-05 09:00:00 UTC */
    private const START = 1799139600;

    /**
     * Creates an event and returns its landing data.
     *
     * @param array $record instance fields
     * @return \stdClass
     */
    private function create_landing(array $record = []): \stdClass {
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Spring, meetup; 2027']);
        $generator = $this->getDataGenerator()->get_plugin_generator('enrol_event');
        $instance = $generator->create_instance($record + [
            'courseid' => $course->id,
            'timestart' => self::START,
            'timeend' => self::START + HOURSECS,
            'timezone' => 'Europe/Madrid',
            'modality' => \enrol_event_plugin::MODALITY_HYBRID,
            'location' => 'Main hall',
            'meetingurl' => 'https://meet.example.com/secret-room',
            'summary' => 'Talks',
        ]);
        return landing_locator::find((int) $instance->id);
    }

    public function test_escape_text(): void {
        $this->assertSame('a\\\\b\;c\\,d\\ne\\nf', ics_generator::escape_text("a\\b;c,d\ne\r\nf"));
        $this->assertSame('ab', ics_generator::escape_text("a\x00\x07b"));
    }

    public function test_format_utc(): void {
        $this->assertSame('20270105T090000Z', ics_generator::format_utc(self::START));
    }

    public function test_fold_line_limits_octets(): void {
        $line = 'DESCRIPTION:' . str_repeat('a', 200);
        $folded = ics_generator::fold_line($line);
        $parts = explode("\r\n", $folded);
        foreach ($parts as $part) {
            $this->assertLessThanOrEqual(75, strlen($part));
        }
        $this->assertSame(75, strlen($parts[0]));
        $this->assertStringStartsWith(' ', $parts[1]);
        $this->assertSame($line, str_replace("\r\n ", '', $folded));
    }

    public function test_fold_line_keeps_short_line(): void {
        $this->assertSame('SUMMARY:Short', ics_generator::fold_line('SUMMARY:Short'));
    }

    public function test_fold_line_never_splits_multibyte_characters(): void {
        $line = 'SUMMARY:' . str_repeat('é', 100) . str_repeat('€', 40);
        $folded = ics_generator::fold_line($line);
        foreach (explode("\r\n", $folded) as $part) {
            $this->assertLessThanOrEqual(75, strlen($part));
            $this->assertTrue(mb_check_encoding($part, 'UTF-8'));
        }
        $this->assertSame($line, str_replace("\r\n ", '', $folded));
    }

    public function test_build_structure(): void {
        $ics = ics_generator::build([
            'uid' => 'uid-1@example.com',
            'stamp' => self::START - DAYSECS,
            'start' => self::START,
            'end' => self::START + HOURSECS,
            'summary' => 'Hello, world',
            'description' => "Line 1\nLine 2",
            'location' => '',
            'url' => 'https://example.com/enrol/event/view.php?id=1&x=2',
        ]);

        $this->assertStringEndsWith("\r\n", $ics);
        $this->assertStringNotContainsString("\n\n", $ics);
        $this->assertSame(0, preg_match('/(?<!\r)\n/', $ics));
        $lines = explode("\r\n", rtrim($ics, "\r\n"));
        $this->assertSame('BEGIN:VCALENDAR', $lines[0]);
        $this->assertSame('END:VCALENDAR', end($lines));
        $this->assertContains('VERSION:2.0', $lines);
        $this->assertContains('UID:uid-1@example.com', $lines);
        $this->assertContains('DTSTAMP:20270104T090000Z', $lines);
        $this->assertContains('DTSTART:20270105T090000Z', $lines);
        $this->assertContains('DTEND:20270105T100000Z', $lines);
        $this->assertContains('SUMMARY:Hello\, world', $lines);
        $this->assertContains('DESCRIPTION:Line 1\nLine 2', $lines);
        $this->assertContains('URL:https://example.com/enrol/event/view.php?id=1&x=2', $lines);
        $this->assertEmpty(array_filter($lines, fn($line) => str_starts_with($line, 'LOCATION')));
    }

    public function test_for_landing_has_no_meeting_url_and_a_stable_uid(): void {
        $this->resetAfterTest();
        $landing = $this->create_landing();

        $ics = ics_generator::for_landing($landing);
        $unfolded = str_replace("\r\n ", '', $ics);

        $this->assertStringNotContainsString('secret-room', $unfolded);
        $this->assertStringContainsString('SUMMARY:Spring\, meetup\; 2027', $unfolded);
        $this->assertStringContainsString('LOCATION:Main hall', $unfolded);
        $this->assertStringContainsString('DTSTART:20270105T090000Z', $unfolded);
        $this->assertStringContainsString('DTEND:20270105T100000Z', $unfolded);
        $this->assertStringContainsString('UID:enrol-event-' . $landing->instance->id . '@www.example.com', $unfolded);
        $this->assertStringContainsString('view.php?id=' . $landing->instance->id, $unfolded);
        $this->assertSame($ics, ics_generator::for_landing($landing));
    }

    public function test_for_landing_with_meeting_for_registered_copy(): void {
        $this->resetAfterTest();
        $landing = $this->create_landing();

        $unfolded = str_replace("\r\n ", '', ics_generator::for_landing($landing, true));
        $this->assertStringContainsString('secret-room', $unfolded);
    }

    public function test_online_event_without_meeting_has_no_location(): void {
        $this->resetAfterTest();
        $landing = $this->create_landing(['modality' => \enrol_event_plugin::MODALITY_ONLINE]);

        $this->assertStringNotContainsString('LOCATION', ics_generator::for_landing($landing));
        $this->assertStringNotContainsString('Main hall', ics_generator::for_landing($landing, true));
        $withmeeting = ics_generator::for_landing($landing, true);
        $this->assertStringContainsString('LOCATION:https://meet.example.com/secret-room', $withmeeting);
    }

    public function test_calendar_links_never_carry_the_meeting_url(): void {
        $this->resetAfterTest();
        $landing = $this->create_landing();

        $google = calendar_links::google($landing);
        $this->assertStringStartsWith('https://calendar.google.com/calendar/render?', $google);
        $this->assertStringContainsString('dates=20270105T090000Z%2F20270105T100000Z', $google);
        $this->assertStringNotContainsString('secret-room', rawurldecode($google));

        $outlook = calendar_links::outlook($landing);
        $this->assertStringStartsWith('https://outlook.live.com/calendar/0/deeplink/compose?', $outlook);
        $this->assertStringContainsString('startdt=2027-01-05T09%3A00%3A00Z', $outlook);
        $this->assertStringNotContainsString('secret-room', rawurldecode($outlook));
    }

    public function test_multilang_title_is_plain_text(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Tom &amp; <b>Jerry</b>']);
        $instance = $this->getDataGenerator()->get_plugin_generator('enrol_event')
            ->create_instance(['courseid' => $course->id]);
        $landing = landing_locator::find((int) $instance->id);

        $this->assertSame('Tom & Jerry', calendar_links::title($landing));
    }
}
