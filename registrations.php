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
 * Registrations report of an event instance and the manual actions on a registration.
 *
 * Actions need enrol/event:manage and change nothing on a GET: the page asks for a confirmation and
 * only a POST with a valid sesskey acts.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use core_reportbuilder\system_report_factory;
use enrol_event\local\registration_exception;
use enrol_event\local\registration_manager;
use enrol_event\local\waitlist_manager;
use enrol_event\reportbuilder\local\systemreports\registrations;

require_once(__DIR__ . '/../../config.php');

$enrolid = required_param('enrolid', PARAM_INT);
$action = optional_param('action', 'list', PARAM_ALPHA);
$regid = optional_param('regid', 0, PARAM_INT);

// Unauthenticated users are redirected to login before the instance is looked up.
require_login(null, false);

$instance = $DB->get_record('enrol', ['id' => $enrolid, 'enrol' => 'event'], '*', MUST_EXIST);
$course = get_course($instance->courseid);

require_login($course);
$context = context_course::instance($course->id);
require_capability('enrol/event:viewregistrations', $context);

$listurl = new moodle_url('/enrol/event/registrations.php', ['enrolid' => $enrolid]);
$PAGE->set_url($listurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('registrations', 'enrol_event'));
$PAGE->set_heading($course->fullname);
$PAGE->navbar->add(get_string('enrolmentinstances', 'enrol'), new moodle_url('/enrol/instances.php', ['id' => $course->id]));
$PAGE->navbar->add(get_string('registrations', 'enrol_event'), $listurl);

$actions = ['attended', 'unattended', 'promote', 'resend', 'cancel'];
if ($action === 'list') {
    $report = system_report_factory::create(registrations::class, $context, 'enrol_event', '', $enrolid, ['enrolid' => $enrolid]);

    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('registrations', 'enrol_event'));
    echo $report->output();
    echo $OUTPUT->footer();
} else {
    if (!in_array($action, $actions, true)) {
        throw new invalid_parameter_exception('action');
    }
    require_capability('enrol/event:manage', $context);
    $reg = $DB->get_record('enrol_event_reg', ['id' => $regid, 'enrolid' => $enrolid], '*', MUST_EXIST);
    $user = core_user::get_user((int) $reg->userid, '*', MUST_EXIST);
    $name = fullname($user);

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_sesskey();
        $type = notification::NOTIFY_SUCCESS;
        try {
            switch ($action) {
                case 'attended':
                case 'unattended':
                    registration_manager::set_attended($enrolid, $regid, $action === 'attended');
                    $message = get_string('registrationattendedupdated', 'enrol_event', $name);
                    break;
                case 'promote':
                    waitlist_manager::promote_user($enrolid, $regid, (int) $USER->id);
                    $message = get_string('registrationpromoted', 'enrol_event', $name);
                    break;
                case 'resend':
                    $sent = registration_manager::resend_message($enrolid, $regid);
                    $message = get_string($sent ? 'messageresent' : 'messagenotsent', 'enrol_event', $name);
                    $type = $sent ? $type : notification::NOTIFY_WARNING;
                    break;
                default:
                    registration_manager::cancel($enrolid, (int) $reg->userid, (int) $USER->id);
                    $message = get_string('registrationcancelledfor', 'enrol_event', $name);
            }
        } catch (registration_exception $e) {
            $message = $e->getMessage();
            $type = notification::NOTIFY_ERROR;
        }
        redirect($listurl, $message, null, $type);
    }

    $confirmstring = [
        'attended' => 'confirmattended',
        'unattended' => 'confirmunattended',
        'promote' => 'confirmpromote',
        'resend' => 'confirmresend',
        'cancel' => 'confirmcancel',
    ][$action];
    $continue = new moodle_url($PAGE->url, ['action' => $action, 'regid' => $regid]);
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string($confirmstring, 'enrol_event', $name),
        new single_button($continue, get_string('confirm'), 'post', single_button::BUTTON_PRIMARY),
        $listurl
    );
    echo $OUTPUT->footer();
}
