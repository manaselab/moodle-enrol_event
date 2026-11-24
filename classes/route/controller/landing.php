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

namespace enrol_event\route\controller;

use core\param;
use core\router\route;
use core\router\schema\parameters\path_parameter;
use moodle_url;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Friendly landing page route: /enrol_event/{slug}.
 *
 * It does not look the event up. It redirects to view.php?e=<slug>, which decides what the requester can see.
 * Doing the lookup here would tell visitors which slugs exist, even for hidden events.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class landing {
    use \core\router\route_controller;

    /**
     * Redirects a slug to the landing page.
     *
     * @param ServerRequestInterface $request
     * @param ResponseInterface $response
     * @param string $slug
     * @return ResponseInterface
     */
    #[route(
        path: '/{slug}',
        method: ['GET'],
        pathtypes: [
            new path_parameter(
                name: 'slug',
                type: param::ALPHANUMEXT,
                description: 'The slug of an event registration landing page.',
            ),
        ],
    )]
    public function view(
        ServerRequestInterface $request,
        ResponseInterface $response,
        string $slug,
    ): ResponseInterface {
        global $CFG;

        require_once($CFG->dirroot . '/enrol/event/lib.php');
        if (!\enrol_event_plugin::is_valid_slug($slug)) {
            return self::page_not_found($request, $response);
        }
        return self::redirect($response, new moodle_url('/enrol/event/view.php', ['e' => $slug]));
    }
}
