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

use core_date;
use moodle_url;
use stdClass;

/**
 * Placeholders of the registration messages and their replacement in a text.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class message_template {
    /** @var string[] Placeholders that are links. */
    private const URLS = ['meetingurl', 'cancelurl', 'landingurl'];

    /**
     * Returns the values of the placeholders for a recipient, as plain text.
     *
     * Call it with the language of the recipient forced, see {@see notifier::send()}.
     *
     * @param stdClass $landing see {@see landing_locator::find()}
     * @param stdClass $user recipient
     * @param bool $registered whether the recipient holds a place, the only case where the meeting URL is given
     * @return string[] placeholder name => value
     */
    public static function get_values(stdClass $landing, stdClass $user, bool $registered): array {
        $event = $landing->event;
        $meeting = trim((string) $event->meetingurl);
        $hasmeeting = $registered && $meeting !== '' && (int) $event->modality !== \enrol_event_plugin::MODALITY_ONSITE;

        return [
            'firstname' => (string) $user->firstname,
            'eventname' => calendar_links::title($landing),
            'eventdate' => self::format_date($event, $user),
            'location' => calendar_links::location($landing, false),
            'meetingurl' => $hasmeeting ? $meeting : '',
            'cancelurl' => (new moodle_url('/enrol/event/cancel.php', ['enrolid' => $landing->instance->id]))->out(false),
            'landingurl' => calendar_links::landing_url($landing),
        ];
    }

    /**
     * Replaces the placeholders of a text. Unknown ones are left as they are.
     *
     * With HTML, a paragraph made only of a label and an empty placeholder is removed.
     *
     * @param string $text
     * @param string[] $values placeholder name => plain text value
     * @param bool $html true when $text is HTML: values are escaped
     * @return string
     */
    public static function render(string $text, array $values, bool $html): string {
        return self::replace($text, $values, $html, true);
    }

    /**
     * Same as {@see self::render()} for HTML, with the URLs left as escaped text.
     *
     * @param string $text HTML
     * @param string[] $values placeholder name => plain text value
     * @return string
     */
    public static function render_without_links(string $text, array $values): string {
        return self::replace($text, $values, true, false);
    }

    /**
     * Replaces the placeholders of a text.
     *
     * @param string $text
     * @param string[] $values placeholder name => plain text value
     * @param bool $html true when $text is HTML: values are escaped
     * @param bool $links with $html, whether the URLs become anchors
     * @return string
     */
    private static function replace(string $text, array $values, bool $html, bool $links): string {
        if ($html) {
            // A paragraph that is only a label and an empty placeholder, such as "Location: {location}", is dropped.
            foreach (array_keys($values, '', true) as $name) {
                $text = preg_replace('#<p>[^<{}]*\{' . preg_quote($name, '#') . '\}\s*</p>#u', '', $text);
            }
        }
        return preg_replace_callback('/\{([a-z]+)\}/', static function (array $match) use ($values, $html, $links): string {
            if (!array_key_exists($match[1], $values)) {
                return $match[0];
            }
            $value = $values[$match[1]];
            if (!$html) {
                return $value;
            }
            $escaped = s($value);
            if ($links && $value !== '' && in_array($match[1], self::URLS, true)) {
                return '<a href="' . $escaped . '">' . $escaped . '</a>';
            }
            return $escaped;
        }, $text);
    }

    /**
     * Formats the date and time of the event in the event timezone, with the name of the timezone.
     *
     * @param stdClass $event enrol_event row
     * @param stdClass $user recipient, used when the event has no timezone
     * @return string
     */
    private static function format_date(stdClass $event, stdClass $user): string {
        $timezone = (string) $event->timezone;
        if ($timezone === '' || $timezone === '99') {
            $timezone = core_date::get_user_timezone($user);
        }
        $period = \enrol_event\output\landing::format_period((int) $event->timestart, (int) $event->timeend, $timezone);
        return trim($period['date'] . ' ' . $period['time']) . ' (' . core_date::get_localised_timezone($timezone) . ')';
    }
}
