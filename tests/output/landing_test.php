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

/**
 * Tests for the landing page renderable.
 *
 * @package    enrol_event
 * @category   test
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \enrol_event\output\landing
 * @covers     \enrol_event\output\renderer
 */
final class landing_test extends \advanced_testcase {
    /** @var int 2027-01-05 09:00:00 UTC */
    private const START = 1799139600;

    /**
     * Creates an event.
     *
     * @param array $record instance fields
     * @param array $course course fields
     * @return \stdClass landing data
     */
    private function create_landing(array $record = [], array $course = []): \stdClass {
        $course = $this->getDataGenerator()->create_course($course + ['summary' => '<p>Course summary</p>']);
        $instance = $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_instance($record + [
            'courseid' => $course->id,
            'timestart' => self::START,
            'timeend' => self::START + HOURSECS,
            'timezone' => 'Europe/Madrid',
            'modality' => \enrol_event_plugin::MODALITY_HYBRID,
            'location' => 'Main hall',
            'meetingurl' => 'https://meet.example.com/secret-room',
            'summary' => 'Talks',
        ]);
        return \enrol_event\local\landing_locator::find((int) $instance->id);
    }

    /**
     * Exports the data.
     *
     * @param \stdClass $landing
     * @param int $userid
     * @param int $now
     * @return \stdClass
     */
    private function export(\stdClass $landing, int $userid = 0, int $now = self::START - DAYSECS): \stdClass {
        global $PAGE;

        return (new landing($landing, $userid, $now))->export_for_template($PAGE->get_renderer('core'));
    }

    public function test_export_for_a_visitor(): void {
        $this->resetAfterTest();
        $landing = $this->create_landing(['maxplaces' => 10, 'privacynotice' => '<p>Privacy text</p>']);

        $data = $this->export($landing);

        $this->assertSame('open', $data->status);
        $this->assertSame('Open', $data->statuslabel);
        $this->assertSame('success', $data->tone);
        $this->assertSame('Talks', $data->summary);
        $this->assertSame('10:00 - 11:00', $data->timetext);
        $this->assertStringContainsString('2027', $data->datetext);
        $this->assertSame('Europe/Madrid', $data->timezonename);
        $this->assertSame('2027-01-05T09:00:00Z', $data->startiso);
        $this->assertSame('Hybrid', $data->modality);
        $this->assertTrue($data->haslocation);
        $this->assertSame('Main hall', $data->location);
        $this->assertTrue($data->hasplaces);
        $this->assertSame('10 of 10 places left', $data->places);
        $this->assertTrue($data->hasprivacy);
        $this->assertStringContainsString('Privacy text', $data->privacynotice);
        $this->assertStringContainsString('ics.php', $data->calendarics);
        $this->assertStringContainsString('calendar.google.com', $data->calendargoogle);
        $this->assertStringContainsString('outlook.live.com', $data->calendaroutlook);
    }

    public function test_meeting_url_only_for_registered_users(): void {
        global $DB;

        $this->resetAfterTest();
        $landing = $this->create_landing();
        $user = $this->getDataGenerator()->create_user();

        $visitor = $this->export($landing);
        $this->assertFalse($visitor->hasmeeting);
        $this->assertSame('', $visitor->meetingurl);
        $this->assertTrue($visitor->hasmeetinghint);
        $this->assertStringNotContainsString('secret-room', json_encode($visitor));

        $DB->insert_record('enrol_event_reg', [
            'enrolid' => $landing->instance->id, 'userid' => $user->id, 'status' => 0, 'source' => 0,
            'timeregistered' => 1, 'timecreated' => 1, 'timemodified' => 1,
        ]);
        $registered = $this->export($landing, (int) $user->id);
        $this->assertSame('registered', $registered->status);
        $this->assertTrue($registered->hasmeeting);
        $this->assertSame('https://meet.example.com/secret-room', $registered->meetingurl);
        $this->assertFalse($registered->hasmeetinghint);
        $this->assertFalse($registered->hasregister);
        $this->assertStringNotContainsString('secret-room', $registered->calendargoogle);
    }

