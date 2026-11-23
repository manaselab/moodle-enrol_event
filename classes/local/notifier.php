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
use core\message\message;
use core_date;
use core_user;
use moodle_url;
use stdClass;

/**
 * Sends the messages of an event registration through the Message API.
 *
 * The confirmation uses the subject and body of the instance, the other messages use language
 * strings. All of them share the placeholders {firstname}, {eventname}, {eventdate}, {location},
 * {meetingurl}, {cancelurl} and {landingurl}. The meeting URL is only filled for a registered user,
 * see DESIGN section 5.8. Each message is built in the language of the recipient.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notifier {
    /** @var string Message provider: registration confirmed. */
    public const CONFIRMED = 'registration_confirmed';

    /** @var string Message provider: placed on the waiting list. */
    public const WAITLISTED = 'registration_waitlisted';

    /** @var string Message provider: moved from the waiting list to a place. */
    public const PROMOTED = 'registration_promoted';

    /** @var string Message provider: registration cancelled. */
    public const CANCELLED = 'registration_cancelled';

    /** @var string Message provider: reminder before the event. */
    public const REMINDER = 'event_reminder';

    /** @var int[] Registration status a message is meant for. */
    private const STATUS = [
        self::CONFIRMED => event_status::REG_REGISTERED,
        self::PROMOTED => event_status::REG_REGISTERED,
        self::REMINDER => event_status::REG_REGISTERED,
        self::WAITLISTED => event_status::REG_WAITING,
        self::CANCELLED => event_status::REG_CANCELLED,
    ];

    /** @var string[] Prefix of the language strings of the messages that do not use the instance text. */
    private const STRINGS = [
        self::CANCELLED => 'messagecancelled',
        self::PROMOTED => 'messagepromoted',
        self::REMINDER => 'messagereminder',
        self::WAITLISTED => 'messagewaitlisted',
    ];

    /** @var string[] Messages that carry the calendar file. */
    private const WITH_ICS = [self::CONFIRMED, self::PROMOTED];

    /** @var string[] Placeholders that are links. */
    private const URLS = ['meetingurl', 'cancelurl', 'landingurl'];

    /**
     * Sends a message about a registration.
     *
     * Nothing is sent when the registration no longer has the status the message is about (for
     * example a confirmation for a user who has cancelled since), or when the user is deleted or suspended.
     *
     * @param string $name message provider, one of the class constants
     * @param int $regid enrol_event_reg id
     * @return bool true when the message was handed to the Message API
     */
    public static function send(string $name, int $regid): bool {
        global $DB;

        if (!isset(self::STATUS[$name])) {
            throw new \coding_exception('Unknown message ' . $name);
        }
        $reg = $DB->get_record('enrol_event_reg', ['id' => $regid]);
        if (!$reg || (int) $reg->status !== self::STATUS[$name]) {
            return false;
        }
        $landing = landing_locator::find((int) $reg->enrolid);
        $user = core_user::get_user((int) $reg->userid);
        if (!$landing || !$user || $user->deleted || $user->suspended) {
            return false;
        }

        $previouslang = force_current_language($user->lang);
        try {
            $message = self::build($name, $landing, $user, $reg);
            return self::deliver($message, $name, $landing, $reg);
        } finally {
            force_current_language($previouslang);
        }
    }

    /**
     * Returns the values of the placeholders for a recipient, as plain text.
     *
     * Call it with the language of the recipient forced, see {@see self::send()}.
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
     * @param bool $links with $html, whether the URLs become anchors
     * @return string
     */
    public static function render(string $text, array $values, bool $html, bool $links = true): string {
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

    /**
     * Builds the message.
     *
     * @param string $name message provider
     * @param stdClass $landing see {@see landing_locator::find()}
     * @param stdClass $user recipient
     * @param stdClass $reg registration row
     * @return message
     */
    private static function build(string $name, stdClass $landing, stdClass $user, stdClass $reg): message {
        $context = context_course::instance($landing->course->id);
        $event = $landing->event;
        $values = self::get_values($landing, $user, (int) $reg->status === event_status::REG_REGISTERED);

        $format = FORMAT_HTML;
        if ($name === self::CONFIRMED) {
            $subject = trim((string) $event->emailsubject) !== ''
                ? $event->emailsubject : get_string('defaultemailsubject', 'enrol_event');
            $body = get_string('defaultemailbody', 'enrol_event');
            if (trim((string) $event->emailbody) !== '') {
                $body = $event->emailbody;
                $format = (int) $event->emailbodyformat;
            }
        } else {
            $key = self::STRINGS[$name];
            $subject = get_string($key . 'subject', 'enrol_event');
            $body = get_string($key . 'body', 'enrol_event');
        }

        $subject = format_string($subject, true, ['context' => $context, 'escape' => false]);
        $subject = html_entity_decode(strip_tags($subject), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $subject = trim(preg_replace('/\s+/', ' ', self::render($subject, $values, false)));

        $formatted = format_text($body, $format, ['context' => $context]);
        $html = self::render($formatted, $values, true);

        $message = new message();
        $message->component = 'enrol_event';
        $message->name = $name;
        $message->courseid = $landing->course->id;
        $message->userfrom = core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = $subject;
        $message->fullmessage = html_to_text(self::render($formatted, $values, true, false), 75, false);
        $message->fullmessageformat = FORMAT_HTML;
        $message->fullmessagehtml = $html;
        $message->smallmessage = $subject;
        $message->notification = 1;
        $message->contexturl = $values['landingurl'];
        $message->contexturlname = $values['eventname'];
        return $message;
    }

    /**
     * Attaches the calendar file when the message has one, sends the message and removes the file.
     *
     * @param message $message
     * @param string $name message provider
     * @param stdClass $landing see {@see landing_locator::find()}
     * @param stdClass $reg registration row
     * @return bool
     */
    private static function deliver(message $message, string $name, stdClass $landing, stdClass $reg): bool {
        $file = null;
        if (in_array($name, self::WITH_ICS, true)) {
            $file = self::store_ics($landing, $reg);
            $message->attachment = $file;
            $message->attachname = $file->get_filename();
        }
        try {
            return (bool) message_send($message);
        } finally {
            if ($file) {
                get_file_storage()->delete_area_files($file->get_contextid(), 'enrol_event', 'attachment', $file->get_itemid());
            }
        }
    }

    /**
     * Stores the calendar file, with the meeting URL, for the recipient of a message.
     *
     * The file lives only while the message is sent.
     *
     * @param stdClass $landing see {@see landing_locator::find()}
     * @param stdClass $reg registration row
     * @return \stored_file
     */
    private static function store_ics(stdClass $landing, stdClass $reg): \stored_file {
        $fs = get_file_storage();
        $contextid = context_course::instance($landing->course->id)->id;
        $fs->delete_area_files($contextid, 'enrol_event', 'attachment', $reg->id);
        $slug = trim((string) $landing->event->slug);
        return $fs->create_file_from_string([
            'contextid' => $contextid,
            'component' => 'enrol_event',
            'filearea' => 'attachment',
            'itemid' => $reg->id,
            'filepath' => '/',
            'filename' => ($slug !== '' ? $slug : 'event') . '.ics',
        ], ics_generator::for_landing($landing, true));
    }
}
