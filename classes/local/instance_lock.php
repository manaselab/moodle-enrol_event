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

use core\lock\lock_config;

/**
 * Lock that serialises the seat changes of an event instance.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class instance_lock {
    /**
     * Takes the lock of the instance.
     *
     * @param int $enrolid enrol instance id
     * @return \core\lock\lock the caller releases it
     * @throws registration_exception when the lock is busy
     */
    public static function acquire(int $enrolid): \core\lock\lock {
        $lock = lock_config::get_lock_factory('enrol_event')->get_lock('instance' . $enrolid, waitlist_manager::LOCKTIMEOUT);
        if (!$lock) {
            throw new registration_exception('errorlockbusy');
        }
        return $lock;
    }
}
