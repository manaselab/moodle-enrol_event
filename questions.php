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
 * Management page of the registration questions of an event instance.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use enrol_event\form\question_form;
use enrol_event\local\question_manager;

require_once(__DIR__ . '/../../config.php');

$enrolid = required_param('enrolid', PARAM_INT);
$action = optional_param('action', 'list', PARAM_ALPHA);
$questionid = optional_param('q', 0, PARAM_INT);

// Unauthenticated users are redirected to login before the instance is looked up.
require_login(null, false);

$instance = $DB->get_record('enrol', ['id' => $enrolid, 'enrol' => 'event'], '*', MUST_EXIST);
$course = get_course($instance->courseid);

require_login($course);
$context = context_course::instance($course->id);
require_capability('enrol/event:config', $context);

$listurl = new moodle_url('/enrol/event/questions.php', ['enrolid' => $enrolid]);
$PAGE->set_url($listurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('questions', 'enrol_event'));
$PAGE->set_heading($course->fullname);
$PAGE->navbar->add(get_string('enrolmentinstances', 'enrol'), new moodle_url('/enrol/instances.php', ['id' => $course->id]));
$PAGE->navbar->add(get_string('questions', 'enrol_event'), $listurl);

$ispost = $_SERVER['REQUEST_METHOD'] === 'POST';

if ($action === 'move') {
    if (!$ispost) {
        redirect($listurl);
    }
    require_sesskey();
    $direction = required_param('direction', PARAM_INT);
    if (!in_array($direction, [question_manager::MOVE_UP, question_manager::MOVE_DOWN], true)) {
        throw new invalid_parameter_exception('direction');
    }
    question_manager::move_question($enrolid, $questionid, $direction);
    redirect($listurl);
}

if ($action === 'delete') {
    $question = question_manager::get_question($enrolid, $questionid);
    if ($ispost && optional_param('confirm', 0, PARAM_BOOL)) {
        require_sesskey();
        question_manager::delete_question($enrolid, $questionid);
        redirect($listurl, get_string('questiondeleted', 'enrol_event'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    $a = (object) [
        'label' => question_manager::format_text($question->label, $context),
        'answers' => question_manager::count_answers($questionid),
    ];
    $continue = new moodle_url($PAGE->url, ['action' => 'delete', 'q' => $questionid, 'confirm' => 1]);
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('questiondeleteconfirm', 'enrol_event', $a),
        new single_button($continue, get_string('delete')),
        $listurl
    );
    echo $OUTPUT->footer();
    exit;
}

if ($action === 'add' || $action === 'edit') {
    $existing = null;
    if ($action === 'edit') {
        $existing = question_manager::get_question($enrolid, $questionid);
    } else {
        $questionid = 0;
    }
    $formurl = new moodle_url($listurl, ['action' => $action, 'q' => $questionid]);
    $form = new question_form($formurl, [
        'enrolid' => $enrolid,
        'questionid' => $questionid,
        'qtype' => $existing->qtype ?? null,
        'options' => $existing->options ?? null,
        'answercount' => $existing ? question_manager::count_answers($questionid) : 0,
    ]);
    if ($existing) {
        $form->set_data($existing);
    }

    if ($form->is_cancelled()) {
        redirect($listurl);
    } else if ($data = $form->get_data()) {
        $values = (array) $data;
        if ($existing) {
            // A type locked by answers is frozen, so it is not part of the submitted data.
            $values['qtype'] = $values['qtype'] ?? $existing->qtype;
            question_manager::update_question($enrolid, $questionid, $values);
            $message = get_string('questionupdated', 'enrol_event');
        } else {
            question_manager::add_question($enrolid, $values);
            $message = get_string('questionadded', 'enrol_event');
        }
        redirect($listurl, $message, null, \core\output\notification::NOTIFY_SUCCESS);
    }

    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string($existing ? 'questionedit' : 'questionadd', 'enrol_event'));
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

$questions = question_manager::get_questions($enrolid);
$types = question_manager::get_types();

$table = new html_table();
$table->attributes['class'] = 'table generaltable';
$table->head = [
    get_string('questionlabel', 'enrol_event'),
    get_string('questiontype', 'enrol_event'),
    get_string('questionrequired', 'enrol_event'),
    get_string('actions'),
];
$count = count($questions);
$index = 0;
foreach ($questions as $question) {
    $index++;
    $actions = [];
    $actions[] = html_writer::link(
        new moodle_url($listurl, ['action' => 'edit', 'q' => $question->id]),
        get_string('edit')
    );
    if ($index > 1) {
        $url = new moodle_url($listurl, ['action' => 'move', 'q' => $question->id, 'direction' => question_manager::MOVE_UP]);
        $actions[] = $OUTPUT->render(new single_button($url, get_string('questionmoveup', 'enrol_event')));
    }
    if ($index < $count) {
        $url = new moodle_url($listurl, ['action' => 'move', 'q' => $question->id, 'direction' => question_manager::MOVE_DOWN]);
        $actions[] = $OUTPUT->render(new single_button($url, get_string('questionmovedown', 'enrol_event')));
    }
    $actions[] = html_writer::link(
        new moodle_url($listurl, ['action' => 'delete', 'q' => $question->id]),
        get_string('delete')
    );
    $table->data[] = [
        question_manager::format_text($question->label, $context),
        get_string($types[$question->qtype] ?? 'questiontypetext', 'enrol_event'),
        $question->required ? get_string('yes') : get_string('no'),
        html_writer::div(implode(' ', $actions), 'd-flex flex-wrap gap-2 align-items-center'),
    ];
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('questions', 'enrol_event'));
if ($questions) {
    echo html_writer::table($table);
} else {
    echo $OUTPUT->notification(get_string('noquestions', 'enrol_event'), \core\output\notification::NOTIFY_INFO);
}
echo $OUTPUT->single_button(
    new moodle_url($listurl, ['action' => 'add']),
    get_string('questionadd', 'enrol_event'),
    'get'
);
echo $OUTPUT->footer();
