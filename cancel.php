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
 * Cancellation of the own registration: login, then an explicit confirmation.
 *
 * A GET request only shows the question. Only a POST with a valid sesskey cancels.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use enrol_event\local\event_status;
use enrol_event\local\registration_exception;
use enrol_event\local\registration_manager;

require_once(__DIR__ . '/../../config.php');

$enrolid = required_param('enrolid', PARAM_INT);

// A visitor is sent to the login page and returns here, to the confirmation.
require_login(null, false);

$instance = $DB->get_record('enrol', ['id' => $enrolid, 'enrol' => 'event'], '*', MUST_EXIST);
$course = get_course($instance->courseid);
$context = context_course::instance($course->id);
$landingurl = enrol_get_plugin('event')->get_landing_url((int) $instance->id);
$cancelurl = new moodle_url('/enrol/event/cancel.php', ['enrolid' => $enrolid]);

$PAGE->set_url($cancelurl);
$PAGE->set_course($course);
$PAGE->set_context($context);
$PAGE->set_pagelayout('base');
$PAGE->set_show_course_index(false);
$PAGE->set_secondary_navigation(false);
$PAGE->set_title(get_string('cancelregistration', 'enrol_event'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$regstatus = event_status::get_user_status($enrolid, (int) $USER->id);
$active = $regstatus === event_status::REG_REGISTERED || $regstatus === event_status::REG_WAITING;
if ($active && !registration_manager::can_cancel_own($context, (int) $USER->id, $regstatus)) {
    require_capability('enrol/event:unenrolself', $context);
}

$message = '';
if (!$active) {
    $message = get_string('errornotregistered', 'enrol_event');
} else if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_sesskey();
    try {
        registration_manager::cancel_own($enrolid, (int) $USER->id);
        redirect($landingurl, get_string('registrationcancelled', 'enrol_event'), null, notification::NOTIFY_SUCCESS);
    } catch (registration_exception $e) {
        $message = $e->getMessage();
    }
}

echo $OUTPUT->header();
if ($message !== '') {
    echo $OUTPUT->notification($message, notification::NOTIFY_ERROR);
    echo $OUTPUT->continue_button($landingurl);
} else {
    $confirmlabel = get_string('cancelconfirmbutton', 'enrol_event');
    $confirm = new single_button($cancelurl, $confirmlabel, 'post', single_button::BUTTON_PRIMARY);
    $keep = new single_button($landingurl, get_string('cancelkeep', 'enrol_event'), 'get');
    echo $OUTPUT->confirm(get_string('cancelconfirm', 'enrol_event'), $confirm, $keep);
}
echo $OUTPUT->footer();
