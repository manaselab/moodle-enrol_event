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

use stdClass;

/**
 * Builds the iCalendar (RFC 5545) file of an event.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ics_generator {
    /** @var int Longest content line in octets, line break excluded. */
    public const LINE_LIMIT = 75;

    /**
     * Builds the public calendar file of an event, without the meeting URL.
     *
     * @param stdClass $landing see {@see landing_locator::find()}
     * @return string
     */
    public static function for_landing(stdClass $landing): string {
        return self::build_for_landing($landing, false);
    }

    /**
     * Builds the calendar file of an event for a registered user, with the meeting URL.
     *
     * @param stdClass $landing see {@see landing_locator::find()}
     * @return string
     */
    public static function for_registered(stdClass $landing): string {
        return self::build_for_landing($landing, true);
    }

    /**
     * Builds the calendar file of an event.
     *
     * @param stdClass $landing see {@see landing_locator::find()}
     * @param bool $includemeeting whether the meeting URL may be written
     * @return string
     */
    private static function build_for_landing(stdClass $landing, bool $includemeeting): string {
        global $CFG;

        $host = (string) parse_url($CFG->wwwroot, PHP_URL_HOST);
        return self::build([
            'uid' => 'enrol-event-' . $landing->instance->id . '@' . $host,
            'stamp' => (int) ($landing->event->timemodified ?: $landing->event->timecreated),
            'start' => (int) $landing->event->timestart,
            'end' => (int) $landing->event->timeend,
            'summary' => calendar_links::title($landing),
            'description' => calendar_links::details($landing, $includemeeting),
            'location' => calendar_links::location($landing, $includemeeting),
            'url' => calendar_links::landing_url($landing),
        ]);
    }

    /**
     * Builds a calendar with one event.
     *
     * @param array $event uid, stamp, start and end (timestamps), summary, description, location and url (optional)
     * @return string CRLF separated lines, with a final CRLF
     */
    public static function build(array $event): string {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//enrol_event//Moodle//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:' . self::escape_text((string) $event['uid']),
            'DTSTAMP:' . self::format_utc((int) $event['stamp']),
            'DTSTART:' . self::format_utc((int) $event['start']),
            'DTEND:' . self::format_utc((int) $event['end']),
            'SUMMARY:' . self::escape_text((string) $event['summary']),
        ];
        foreach (['description' => 'DESCRIPTION', 'location' => 'LOCATION'] as $key => $name) {
            if (($event[$key] ?? '') !== '') {
                $lines[] = $name . ':' . self::escape_text((string) $event[$key]);
            }
        }
        if (($event['url'] ?? '') !== '') {
            $lines[] = 'URL:' . preg_replace('/[\x00-\x20\x7F]/', '', (string) $event['url']);
        }
        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map([self::class, 'fold_line'], $lines)) . "\r\n";
    }

    /**
     * Formats a timestamp as a UTC date-time.
     *
     * @param int $timestamp
     * @return string for example 20270105T090000Z
     */
    public static function format_utc(int $timestamp): string {
        return gmdate('Ymd\THis\Z', $timestamp);
    }

    /**
     * Escapes a TEXT value: backslash, semicolon, comma and line breaks.
     *
     * @param string $text
     * @return string
     */
    public static function escape_text(string $text): string {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);
        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\;', '\,', '\n'], $text);
    }

    /**
     * Folds a content line at 75 octets, never inside a UTF-8 character.
     *
     * @param string $line a line without line break
     * @return string the line, with CRLF and a space between the parts
     */
    public static function fold_line(string $line): string {
        $output = '';
        $current = '';
        $length = 0;
        foreach (mb_str_split($line, 1, 'UTF-8') as $char) {
            $size = strlen($char);
            if ($length + $size > self::LINE_LIMIT) {
                $output .= $current . "\r\n";
                $current = ' ';
                $length = 1;
            }
            $current .= $char;
            $length += $size;
        }
        return $output . $current;
    }
}
