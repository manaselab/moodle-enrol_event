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

use context_course;
use stdClass;

/**
 * Text of an event for calendars and the links to add it to online calendars.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class calendar_links {
    /**
     * Plain text name of the event, taken from the course name.
     *
     * @param stdClass $landing see {@see landing_locator::find()}
     * @return string
     */
    public static function title(stdClass $landing): string {
        return self::plain($landing->course->fullname, $landing);
    }

    /**
     * Plain text details: summary, landing page link and, when allowed, the meeting link.
     *
     * @param stdClass $landing see {@see landing_locator::find()}
     * @param bool $includemeeting whether the meeting URL may be included
     * @return string
     */
    public static function details(stdClass $landing, bool $includemeeting): string {
        $lines = [];
        $summary = self::plain((string) $landing->event->summary, $landing);
        if ($summary !== '') {
            $lines[] = $summary;
        }
        $lines[] = self::landing_url($landing);
        $meeting = trim((string) $landing->event->meetingurl);
        if ($includemeeting && $meeting !== '' && self::has_meeting($landing)) {
            $lines[] = get_string('meetinglink', 'enrol_event') . ': ' . $meeting;
        }
        return implode("\n", $lines);
    }

    /**
     * Plain text location. The meeting URL is used for online events only when allowed.
     *
     * @param stdClass $landing see {@see landing_locator::find()}
     * @param bool $includemeeting whether the meeting URL may be included
     * @return string empty when there is nothing to show
     */
    public static function location(stdClass $landing, bool $includemeeting): string {
        $modality = (int) $landing->event->modality;
        if ($modality !== \enrol_event_plugin::MODALITY_ONLINE) {
            $place = self::plain((string) $landing->event->location, $landing);
            if ($place !== '') {
                return $place;
            }
        }
        $meeting = trim((string) $landing->event->meetingurl);
        if ($includemeeting && $meeting !== '' && self::has_meeting($landing)) {
            return $meeting;
        }
        return '';
    }

    /**
     * Absolute URL of the landing page.
     *
     * @param stdClass $landing see {@see landing_locator::find()}
     * @return string
     */
    public static function landing_url(stdClass $landing): string {
        $plugin = enrol_get_plugin('event');
        return $plugin->get_landing_url((int) $landing->instance->id)->out(false);
    }

    /**
     * Link to add the event to Google Calendar. It never carries the meeting URL.
     *
     * @param stdClass $landing see {@see landing_locator::find()}
     * @return string
     */
    public static function google(stdClass $landing): string {
        $params = [
            'action' => 'TEMPLATE',
            'text' => self::title($landing),
            'dates' => gmdate('Ymd\THis\Z', (int) $landing->event->timestart) . '/' .
                gmdate('Ymd\THis\Z', (int) $landing->event->timeend),
            'details' => self::details($landing, false),
        ];
        $location = self::location($landing, false);
        if ($location !== '') {
            $params['location'] = $location;
        }
        return 'https://calendar.google.com/calendar/render?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Link to add the event to Outlook on the web. It never carries the meeting URL.
     *
     * @param stdClass $landing see {@see landing_locator::find()}
     * @return string
     */
    public static function outlook(stdClass $landing): string {
        $params = [
            'path' => '/calendar/action/compose',
            'rru' => 'addevent',
            'subject' => self::title($landing),
            'startdt' => gmdate('Y-m-d\TH:i:s\Z', (int) $landing->event->timestart),
            'enddt' => gmdate('Y-m-d\TH:i:s\Z', (int) $landing->event->timeend),
            'body' => self::details($landing, false),
        ];
        $location = self::location($landing, false);
        if ($location !== '') {
            $params['location'] = $location;
        }
        return 'https://outlook.live.com/calendar/0/deeplink/compose?' .
            http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Whether the event has an online part.
     *
     * @param stdClass $landing
     * @return bool
     */
    private static function has_meeting(stdClass $landing): bool {
        return (int) $landing->event->modality !== \enrol_event_plugin::MODALITY_ONSITE;
    }

    /**
     * Filters a text (multilang) and reduces it to plain text.
     *
     * @param string $text
     * @param stdClass $landing
     * @return string
     */
    private static function plain(string $text, stdClass $landing): string {
        $context = context_course::instance($landing->course->id);
        $text = format_string($text, true, ['context' => $context, 'escape' => false]);
        return trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
