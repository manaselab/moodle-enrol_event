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

/**
 * Public landing page of an event.
 *
 * Shows the event and, for a logged-in user who asked for it with register=1, the registration form.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use enrol_event\form\registration_form;
use enrol_event\local\event_status;
use enrol_event\local\landing_access;
use enrol_event\local\landing_locator;
use enrol_event\local\registration_exception;
use enrol_event\local\registration_manager;
use enrol_event\output\landing;

// Public page: access is decided by landing_access, see DESIGN 5.8.
// phpcs:ignore moodle.Files.RequireLogin.Missing
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');

$id = optional_param('id', 0, PARAM_INT);
$slug = optional_param('e', '', PARAM_ALPHANUMEXT);
$register = optional_param('register', 0, PARAM_BOOL);

$landingdata = landing_locator::find($id, $slug);
$access = $landingdata ? landing_access::check($landingdata) : landing_access::NOTFOUND;

if ($access === landing_access::NOTFOUND) {
    $PAGE->set_url('/enrol/event/view.php', $slug !== '' ? ['e' => $slug] : ['id' => $id]);
    $PAGE->set_context(context_system::instance());
    $PAGE->set_pagelayout('base');
    $PAGE->set_title(get_string('landingnotfound', 'enrol_event'));
    $PAGE->set_heading($SITE->fullname);
    send_header_404();
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('landingnotfound', 'enrol_event'), 'error');
    echo $OUTPUT->footer();
    die();
}

$course = $landingdata->course;
$url = enrol_get_plugin('event')->get_landing_url((int) $landingdata->instance->id);
$pageurl = new moodle_url($url, $register ? ['register' => 1] : []);
$PAGE->set_url($pageurl);

// Registering always needs a real user, and so does a logged-in-only or forcelogin landing page.
if ($access === landing_access::LOGIN || $register) {
    landing_access::require_authenticated($pageurl);
}

$context = context_course::instance($course->id);
$PAGE->set_course($course);
$PAGE->set_context($context);
$PAGE->set_pagelayout('base');
$PAGE->set_show_course_index(false);
$PAGE->set_secondary_navigation(false);
$PAGE->set_title(format_string($course->fullname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$userid = landing_access::is_authenticated() ? (int) $USER->id : 0;
$renderer = $PAGE->get_renderer('enrol_event');

$form = null;
$message = '';
$notice = '';
$messagetype = notification::NOTIFY_ERROR;
if ($register && $userid) {
    $blocker = registration_manager::get_blocker($landingdata->instance, $landingdata->event, $userid);
    $full = registration_manager::is_full($landingdata->event);
    if (!$blocker && $full && empty($landingdata->event->waitlist)) {
        $blocker = 'erroreventfull';
    }
    if ($blocker) {
        $message = get_string($blocker, 'enrol_event');
        $messagetype = in_array($blocker, ['erroralreadyregistered', 'erroralreadyenrolled'], true)
            ? notification::NOTIFY_INFO : notification::NOTIFY_WARNING;
    } else {
        $notice = $full ? get_string('waitlistnotice', 'enrol_event') : '';
        $form = new registration_form($pageurl, ['landing' => $landingdata, 'user' => $USER]);
        if ($form->is_cancelled()) {
            redirect($url);
        }
        if ($form->is_submitted()) {
            require_sesskey();
        }
        if ($data = $form->get_data()) {
            try {
                $reg = registration_manager::register(
                    (int) $landingdata->instance->id,
                    $userid,
                    registration_form::extract_answers($data),
                    !empty($data->consent)
                );
                if ((int) $reg->status === event_status::REG_WAITING) {
                    redirect($url, get_string('waitlistjoined', 'enrol_event'), null, notification::NOTIFY_INFO);
                }
                redirect(
                    new moodle_url('/course/view.php', ['id' => $course->id]),
                    get_string('registrationcomplete', 'enrol_event'),
                    null,
                    notification::NOTIFY_SUCCESS
                );
            } catch (registration_exception $e) {
                $message = $e->getMessage();
                $form = null;
            }
        }
    }
}

echo $OUTPUT->header();
if ($message !== '') {
    echo $OUTPUT->notification($message, $messagetype);
}
if ($form) {
    if ($notice !== '') {
        echo $OUTPUT->notification($notice, notification::NOTIFY_INFO);
    }
    echo html_writer::tag('section', $form->render(), ['class' => 'enrol-event-registration', 'id' => 'enrol-event-registration']);
}
echo $renderer->render(new landing($landingdata, $userid));
echo $OUTPUT->footer();
