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

use core\router\route_loader_interface;
use core\router\util;
use core\tests\router\route_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the friendly landing page route.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(landing::class)]
final class landing_test extends route_testcase {
    /**
     * Creates an event with a slug.
     *
     * @param string $slug
     * @return \stdClass the enrol instance
     */
    private function create_event(string $slug): \stdClass {
        $course = $this->getDataGenerator()->create_course();
        return $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_instance([
            'courseid' => $course->id,
            'slug' => $slug,
            'timestart' => 4102444800,
            'timeend' => 4102448400,
        ]);
    }

    /**
     * Runs a GET request on the route.
     *
     * @param string $slug
     * @return \Psr\Http\Message\ResponseInterface
     */
    private function get_route(string $slug) {
        return $this->process_request('GET', 'enrol_event/' . $slug, route_loader_interface::ROUTE_GROUP_PAGE);
    }

    public function test_known_slug_redirects_to_view(): void {
        $this->resetAfterTest();
        $this->create_event('spring-event');

        $response = $this->get_route('spring-event');

        $this->assert_valid_response($response, 302);
        $location = $response->getHeaderLine('Location');
        $this->assertStringContainsString('/enrol/event/view.php', $location);
        $this->assertStringContainsString('e=spring-event', $location);
    }

    public function test_unknown_slug_redirects_so_view_decides(): void {
        $this->resetAfterTest();

        // No lookup here, so the route does not tell which slugs exist. view.php answers 404.
        $response = $this->get_route('nothing-here');

        $this->assert_valid_response($response, 302);
        $this->assertStringContainsString('e=nothing-here', $response->getHeaderLine('Location'));
        $this->assertNull(\enrol_event\local\landing_locator::find(0, 'nothing-here'));
    }

    public function test_hidden_event_gives_same_answer_as_unknown(): void {
        global $DB;
        $this->resetAfterTest();
        $instance = $this->create_event('hidden-event');
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_DISABLED, ['id' => $instance->id]);

        $response = $this->get_route('hidden-event');

        $this->assert_valid_response($response, 302);
        $this->assertStringContainsString('e=hidden-event', $response->getHeaderLine('Location'));
    }

    /**
     * Slugs the format check rejects.
     *
     * @return array
     */
    public static function invalid_slug_provider(): array {
        return [
            'too short' => ['ab'],
            'uppercase' => ['Spring'],
            'underscore' => ['spring_event'],
            'too long' => [str_repeat('a', 101)],
        ];
    }

    #[DataProvider('invalid_slug_provider')]
    public function test_invalid_slug_is_not_found(string $slug): void {
        $this->resetAfterTest();

        $response = $this->get_route($slug);

        $this->assert_valid_response($response, 404);
    }

    public function test_route_is_registered(): void {
        $this->resetAfterTest();

        $loader = \core\di::get(route_loader_interface::class);
        $this->assertNotNull($loader);
        $route = util::get_route_instance_for_method([landing::class, 'view']);
        $this->assertNotNull($route);
        $this->assertSame('/{slug}', $route->get_path());
        $this->assertSame(['GET'], $route->get_methods());
    }

    public function test_friendly_url_without_slug_is_null(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_instance([
            'courseid' => $course->id,
            'timestart' => 4102444800,
            'timeend' => 4102448400,
        ]);

        $this->assertNull(enrol_get_plugin('event')->get_friendly_url((int) $instance->id));
        $this->assertNull(enrol_get_plugin('event')->get_friendly_url(987654));
    }

    public function test_friendly_url_uses_front_controller_when_router_not_configured(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->routerconfigured = false;
        $instance = $this->create_event('spring-event');

        $url = enrol_get_plugin('event')->get_friendly_url((int) $instance->id);

        $this->assertNotNull($url);
        $this->assertSame($CFG->wwwroot . '/r.php/enrol_event/spring-event', $url->out(false));
    }

    public function test_friendly_url_is_clean_when_router_configured(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->routerconfigured = true;
        $instance = $this->create_event('spring-event');

        $url = enrol_get_plugin('event')->get_friendly_url((int) $instance->id);

        $this->assertNotNull($url);
        $this->assertSame($CFG->wwwroot . '/enrol_event/spring-event', $url->out(false));
    }

    public function test_landing_url_stays_on_view_php(): void {
        global $CFG;
        $this->resetAfterTest();
        $instance = $this->create_event('spring-event');

        $url = enrol_get_plugin('event')->get_landing_url((int) $instance->id);

        $this->assertSame($CFG->wwwroot . '/enrol/event/view.php?e=spring-event', $url->out(false));
    }
}
