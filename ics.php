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
 * Calendar file (.ics) of an event, with the same visibility rules as the landing page.
 *
 * The file never contains the meeting URL. It does not use NO_MOODLE_COOKIES because the
 * visibility of the instance is known only after the database is read, and logged-in-only
 * events need the session.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use enrol_event\local\ics_generator;
use enrol_event\local\landing_access;
use enrol_event\local\landing_locator;

define('NO_DEBUG_DISPLAY', true);

// Public page: access is decided by landing_access, see DESIGN 5.8.
// phpcs:ignore moodle.Files.RequireLogin.Missing
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');

$id = optional_param('id', 0, PARAM_INT);
$slug = optional_param('e', '', PARAM_ALPHANUMEXT);

$landing = landing_locator::find($id, $slug);
$access = $landing ? landing_access::check($landing) : landing_access::NOTFOUND;

if ($access === landing_access::LOGIN) {
    $PAGE->set_url('/enrol/event/ics.php', $slug !== '' ? ['e' => $slug] : ['id' => $id]);
    landing_access::require_authenticated($PAGE->url);
    $access = landing_access::check($landing);
}
if ($access !== landing_access::ALLOW) {
    send_header_404();
    die();
}

$filename = 'event-' . $landing->instance->id . '.ics';
send_file(
    ics_generator::for_landing($landing, false),
    $filename,
    0,
    0,
    true,
    true,
    'text/calendar; charset=utf-8'
);
