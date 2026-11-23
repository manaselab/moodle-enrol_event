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
 * Admin settings for the event registration enrolment plugin.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_heading(
        'enrol_event_settings',
        '',
        get_string('pluginname_desc', 'enrol_event')
    ));

    if (!during_initial_install()) {
        $options = get_default_enrol_roles(context_system::instance());
        $student = get_archetype_roles('student');
        $student = reset($student);
        $settings->add(new admin_setting_configselect(
            'enrol_event/roleid',
            get_string('defaultrole', 'enrol_event'),
            get_string('defaultrole_desc', 'enrol_event'),
            $student ? $student->id : null,
            $options
        ));
    }

    $settings->add(new admin_setting_configtext(
        'enrol_event/ratelimituser',
        get_string('ratelimituser', 'enrol_event'),
        get_string('ratelimituser_desc', 'enrol_event'),
        5,
        PARAM_INT
    ));

    $settings->add(new admin_setting_configtext(
        'enrol_event/ratelimitip',
        get_string('ratelimitip', 'enrol_event'),
        get_string('ratelimitip_desc', 'enrol_event'),
        20,
        PARAM_INT
    ));

    $settings->add(new admin_setting_configtext(
        'enrol_event/reminderhours',
        get_string('defaultreminderhours', 'enrol_event'),
        get_string('defaultreminderhours_desc', 'enrol_event'),
        24,
        PARAM_INT
    ));
}
