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

/**
 * Tests for the landing page visibility and lookup.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \enrol_event\local\landing_access
 * @covers     \enrol_event\local\landing_locator
 */
final class landing_access_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        $this->resetAfterTest();
        $CFG->forcelogin = 0;
    }

    /**
     * Creates an event.
     *
     * @param array $record instance fields
     * @param array $course course fields
     * @return \stdClass landing data
     */
    private function create_landing(array $record = [], array $course = []): \stdClass {
        $course = $this->getDataGenerator()->create_course($course);
        $instance = $this->getDataGenerator()->get_plugin_generator('enrol_event')
            ->create_instance($record + ['courseid' => $course->id]);
        return landing_locator::find((int) $instance->id);
    }

    public function test_public_instance_is_visible_to_visitors(): void {
        $this->resetAfterTest();
        $landing = $this->create_landing();
        $this->setUser(0);
        $this->assertSame(landing_access::ALLOW, landing_access::check($landing));
        $this->assertFalse(landing_access::is_authenticated());
    }

    public function test_forcelogin_requires_login(): void {
        global $CFG;

        $this->resetAfterTest();
        $landing = $this->create_landing();
        $CFG->forcelogin = 1;

        $this->setUser(0);
        $this->assertSame(landing_access::LOGIN, landing_access::check($landing));
        $this->setGuestUser();
        $this->assertSame(landing_access::LOGIN, landing_access::check($landing));
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertSame(landing_access::ALLOW, landing_access::check($landing));
    }

    public function test_loggedin_only_instance(): void {
        $this->resetAfterTest();
        $landing = $this->create_landing(['visibility' => \enrol_event_plugin::VISIBILITY_LOGGEDIN]);

        $this->setUser(0);
        $this->assertSame(landing_access::LOGIN, landing_access::check($landing));
        $this->setGuestUser();
        $this->assertSame(landing_access::LOGIN, landing_access::check($landing));
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertSame(landing_access::ALLOW, landing_access::check($landing));
    }

    public function test_disabled_instance_and_hidden_course_are_not_found(): void {
        $this->resetAfterTest();
        $disabled = $this->create_landing(['status' => ENROL_INSTANCE_DISABLED]);
        $hidden = $this->create_landing([], ['visible' => 0]);
        $user = $this->getDataGenerator()->create_user();

        $this->setUser($user);
        $this->assertSame(landing_access::NOTFOUND, landing_access::check($disabled));
        $this->assertSame(landing_access::NOTFOUND, landing_access::check($hidden));
        $this->setUser(0);
        $this->assertSame(landing_access::NOTFOUND, landing_access::check($disabled));
    }

    public function test_config_users_see_a_disabled_instance(): void {
        $this->resetAfterTest();
        $landing = $this->create_landing(['status' => ENROL_INSTANCE_DISABLED]);
        $teacher = $this->getDataGenerator()->create_and_enrol($landing->course, 'editingteacher');

        $this->setUser($teacher);
        $this->assertSame(landing_access::ALLOW, landing_access::check($landing));
    }

    public function test_decide_is_pure(): void {
        $instance = (object) ['status' => ENROL_INSTANCE_ENABLED];
        $course = (object) ['visible' => 1];
        $public = (object) ['visibility' => \enrol_event_plugin::VISIBILITY_PUBLIC];
        $private = (object) ['visibility' => \enrol_event_plugin::VISIBILITY_LOGGEDIN];

        $this->assertSame('allow', landing_access::decide($instance, $public, $course, false, false, false));
        $this->assertSame('login', landing_access::decide($instance, $public, $course, false, true, false));
        $this->assertSame('login', landing_access::decide($instance, $private, $course, false, false, false));
        $this->assertSame('allow', landing_access::decide($instance, $private, $course, true, false, false));
        $this->assertSame('notfound', landing_access::decide((object) ['status' => 1], $public, $course, true, false, false));
        $this->assertSame('allow', landing_access::decide((object) ['status' => 1], $public, $course, true, false, true));
    }

    public function test_find_by_id_and_slug(): void {
        $this->resetAfterTest();
        $landing = $this->create_landing(['slug' => 'spring-meetup']);
        $id = (int) $landing->instance->id;

        $this->assertSame($id, (int) landing_locator::find($id)->instance->id);
        $this->assertSame($id, (int) landing_locator::find(0, 'spring-meetup')->instance->id);
        $this->assertSame($id, (int) landing_locator::find(0, ' spring-meetup ')->instance->id);
        $this->assertSame($landing->course->id, landing_locator::find($id)->course->id);
        $this->assertNull(landing_locator::find(0, 'other-slug'));
        $this->assertNull(landing_locator::find($id + 1000));
        $this->assertNull(landing_locator::find());
    }

    public function test_slug_wins_over_id_and_landing_url_matches(): void {
        $this->resetAfterTest();
        $first = $this->create_landing(['slug' => 'first-event']);
        $second = $this->create_landing();

        $found = landing_locator::find((int) $second->instance->id, 'first-event');
        $this->assertSame((int) $first->instance->id, (int) $found->instance->id);

        $plugin = enrol_get_plugin('event');
        $this->assertStringEndsWith('/enrol/event/view.php', $plugin->get_landing_url((int) $first->instance->id)->get_path());
        $this->assertSame(['e' => 'first-event'], $plugin->get_landing_url((int) $first->instance->id)->params());
        $this->assertSame(
            ['id' => (string) $second->instance->id],
            array_map('strval', $plugin->get_landing_url((int) $second->instance->id)->params())
        );
    }

    public function test_pluginfile_is_refused_when_the_landing_is_not_visible(): void {
        $this->resetAfterTest();
        $landing = $this->create_landing(['visibility' => \enrol_event_plugin::VISIBILITY_LOGGEDIN]);
        $context = \context_course::instance($landing->course->id);
        $this->setUser(0);

        $result = enrol_event_pluginfile(
            $landing->course,
            null,
            $context,
            'banner',
            [$landing->instance->id, 'banner.png'],
            false
        );
        $this->assertFalse($result);
        $args = [$landing->instance->id, 'a.png'];
        $this->assertFalse(enrol_event_pluginfile($landing->course, null, $context, 'emailbody', $args, false));
        $this->assertFalse(enrol_event_pluginfile($landing->course, null, $context, 'banner', [999999, 'a.png'], false));
    }
}
