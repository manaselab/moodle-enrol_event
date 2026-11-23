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

    /**
     * Exports the data for the template.
     *
     * @param renderer_base $output
     * @return stdClass
     */
    public function export_for_template(renderer_base $output): stdClass {
        $course = $this->landing->course;
        $event = $this->landing->event;
        $instance = $this->landing->instance;
        $context = context_course::instance($course->id);
        $options = ['context' => $context];

        $registered = event_status::count_registered((int) $instance->id);
        $regstatus = event_status::get_user_status((int) $instance->id, $this->userid);
        $status = event_status::compute($instance, $event, $registered, $regstatus, $this->now);
        $modality = (int) $event->modality;
        $isonsite = $modality === \enrol_event_plugin::MODALITY_ONSITE;
        $location = trim((string) $event->location);
        $meeting = trim((string) $event->meetingurl);
        $isregistered = $status === event_status::REGISTERED;

        $data = new stdClass();
        $data->title = format_string($course->fullname, true, $options);
        $data->summary = trim((string) $event->summary) === '' ? '' : format_string($event->summary, true, $options);
        $data->hassummary = $data->summary !== '';
        $data->bannerurl = $this->get_banner_url($context);
        $data->hasbanner = $data->bannerurl !== '';
        $data->description = $this->get_description($context);
        $data->hasdescription = $data->description !== '';

        $data->status = $status;
        $data->statuslabel = get_string('status' . $status, 'enrol_event');
        $data->tone = event_status::tone($status);

        $when = self::format_period((int) $event->timestart, (int) $event->timeend, (string) $event->timezone);
        $data->datetext = $when['date'];
        $data->timetext = $when['time'];
        $data->hastime = $when['time'] !== '';
        $data->timezonename = core_date::get_localised_timezone($when['timezone']);
        $data->startiso = gmdate('Y-m-d\TH:i:s\Z', (int) $event->timestart);
        $data->endiso = gmdate('Y-m-d\TH:i:s\Z', (int) $event->timeend);

        $data->modality = get_string([
            \enrol_event_plugin::MODALITY_ONLINE => 'modalityonline',
            \enrol_event_plugin::MODALITY_ONSITE => 'modalityonsite',
            \enrol_event_plugin::MODALITY_HYBRID => 'modalityhybrid',
        ][$modality] ?? 'modalityonline', 'enrol_event');
        $data->haslocation = $modality !== \enrol_event_plugin::MODALITY_ONLINE && $location !== '';
        $data->location = $data->haslocation ? format_string($location, true, $options) : '';

        $hasmeeting = !$isonsite && $meeting !== '';
        $data->hasmeeting = $hasmeeting && $isregistered;
        $data->meetingurl = $data->hasmeeting ? $meeting : '';
        $data->hasmeetinghint = $hasmeeting && !$isregistered;

        $left = event_status::places_left($event, $registered);
        $data->hasplaces = $left !== null;
        $data->places = $left === null ? '' : get_string(
            'placesleft',
            'enrol_event',
            ['left' => $left, 'total' => (int) $event->maxplaces]
        );

        $hasaccess = $this->userid > 0 && !$isregistered && $status !== event_status::WAITING
            && registration_manager::has_course_access($this->landing->instance, $this->userid);
        $data->hasaccess = $hasaccess;
        $data->accessnotice = $hasaccess ? get_string('alreadyenrolled', 'enrol_event') : '';
        $data->hascourse = $isregistered || $hasaccess;
        $data->courseurl = $data->hascourse ? (new moodle_url('/course/view.php', ['id' => $course->id]))->out(false) : '';

        $data->register = $hasaccess ? null : $this->get_register_action($status);
        $data->hasregister = $data->register !== null;

        $data->waitingnotice = $status === event_status::WAITING ? get_string('waitingnotice', 'enrol_event') : '';
        $data->haswaitingnotice = $data->waitingnotice !== '';
        $cancellable = ($isregistered || $status === event_status::WAITING)
            && $this->now < (int) $event->timeend
            && registration_manager::can_cancel_own($context, $this->userid, $regstatus);
        $data->hascancel = $cancellable;
        $data->cancelurl = $cancellable
            ? (new moodle_url('/enrol/event/cancel.php', ['enrolid' => $instance->id]))->out(false) : '';

        $data->calendarics = $this->get_ics_url()->out(false);
        $data->calendargoogle = calendar_links::google($this->landing);
        $data->calendaroutlook = calendar_links::outlook($this->landing);

        $notice = trim((string) $event->privacynotice);
        $data->hasprivacy = $notice !== '';
        $data->privacynotice = $data->hasprivacy ? $this->format_editor_text(
            $notice,
            (int) $event->privacynoticeformat,
            $context,
            'privacynotice'
        ) : '';

        return $data;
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
