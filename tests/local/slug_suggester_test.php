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
 * Tests for the slug suggestion.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \enrol_event\local\slug_suggester
 */
final class slug_suggester_test extends \advanced_testcase {
    /**
     * Provides short names and the slug expected for each.
     *
     * @return array
     */
    public static function shortname_provider(): array {
        return [
            'plain' => ['spring', 'spring'],
            'uppercase' => ['Spring-Meetup', 'spring-meetup'],
            'accents' => ['Jornada Pedagògica Més', 'jornada-pedagogica-mes'],
            'spaces' => ['  spring   meetup  ', 'spring-meetup'],
            'symbols' => ['C++ & Java / 2027!', 'c-java-2027'],
            'underscores' => ['my_event_27', 'my-event-27'],
            'only symbols' => ['!!!', ''],
            'too short' => ['C1', ''],
            'empty' => ['', ''],
            'long' => [str_repeat('a', 150), str_repeat('a', 100)],
        ];
    }

    /**
     * Checks the slug suggested for a short name.
     *
     * @dataProvider shortname_provider
     * @param string $shortname
     * @param string $expected
     */
    public function test_suggest(string $shortname, string $expected): void {
        $this->resetAfterTest();
        $this->assertSame($expected, slug_suggester::suggest($shortname));
    }

    public function test_suggest_appends_a_number_on_collision(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('enrol_event');
        foreach (['spring-meetup', 'spring-meetup-2'] as $slug) {
            $course = $this->getDataGenerator()->create_course();
            $generator->create_instance(['courseid' => $course->id, 'slug' => $slug]);
        }
        $this->assertSame('spring-meetup-3', slug_suggester::suggest('Spring Meetup'));
    }

    public function test_collision_on_a_long_slug_stays_valid(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->get_plugin_generator('enrol_event')
            ->create_instance(['courseid' => $course->id, 'slug' => str_repeat('a', 100)]);
        $suggestion = slug_suggester::suggest(str_repeat('a', 120));
        $this->assertSame(str_repeat('a', 98) . '-2', $suggestion);
    }
}