    public function test_waiting_user(): void {
        global $DB;

        $this->resetAfterTest();
        $landing = $this->create_landing();
        $user = $this->getDataGenerator()->create_user();
        $DB->insert_record('enrol_event_reg', [
            'enrolid' => $landing->instance->id, 'userid' => $user->id, 'status' => 1, 'source' => 0,
            'timeregistered' => 1, 'timecreated' => 1, 'timemodified' => 1,
        ]);

        $data = $this->export($landing, (int) $user->id);
        $this->assertSame('waiting', $data->status);
        $this->assertSame('progress', $data->tone);
        $this->assertFalse($data->hasmeeting);
        $this->assertFalse($data->hasregister);
    }

    public function test_register_button_states(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();

        $open = $this->create_landing();
        $visitor = $this->export($open);
        $this->assertTrue($visitor->hasregister);
        $this->assertFalse($visitor->register->disabled);
        $this->assertStringContainsString('register=1', $visitor->register->url);
        $this->assertStringContainsString('view.php', $visitor->register->url);

        $loggedin = $this->export($open, (int) $user->id);
        $this->assertFalse($loggedin->register->disabled);
        $this->assertStringContainsString('register=1', $loggedin->register->url);
        $this->assertFalse($loggedin->hascourse);
        $this->assertFalse($loggedin->hasaccess);

        $full = $this->create_landing(['maxplaces' => 1]);
        $this->getDataGenerator()->get_plugin_generator('enrol_event');
        $other = $this->getDataGenerator()->create_user();
        $GLOBALS['DB']->insert_record('enrol_event_reg', [
            'enrolid' => $full->instance->id, 'userid' => $other->id, 'status' => 0, 'source' => 0,
            'timeregistered' => 1, 'timecreated' => 1, 'timemodified' => 1,
        ]);
        $data = $this->export($full);
        $this->assertSame('full', $data->status);
        $this->assertSame('danger', $data->tone);
        $this->assertTrue($data->register->disabled);
        $this->assertSame('Register', $data->register->label);

        $waitlist = $this->create_landing(['maxplaces' => 1, 'waitlist' => 1]);
        $GLOBALS['DB']->insert_record('enrol_event_reg', [
            'enrolid' => $waitlist->instance->id, 'userid' => $other->id, 'status' => 0, 'source' => 0,
            'timeregistered' => 1, 'timecreated' => 1, 'timemodified' => 1,
        ]);
        $data = $this->export($waitlist);
        $this->assertFalse($data->register->disabled);
        $this->assertSame('Join the waiting list', $data->register->label);

        $past = $this->export($open, 0, self::START + DAYSECS);
        $this->assertSame('past', $past->status);
        $this->assertFalse($past->hasregister);
    }

    public function test_user_with_access_through_another_enrolment(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $landing = $this->create_landing();
        $this->getDataGenerator()->enrol_user($user->id, $landing->course->id, 'student', 'manual');

        $data = $this->export($landing, (int) $user->id);
        $this->assertTrue($data->hasaccess);
        $this->assertSame('You already have access to this space.', $data->accessnotice);
        $this->assertFalse($data->hasregister);
        $this->assertTrue($data->hascourse);
        $this->assertStringContainsString('course/view.php?id=' . $landing->course->id, $data->courseurl);
    }

    public function test_registered_user_gets_the_course_link(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $landing = $this->create_landing();
        $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_registration([
            'enrolid' => $landing->instance->id, 'userid' => $user->id,
        ]);

        $data = $this->export($landing, (int) $user->id);
        $this->assertTrue($data->hascourse);
        $this->assertFalse($data->hasaccess);
        $this->assertFalse($data->hasregister);
    }

    public function test_description_falls_back_to_the_course_summary(): void {
        $this->resetAfterTest();
        $fallback = $this->export($this->create_landing());
        $this->assertTrue($fallback->hasdescription);
        $this->assertStringContainsString('Course summary', $fallback->description);

        $own = $this->export($this->create_landing(['description' => '<p>Own agenda</p>']));
        $this->assertStringContainsString('Own agenda', $own->description);
        $this->assertStringNotContainsString('Course summary', $own->description);

        $none = $this->export($this->create_landing([], ['summary' => '']));
        $this->assertFalse($none->hasdescription);
    }

