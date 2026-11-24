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

namespace enrol_event\output;

use context_course;
use core_date;
use enrol_event\local\calendar_links;
use enrol_event\local\event_status;
use enrol_event\local\registration_manager;
use moodle_url;
use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * Landing page of an event.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class landing implements renderable, templatable {
    /** @var stdClass instance, event and course, see {@see \enrol_event\local\landing_locator::find()} */
    private stdClass $landing;
    /** @var int viewer, 0 for a visitor or the guest */
    private int $userid;
    /** @var int current time */
    private int $now;

    /**
     * Constructor.
     *
     * @param stdClass $landing instance, event and course
     * @param int $userid logged-in user id, 0 for a visitor or the guest
     * @param int|null $now current time, for tests
     */
    public function __construct(stdClass $landing, int $userid = 0, ?int $now = null) {
        $this->landing = $landing;
        $this->userid = $userid;
        $this->now = $now ?? time();
    }

    // phpcs:disable moodle.Commenting.ValidTags.Invalid
    /**
     * Exports the data for the template.
     *
     * @param renderer_base $output required by {@see templatable}, the landing needs no renderer
     * @return stdClass
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function export_for_template(renderer_base $output): stdClass {
        $instance = $this->landing->instance;
        $context = context_course::instance($this->landing->course->id);

        $registered = event_status::count_registered((int) $instance->id);
        $regstatus = event_status::get_user_status((int) $instance->id, $this->userid);
        $status = event_status::compute($instance, $this->landing->event, $registered, $regstatus, $this->now);
        $access = $this->export_access($status);

        return (object) array_merge(
            $this->export_content($context),
            $this->export_status($status),
            $this->export_when(),
            $this->export_modality($context),
            $this->export_meeting($status),
            $this->export_places($registered),
            $access,
            $this->export_register($status, $access['hasaccess']),
            $this->export_cancel($status, $regstatus, $context),
            $this->export_calendar(),
            $this->export_privacy($context)
        );
    }
    // phpcs:enable moodle.Commenting.ValidTags.Invalid

    /**
     * Title, summary, banner and description.
     *
     * @param context_course $context
     * @return array
     */
    private function export_content(context_course $context): array {
        $options = ['context' => $context];
        $summary = trim((string) $this->landing->event->summary) === ''
            ? '' : format_string($this->landing->event->summary, true, $options);
        $bannerurl = $this->get_banner_url($context);
        $description = $this->get_description($context);

        return [
            'title' => format_string($this->landing->course->fullname, true, $options),
            'summary' => $summary,
            'hassummary' => $summary !== '',
            'bannerurl' => $bannerurl,
            'hasbanner' => $bannerurl !== '',
            'description' => $description,
            'hasdescription' => $description !== '',
        ];
    }

    /**
     * Status, its label and its tone.
     *
     * @param string $status
     * @return array
     */
    private function export_status(string $status): array {
        return [
            'status' => $status,
            'statuslabel' => get_string('status' . $status, 'enrol_event'),
            'tone' => event_status::tone($status),
        ];
    }

    /**
     * Date and time of the event.
     *
     * @return array
     */
    private function export_when(): array {
        $event = $this->landing->event;
        $when = self::format_period((int) $event->timestart, (int) $event->timeend, (string) $event->timezone);

        return [
            'datetext' => $when['date'],
            'timetext' => $when['time'],
            'hastime' => $when['time'] !== '',
            'timezonename' => core_date::get_localised_timezone($when['timezone']),
            'startiso' => gmdate('Y-m-d\TH:i:s\Z', (int) $event->timestart),
            'endiso' => gmdate('Y-m-d\TH:i:s\Z', (int) $event->timeend),
        ];
    }

    /**
     * Modality and location.
     *
     * @param context_course $context
     * @return array
     */
    private function export_modality(context_course $context): array {
        $modality = (int) $this->landing->event->modality;
        $location = trim((string) $this->landing->event->location);
        $haslocation = $modality !== \enrol_event_plugin::MODALITY_ONLINE && $location !== '';

        return [
            'modality' => get_string([
                \enrol_event_plugin::MODALITY_ONLINE => 'modalityonline',
                \enrol_event_plugin::MODALITY_ONSITE => 'modalityonsite',
                \enrol_event_plugin::MODALITY_HYBRID => 'modalityhybrid',
            ][$modality] ?? 'modalityonline', 'enrol_event'),
            'haslocation' => $haslocation,
            'location' => $haslocation ? format_string($location, true, ['context' => $context]) : '',
        ];
    }

    /**
     * Meeting URL, given to registered users only, and the hint for the others.
     *
     * @param string $status
     * @return array
     */
    private function export_meeting(string $status): array {
        $meeting = trim((string) $this->landing->event->meetingurl);
        $isonsite = (int) $this->landing->event->modality === \enrol_event_plugin::MODALITY_ONSITE;
        $isregistered = $status === event_status::REGISTERED;
        $hasmeeting = !$isonsite && $meeting !== '';

        return [
            'hasmeeting' => $hasmeeting && $isregistered,
            'meetingurl' => $hasmeeting && $isregistered ? $meeting : '',
            'hasmeetinghint' => $hasmeeting && !$isregistered,
        ];
    }

    /**
     * Places left.
     *
     * @param int $registered registered users
     * @return array
     */
    private function export_places(int $registered): array {
        $left = event_status::places_left($this->landing->event, $registered);

        return [
            'hasplaces' => $left !== null,
            'places' => $left === null ? '' : get_string(
                'placesleft',
                'enrol_event',
                ['left' => $left, 'total' => (int) $this->landing->event->maxplaces]
            ),
        ];
    }

    /**
     * Course access through another enrolment, and the link to the course.
     *
     * @param string $status
     * @return array
     */
    private function export_access(string $status): array {
        $isregistered = $status === event_status::REGISTERED;
        $hasaccess = $this->userid > 0 && !$isregistered && $status !== event_status::WAITING
            && registration_manager::has_course_access($this->landing->instance, $this->userid);
        $hascourse = $isregistered || $hasaccess;

        return [
            'hasaccess' => $hasaccess,
            'accessnotice' => $hasaccess ? get_string('alreadyenrolled', 'enrol_event') : '',
            'hascourse' => $hascourse,
            'courseurl' => $hascourse
                ? (new moodle_url('/course/view.php', ['id' => $this->landing->course->id]))->out(false) : '',
        ];
    }

    /**
     * Register button.
     *
     * @param string $status
     * @param bool $hasaccess
     * @return array
     */
    private function export_register(string $status, bool $hasaccess): array {
        $register = $hasaccess ? null : $this->get_register_action($status);

        return ['register' => $register, 'hasregister' => $register !== null];
    }

    /**
     * Waiting list notice and cancel link.
     *
     * @param string $status
     * @param int|null $regstatus registration row status of the viewer
     * @param context_course $context
     * @return array
     */
    private function export_cancel(string $status, ?int $regstatus, context_course $context): array {
        $waitingnotice = $status === event_status::WAITING ? get_string('waitingnotice', 'enrol_event') : '';
        $cancellable = in_array($status, [event_status::REGISTERED, event_status::WAITING], true)
            && $this->now < (int) $this->landing->event->timeend
            && registration_manager::can_cancel_own($context, $this->userid, $regstatus);

        return [
            'waitingnotice' => $waitingnotice,
            'haswaitingnotice' => $waitingnotice !== '',
            'hascancel' => $cancellable,
            'cancelurl' => $cancellable
                ? (new moodle_url('/enrol/event/cancel.php', ['enrolid' => $this->landing->instance->id]))->out(false) : '',
        ];
    }

    /**
     * Calendar links.
     *
     * @return array
     */
    private function export_calendar(): array {
        return [
            'calendarics' => $this->get_ics_url()->out(false),
            'calendargoogle' => calendar_links::google($this->landing),
            'calendaroutlook' => calendar_links::outlook($this->landing),
        ];
    }

    /**
     * Privacy notice.
     *
     * @param context_course $context
     * @return array
     */
    private function export_privacy(context_course $context): array {
        $event = $this->landing->event;
        $notice = trim((string) $event->privacynotice);

        return [
            'hasprivacy' => $notice !== '',
            'privacynotice' => $notice !== '' ? $this->format_editor_text(
                $notice,
                (int) $event->privacynoticeformat,
                $context,
                'privacynotice'
            ) : '',
        ];
    }

    /**
     * Formats the start and end in the event timezone.
     *
     * @param int $start
     * @param int $end
     * @param string $timezone
     * @return array date, time and timezone, time is empty when the event spans several days
     */
    public static function format_period(int $start, int $end, string $timezone): array {
        $dateformat = get_string('strftimedaydate', 'langconfig');
        $timeformat = get_string('strftimetime24', 'langconfig');
        $sameday = userdate($start, '%Y%m%d', $timezone) === userdate($end, '%Y%m%d', $timezone);

        if ($sameday) {
            return [
                'date' => userdate($start, $dateformat, $timezone),
                'time' => userdate($start, $timeformat, $timezone) . ' - ' . userdate($end, $timeformat, $timezone),
                'timezone' => $timezone,
            ];
        }
        $full = $dateformat . ' ' . $timeformat;
        return [
            'date' => userdate($start, $full, $timezone) . ' - ' . userdate($end, $full, $timezone),
            'time' => '',
            'timezone' => $timezone,
        ];
    }

    /**
     * Returns the URL of the .ics file, identified like the landing page.
     *
     * @return moodle_url
     */
    private function get_ics_url(): moodle_url {
        $plugin = enrol_get_plugin('event');
        $landing = $plugin->get_landing_url((int) $this->landing->instance->id);
        return new moodle_url('/enrol/event/ics.php', $landing->params());
    }

    /**
     * Returns the Register button state.
     *
     * Visitors and logged-in users get a link to the registration form. Visitors are sent through
     * the login first, and come back to it.
     *
     * @param string $status
     * @return stdClass|null null when there is no button
     */
    private function get_register_action(string $status): ?stdClass {
        $event = $this->landing->event;
        if (in_array($status, [event_status::REGISTERED, event_status::WAITING, event_status::PAST], true)) {
            return null;
        }
        $canregister = event_status::can_register($status, $event);
        $label = get_string($status === event_status::FULL && $canregister ? 'joinwaitlist' : 'register', 'enrol_event');

        $action = new stdClass();
        $action->label = $label;
        $action->url = '';
        $action->disabled = true;
        if ($canregister) {
            $landing = enrol_get_plugin('event')->get_landing_url((int) $this->landing->instance->id);
            $landing->param('register', 1);
            $action->url = $landing->out(false);
            $action->disabled = false;
        }
        return $action;
    }

    /**
     * Returns the banner URL: the banner file of the event, else the course image.
     *
     * @param context_course $context
     * @return string empty when there is no image
     */
    private function get_banner_url(context_course $context): string {
        $enrolid = (int) $this->landing->instance->id;
        $files = get_file_storage()->get_area_files($context->id, 'enrol_event', 'banner', $enrolid, 'sortorder', false);
        if ($files) {
            $file = reset($files);
            return moodle_url::make_pluginfile_url(
                $context->id,
                'enrol_event',
                'banner',
                $enrolid,
                $file->get_filepath(),
                $file->get_filename()
            )->out(false);
        }
        $image = \core_course\external\course_summary_exporter::get_course_image($this->landing->course);
        return $image ? (string) $image : '';
    }

    /**
     * Returns the description: the event one, else the course summary.
     *
     * @param context_course $context
     * @return string HTML
     */
    private function get_description(context_course $context): string {
        $event = $this->landing->event;
        if (trim((string) $event->description) !== '') {
            return $this->format_editor_text(
                $event->description,
                (int) $event->descriptionformat,
                $context,
                'description'
            );
        }
        $course = $this->landing->course;
        if (trim((string) $course->summary) === '') {
            return '';
        }
        $summary = file_rewrite_pluginfile_urls($course->summary, 'pluginfile.php', $context->id, 'course', 'summary', null);
        return format_text($summary, $course->summaryformat, ['context' => $context]);
    }

    /**
     * Formats a text saved by an editor of the instance form.
     *
     * @param string $text
     * @param int $format
     * @param context_course $context
     * @param string $filearea
     * @return string HTML
     */
    private function format_editor_text(string $text, int $format, context_course $context, string $filearea): string {
        $text = file_rewrite_pluginfile_urls(
            $text,
            'pluginfile.php',
            $context->id,
            'enrol_event',
            $filearea,
            (int) $this->landing->instance->id
        );
        return format_text($text, $format, ['context' => $context]);
    }
}
