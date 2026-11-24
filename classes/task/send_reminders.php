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

namespace enrol_event\task;

use enrol_event\local\event_status;
use enrol_event\local\notifier;

/**
 * Sends the reminder to the registered users of the events that start soon.
 *
 * A registration is picked when its event starts in the future, no later than the reminder hours
 * of the instance from now, and the reminder was not sent before. The time of the reminder is
 * stored on the registration, so a second run sends nothing. See DESIGN section 4.5.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_reminders extends \core\task\scheduled_task {
    /** @var int Registrations read per query. */
    public const BATCH = 200;

    #[\Override]
    public function get_name() {
        return get_string('tasksendreminders', 'enrol_event');
    }

    #[\Override]
    public function execute() {
        $sent = self::send_due(time());
        mtrace("enrol_event: $sent reminders sent");
    }

    /**
     * Sends the reminders that are due.
     *
     * A reminder that fails stays pending and is tried again on the next run while the event has not started.
     *
     * @param int $now current time
     * @param int $batch registrations read per query
     * @return int number of reminders sent
     */
    public static function send_due(int $now, int $batch = self::BATCH): int {
        $sent = 0;
        $lastid = 0;
        do {
            $ids = self::get_due_ids($now, $lastid, $batch);
            foreach ($ids as $id) {
                $lastid = $id;
                $sent += self::send_one($id, $now) ? 1 : 0;
            }
            $full = count($ids) === $batch;
        } while ($full);

        return $sent;
    }

    /**
     * Returns the ids of the next registrations whose reminder is due.
     *
     * @param int $now current time
     * @param int $lastid ids up to this one were handled already
     * @param int $batch registrations read per query
     * @return int[]
     */
    private static function get_due_ids(int $now, int $lastid, int $batch): array {
        global $DB;

        $records = $DB->get_records_sql(
            'SELECT r.id
               FROM {enrol_event_reg} r
               JOIN {enrol_event} e ON e.enrolid = r.enrolid
               JOIN {enrol} en ON en.id = e.enrolid AND en.enrol = :plugin
               JOIN {course} c ON c.id = en.courseid
               JOIN {user} u ON u.id = r.userid
              WHERE r.id > :lastid AND r.status = :status AND r.timereminded = 0
                    AND e.reminderhours > 0 AND e.timestart > :now1
                    AND e.timestart - (e.reminderhours * ' . HOURSECS . ') <= :now2
                    AND en.status = :enabled AND c.visible = 1 AND u.deleted = 0 AND u.suspended = 0
           ORDER BY r.id',
            [
                'plugin' => 'event',
                'lastid' => $lastid,
                'status' => event_status::REG_REGISTERED,
                'now1' => $now,
                'now2' => $now,
                'enabled' => ENROL_INSTANCE_ENABLED,
            ],
            0,
            $batch
        );
        return array_map('intval', array_keys($records));
    }

    /**
     * Sends the reminder of a registration and marks it as sent. A failure is logged and not thrown.
     *
     * @param int $regid
     * @param int $now current time
     * @return bool whether the reminder was sent
     */
    private static function send_one(int $regid, int $now): bool {
        global $DB;

        try {
            if (!notifier::send(notifier::REMINDER, $regid)) {
                return false;
            }
            $DB->set_field('enrol_event_reg', 'timereminded', $now, ['id' => $regid]);
            return true;
        } catch (\Throwable $e) {
            mtrace("enrol_event: reminder for registration $regid failed: " . $e->getMessage());
            return false;
        }
    }
}