    public function test_onsite_and_online_fields(): void {
        $this->resetAfterTest();
        $online = $this->export($this->create_landing(['modality' => \enrol_event_plugin::MODALITY_ONLINE]));
        $this->assertFalse($online->haslocation);
        $this->assertSame('Online', $online->modality);

        $onsite = $this->export($this->create_landing(['modality' => \enrol_event_plugin::MODALITY_ONSITE]));
        $this->assertTrue($onsite->haslocation);
        $this->assertFalse($onsite->hasmeeting);
        $this->assertFalse($onsite->hasmeetinghint);
    }

    public function test_period_uses_the_event_timezone(): void {
        $this->resetAfterTest();
        $madrid = landing::format_period(self::START, self::START + HOURSECS, 'Europe/Madrid');
        $tokyo = landing::format_period(self::START, self::START + HOURSECS, 'Asia/Tokyo');
        $this->assertSame('10:00 - 11:00', $madrid['time']);
        $this->assertSame('18:00 - 19:00', $tokyo['time']);

        $multiday = landing::format_period(self::START, self::START + 2 * DAYSECS, 'Europe/Madrid');
        $this->assertSame('', $multiday['time']);
        $this->assertStringContainsString(' - ', $multiday['date']);
    }

    public function test_cancel_link_for_registered_and_waiting_users_only(): void {
        $this->resetAfterTest();
        $landing = $this->create_landing(['maxplaces' => 1, 'waitlist' => 1]);
        $generator = $this->getDataGenerator()->get_plugin_generator('enrol_event');
        $registered = $this->getDataGenerator()->create_user();
        $waiting = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($registered->id, $landing->course->id, 'student', 'event');
        $generator->create_registration(['enrolid' => $landing->instance->id, 'userid' => $registered->id]);
        $generator->create_registration([
            'enrolid' => $landing->instance->id, 'userid' => $waiting->id,
            'status' => \enrol_event\local\event_status::REG_WAITING,
        ]);

        $data = $this->export($landing, (int) $registered->id);
        $this->assertTrue($data->hascancel);
        $this->assertStringContainsString('/enrol/event/cancel.php?enrolid=' . $landing->instance->id, $data->cancelurl);
        $this->assertFalse($data->haswaitingnotice);

        $data = $this->export($landing, (int) $waiting->id);
        $this->assertTrue($data->hascancel);
        $this->assertTrue($data->haswaitingnotice);
        $this->assertSame('waiting', $data->status);
        $this->assertTrue($data->register === null);

        $this->assertFalse($this->export($landing, (int) $other->id)->hascancel);
        $this->assertFalse($this->export($landing)->hascancel);
        $this->assertFalse($this->export($landing, (int) $waiting->id, self::START + DAYSECS)->hascancel);
    }

    public function test_full_event_offers_the_waiting_list_only_when_enabled(): void {
        $this->resetAfterTest();
        $withlist = $this->create_landing(['maxplaces' => 1, 'waitlist' => 1]);
        $without = $this->create_landing(['maxplaces' => 1, 'waitlist' => 0]);
        $user = $this->getDataGenerator()->create_user();
        foreach ([$withlist, $without] as $landing) {
            $this->getDataGenerator()->get_plugin_generator('enrol_event')->create_registration([
                'enrolid' => $landing->instance->id,
                'userid' => $this->getDataGenerator()->create_user()->id,
            ]);
        }

        $data = $this->export($withlist, (int) $user->id);
        $this->assertSame('full', $data->status);
        $this->assertSame('Join the waiting list', $data->register->label);
        $this->assertFalse($data->register->disabled);

        $data = $this->export($without, (int) $user->id);
        $this->assertTrue($data->register->disabled);
    }

    public function test_renderer_outputs_the_stable_classes(): void {
        global $PAGE;

        $this->resetAfterTest();
        $landing = $this->create_landing(['maxplaces' => 3]);

        $html = $PAGE->get_renderer('enrol_event')->render(new landing($landing, 0, self::START - DAYSECS));

        foreach (
            ['enrol-event-landing__title', 'enrol-event-landing__status--success', 'enrol-event-landing__register',
                'enrol-event-landing__ics', 'enrol-event-landing__google', 'enrol-event-landing__outlook',
                'enrol-event-landing__when'] as $class
        ) {
            $this->assertStringContainsString($class, $html);
        }
        $this->assertStringNotContainsString('secret-room', $html);
    }
}
