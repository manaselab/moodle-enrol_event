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

use stdClass;

/**
 * Writes the registration, its answers and the course enrolment.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class registration_store {
    /**
     * Stores the registration, turning a unique index clash into an already registered error.
     *
     * @param stdClass $instance enrol row
     * @param int $userid
     * @param string[] $values question id => normalised answer
     * @param int $now
     * @param int $status event_status::REG_REGISTERED or event_status::REG_WAITING
     * @return stdClass the registration row
     * @throws registration_exception
     */
    public static function save(stdClass $instance, int $userid, array $values, int $now, int $status): stdClass {
        global $DB;

        try {
            return self::store($instance, $userid, $values, $now, $status);
        } catch (\dml_write_exception $e) {
            // Unique index on enrolid and userid: another submit of the same user got in first.
            if ($DB->record_exists('enrol_event_reg', ['enrolid' => $instance->id, 'userid' => $userid])) {
                throw new registration_exception('erroralreadyregistered');
            }
            throw $e;
        }
    }

    /**
     * Saves the registration, the answers and the course enrolment in one transaction.
     *
     * A user who cancelled before reuses her row.
     *
     * @param stdClass $instance enrol row
     * @param int $userid
     * @param string[] $values question id => normalised answer
     * @param int $now
     * @param int $status event_status::REG_REGISTERED to enrol her, event_status::REG_WAITING to queue her
     * @return stdClass the registration row
     */
    private static function store(stdClass $instance, int $userid, array $values, int $now, int $status): stdClass {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        try {
            $reg = $DB->get_record('enrol_event_reg', ['enrolid' => $instance->id, 'userid' => $userid]);
            $fields = [
                'status' => $status,
                'source' => registration_manager::SOURCE_SELF,
                'timeconsented' => $now,
                'timeregistered' => $now,
                'timecancelled' => 0,
                'timereminded' => 0,
                'timemodified' => $now,
            ];
            if ($reg) {
                $reg = (object) ($fields + (array) $reg);
                $DB->update_record('enrol_event_reg', $reg);
                $DB->delete_records('enrol_event_answer', ['regid' => $reg->id]);
            } else {
                $reg = (object) ($fields + [
                    'enrolid' => $instance->id,
                    'userid' => $userid,
                    'attended' => 0,
                    'timecreated' => $now,
                ]);
                $reg->id = $DB->insert_record('enrol_event_reg', $reg);
            }
            foreach ($values as $questionid => $value) {
                $DB->insert_record('enrol_event_answer', [
                    'regid' => $reg->id,
                    'questionid' => $questionid,
                    'value' => $value,
                ]);
            }
            if ($status === event_status::REG_REGISTERED) {
                enrol_get_plugin('event')->enrol_user($instance, $userid, (int) $instance->roleid);
            }
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
        $transaction->allow_commit();
        return $reg;
    }
}
