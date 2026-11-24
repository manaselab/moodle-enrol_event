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
 * Event registration enrolment plugin.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use enrol_event\local\calendar_sync;
use enrol_event\local\cleanup;
use enrol_event\local\landing_access;
use enrol_event\local\landing_locator;
use enrol_event\local\slug_suggester;
use enrol_event\local\waitlist_manager;

/**
 * Event registration enrolment plugin class.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class enrol_event_plugin extends enrol_plugin {
    /** @var int Online event. */
    public const MODALITY_ONLINE = 0;
    /** @var int On-site event. */
    public const MODALITY_ONSITE = 1;
    /** @var int Hybrid event. */
    public const MODALITY_HYBRID = 2;

    /** @var int Landing page visible to everybody. */
    public const VISIBILITY_PUBLIC = 0;
    /** @var int Landing page visible to logged-in users only. */
    public const VISIBILITY_LOGGEDIN = 1;

    /** @var string[] Columns of the enrol_event table that can be set from instance data. */
    private const FIELDS = [
        'slug', 'timestart', 'timeend', 'timezone', 'modality', 'location', 'meetingurl', 'summary',
        'description', 'descriptionformat', 'visibility', 'maxplaces', 'waitlist', 'privacynotice',
        'privacynoticeformat', 'emailsubject', 'emailbody', 'emailbodyformat', 'reminderhours', 'sitecalendar',
    ];

    /** @var bool[] Editor fields, true when the field has its own file area. */
    private const EDITORS = ['description' => true, 'privacynotice' => true, 'emailbody' => false];

    /** @var int Largest number of places, the maxplaces column is int(10). */
    public const MAXPLACES = 2147483647;

    /** @var int Largest number of reminder hours, the reminderhours column is int(4). */
    public const MAXREMINDERHOURS = 9999;

    /** @var int[] Longest accepted text per field, taken from the column or form limits. */
    private const LENGTHS = [
        'name' => 255, 'location' => 255, 'meetingurl' => 1333, 'summary' => 1333, 'emailsubject' => 255,
    ];

    /** @var string[] Placeholders allowed in the confirmation email. */
    private const PLACEHOLDERS = ['firstname', 'eventname', 'eventdate', 'location', 'meetingurl', 'cancelurl'];

    /**
     * Returns localised name of enrol instance.
     *
     * @param stdClass|null $instance
     * @return string
     */
    public function get_instance_name($instance) {
        if (!empty($instance->name)) {
            return format_string($instance->name, true, ['context' => context_course::instance($instance->courseid)]);
        }
        return get_string('pluginname', 'enrol_event');
    }

    /**
     * Users may change the role later.
     *
     * @return bool
     */
    public function roles_protected() {
        return false;
    }

    /**
     * Users with the unenrol capability may unenrol other users manually.
     *
     * @param stdClass $instance
     * @return bool
     */
    public function allow_unenrol(stdClass $instance) {
        return true;
    }

    /**
     * Users with the manage capability may change enrolment status and period.
     *
     * @param stdClass $instance
     * @return bool
     */
    public function allow_manage(stdClass $instance) {
        return true;
    }

    /**
     * Users register through the landing page, there is no "Enrol me" link.
     *
     * @param stdClass $instance
     * @return bool
     */
    public function show_enrolme_link(stdClass $instance) {
        return false;
    }

    /**
     * Use the standard instance editing UI.
     *
     * @return bool
     */
    public function use_standard_editing_ui() {
        return true;
    }

    /**
     * Only one instance per course is allowed.
     *
     * @param int $courseid
     * @return bool
     */
    public function can_add_instance($courseid) {
        global $DB;

        $context = context_course::instance($courseid, MUST_EXIST);
        if (!has_capability('moodle/course:enrolconfig', $context) || !has_capability('enrol/event:config', $context)) {
            return false;
        }

        return !$DB->record_exists('enrol', ['courseid' => $courseid, 'enrol' => 'event']);
    }

    /**
     * Is it possible to delete the instance via the standard UI?
     *
     * @param stdClass $instance
     * @return bool
     */
    public function can_delete_instance($instance) {
        $context = context_course::instance($instance->courseid);
        return has_capability('enrol/event:config', $context);
    }

    /**
     * Is it possible to hide or show the instance via the standard UI?
     *
     * @param stdClass $instance
     * @return bool
     */
    public function can_hide_show_instance($instance) {
        $context = context_course::instance($instance->courseid);
        return has_capability('enrol/event:config', $context);
    }

    /**
     * Returns the edit icon for the list of enrolment instances.
     *
     * @param stdClass $instance
     * @return array
     */
    public function get_action_icons(stdClass $instance): array {
        global $OUTPUT;

        $context = context_course::instance($instance->courseid);

        $icons = [];
        if (has_capability('enrol/event:config', $context)) {
            $editlink = new moodle_url('/enrol/editinstance.php', [
                'courseid' => $instance->courseid,
                'id' => $instance->id,
                'type' => $instance->enrol,
            ]);
            $icon = new pix_icon('t/edit', get_string('edit'), 'core', ['class' => 'iconsmall']);
            $icons[] = $OUTPUT->action_icon($editlink, $icon);

            $questionslink = new moodle_url('/enrol/event/questions.php', ['enrolid' => $instance->id]);
            $icon = new pix_icon('i/settings', get_string('managequestions', 'enrol_event'), 'core', ['class' => 'iconsmall']);
            $icons[] = $OUTPUT->action_icon($questionslink, $icon);
        }
        if (has_capability('enrol/event:viewregistrations', $context)) {
            $reportlink = new moodle_url('/enrol/event/registrations.php', ['enrolid' => $instance->id]);
            $icon = new pix_icon('i/report', get_string('viewregistrations', 'enrol_event'), 'core', ['class' => 'iconsmall']);
            $icons[] = $OUTPUT->action_icon($reportlink, $icon);
        }

        return $icons;
    }

    /**
     * Returns the file options of the banner file manager.
     *
     * @param context $context
     * @return array
     */
    public static function get_banner_options(context $context): array {
        global $CFG;

        return [
            'subdirs' => 0,
            'maxfiles' => 1,
            'maxbytes' => get_user_max_upload_file_size($context, $CFG->maxbytes),
            'accepted_types' => ['web_image'],
        ];
    }

    /**
     * Returns the options of the editors of the instance form, with files allowed.
     *
     * @param context $context
     * @return array
     */
    public static function get_editor_options(context $context): array {
        return self::build_editor_options($context, EDITOR_UNLIMITED_FILES);
    }

    /**
     * Returns the options of an editor of the instance form that takes no files.
     *
     * @param context $context
     * @return array
     */
    public static function get_text_editor_options(context $context): array {
        return self::build_editor_options($context, 0);
    }

    /**
     * Returns the options of the editor of a field of the instance form.
     *
     * @param context $context
     * @param string $field key of {@see self::EDITORS}
     * @return array
     */
    private static function get_field_editor_options(context $context, string $field): array {
        return self::EDITORS[$field] ? self::get_editor_options($context) : self::get_text_editor_options($context);
    }

    /**
     * Builds the options of an editor.
     *
     * @param context $context
     * @param int $maxfiles
     * @return array
     */
    private static function build_editor_options(context $context, int $maxfiles): array {
        global $CFG;

        return [
            'context' => $context,
            'subdirs' => 0,
            'maxfiles' => $maxfiles,
            'maxbytes' => $CFG->maxbytes,
            'trusttext' => false,
        ];
    }

    /**
     * Checks the slug format.
     *
     * @param string $slug
     * @return bool
     */
    public static function is_valid_slug(string $slug): bool {
        return (bool) preg_match('/^[a-z0-9-]{3,100}\z/', $slug);
    }

    /**
     * Returns the placeholders allowed in the confirmation email.
     *
     * @return string[]
     */
    public static function get_placeholders(): array {
        return self::PLACEHOLDERS;
    }

    /**
     * Checks the placeholder syntax of a text.
     *
     * @param string $text
     * @return string[]|null unknown placeholders, or null when braces are unbalanced
     */
    public static function find_unknown_placeholders(string $text): ?array {
        $unknown = [];
        $rest = preg_replace_callback('/\{([^{}]*)\}/', function ($matches) use (&$unknown) {
            if (!in_array($matches[1], self::PLACEHOLDERS, true)) {
                $unknown[] = $matches[0];
            }
            return '';
        }, $text);
        if (strpbrk($rest, '{}') !== false) {
            return null;
        }
        return array_values(array_unique($unknown));
    }

    /**
     * Returns the event settings of an instance.
     *
     * @param int $enrolid
     * @return stdClass|null
     */
    public function get_event_record(int $enrolid): ?stdClass {
        global $DB;

        $record = $DB->get_record('enrol_event', ['enrolid' => $enrolid]);
        return $record ?: null;
    }

    /**
     * Returns the URL of the landing page of an instance.
     *
     * It is view.php?e=<slug> when the instance has a slug, else view.php?id=<enrolid>.
     *
     * @param int $enrolid
     * @return moodle_url|null null when the instance has no event settings
     */
    public function get_landing_url(int $enrolid): ?moodle_url {
        $record = $this->get_event_record($enrolid);
        if (!$record) {
            return null;
        }
        $slug = trim((string) $record->slug);
        if ($slug !== '') {
            return new moodle_url('/enrol/event/view.php', ['e' => $slug]);
        }
        return new moodle_url('/enrol/event/view.php', ['id' => $enrolid]);
    }

    /**
     * Returns the friendly landing URL, /enrol_event/<slug>, of an instance that has a slug.
     *
     * The router builds it, so it is right with and without routerconfigured.
     *
     * @param int $enrolid
     * @return moodle_url|null null without a slug, or when the router cannot build the URL
     */
    public function get_friendly_url(int $enrolid): ?moodle_url {
        $record = $this->get_event_record($enrolid);
        $slug = $record ? trim((string) $record->slug) : '';
        if ($slug === '') {
            return null;
        }
        try {
            $url = \core\router\util::get_path_for_callable(
                [\enrol_event\route\controller\landing::class, 'view'],
                ['slug' => $slug]
            );
            return new moodle_url($url);
        } catch (\Throwable $e) {
            debugging('Could not build the friendly landing URL: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return null;
        }
    }

    /**
     * Adds the read-only landing page URL with a copy button to the instance form.
     *
     * @param MoodleQuickForm $mform
     * @param int $enrolid
     * @return void
     */
    private function add_landing_url_element(MoodleQuickForm $mform, int $enrolid): void {
        global $PAGE;

        $url = $this->get_friendly_url($enrolid) ?? $this->get_landing_url($enrolid);
        if (!$url) {
            return;
        }

        $input = html_writer::empty_tag('input', [
            'type' => 'text',
            'id' => 'enrol_event_landingurl',
            'class' => 'form-control',
            'value' => $url->out(false),
            'readonly' => 'readonly',
            'aria-label' => get_string('landingurl', 'enrol_event'),
        ]);
        $button = html_writer::tag('button', get_string('copylandingurl', 'enrol_event'), [
            'type' => 'button',
            'class' => 'btn btn-secondary',
            'data-action' => 'copytoclipboard',
            'data-clipboard-target' => '#enrol_event_landingurl',
            'data-clipboard-success-message' => get_string('landingurlcopied', 'enrol_event'),
        ]);
        $mform->addElement(
            'static',
            'landingurl',
            get_string('landingurl', 'enrol_event'),
            html_writer::div($input . $button, 'input-group')
        );
        $mform->addHelpButton('landingurl', 'landingurl', 'enrol_event');
        $PAGE->requires->js_call_amd('core/copy_to_clipboard');
    }

    /**
     * Returns defaults for new instances.
     *
     * @return array
     */
    public function get_instance_defaults() {
        $start = (int) ceil((time() + WEEKSECS) / HOURSECS) * HOURSECS;

        return [
            'status' => ENROL_INSTANCE_ENABLED,
            'roleid' => $this->get_config('roleid'),
            'slug' => null,
            'timestart' => $start,
            'timeend' => $start + HOURSECS,
            'timezone' => '99',
            'modality' => self::MODALITY_ONLINE,
            'visibility' => self::VISIBILITY_PUBLIC,
            'maxplaces' => 0,
            'waitlist' => 0,
            'reminderhours' => (int) $this->get_config('reminderhours', 0),
            'sitecalendar' => 1,
            'emailsubject' => get_string('defaultemailsubject', 'enrol_event'),
            'emailbody' => get_string('defaultemailbody', 'enrol_event'),
            'emailbodyformat' => FORMAT_HTML,
        ];
    }

    /**
     * Adds form elements to the add/edit instance form.
     *
     * @param stdClass $instance enrol instance or null if it does not exist yet
     * @param MoodleQuickForm $mform
     * @param context $context
     * @return void
     */
    public function edit_instance_form($instance, MoodleQuickForm $mform, $context) {
        $instance = $this->prepare_form_instance($instance, $context);

        $this->add_registration_account_notice($mform);
        $this->add_general_elements($mform, $instance, $context);
        $this->add_event_elements($mform, $instance, $context);
        $this->add_registration_elements($mform);
        $this->add_privacy_and_email_elements($mform, $context);
        $this->add_reminder_elements($mform);
    }

    /**
     * Pre-fills the slug of a new instance with a suggestion from the course short name.
     *
     * @param MoodleQuickForm $mform
     * @param stdClass $instance
     * @return void
     */
    private function suggest_slug(MoodleQuickForm $mform, stdClass $instance): void {
        if (!empty($instance->id) || empty($instance->courseid)) {
            return;
        }
        $suggestion = slug_suggester::suggest(get_course($instance->courseid)->shortname);
        if ($suggestion !== '') {
            $mform->setDefault('slug', $suggestion);
        }
    }

    /**
     * Warns that registering needs a Moodle account when site self-registration is off.
     *
     * @param MoodleQuickForm $mform
     * @return void
     */
    private function add_registration_account_notice(MoodleQuickForm $mform): void {
        global $CFG, $OUTPUT;

        if (!empty($CFG->registerauth)) {
            return;
        }
        $notice = $OUTPUT->notification(
            get_string('registrationneedsaccount', 'enrol_event'),
            \core\output\notification::NOTIFY_WARNING
        );
        $mform->addElement('html', $notice);
    }

    /**
     * Loads the saved settings, the editors and the banner into the instance shown by the form.
     *
     * @param stdClass $instance
     * @param context $context
     * @return stdClass the same object, with the form values set
     */
    private function prepare_form_instance($instance, context $context) {
        if (!empty($instance->id) && ($record = $this->get_event_record($instance->id))) {
            foreach (self::FIELDS as $field) {
                $instance->$field = $record->$field;
            }
        }
        foreach (self::EDITORS as $field => $files) {
            $instance->$field = $instance->$field ?? '';
            $itemid = $files && !empty($instance->id) ? $instance->id : null;
            $options = self::get_field_editor_options($context, $field);
            $instance = file_prepare_standard_editor($instance, $field, $options, $context, 'enrol_event', $field, $itemid);
        }
        $instance = file_prepare_standard_filemanager(
            $instance,
            'banner',
            self::get_banner_options($context),
            $context,
            'enrol_event',
            'banner',
            empty($instance->id) ? null : $instance->id
        );

        return $instance;
    }

    /**
     * Adds the general elements of the instance form.
     *
     * @param MoodleQuickForm $mform
     * @param stdClass $instance
     * @param context $context
     * @return void
     */
    private function add_general_elements(MoodleQuickForm $mform, stdClass $instance, context $context): void {
        $mform->addElement('header', 'generalhdr', get_string('general'));
        $mform->addElement('text', 'name', get_string('custominstancename', 'enrol'), ['size' => '20', 'maxlength' => '255']);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'server');

        $options = [
            ENROL_INSTANCE_ENABLED => get_string('yes'),
            ENROL_INSTANCE_DISABLED => get_string('no'),
        ];
        $mform->addElement('select', 'status', get_string('status', 'enrol_event'), $options);
        $mform->addHelpButton('status', 'status', 'enrol_event');

        $roles = $this->extend_assignable_roles($context, $instance->roleid);
        $mform->addElement('select', 'roleid', get_string('role', 'enrol_event'), $roles);

        $options = [
            self::VISIBILITY_PUBLIC => get_string('visibilitypublic', 'enrol_event'),
            self::VISIBILITY_LOGGEDIN => get_string('visibilityloggedin', 'enrol_event'),
        ];
        $mform->addElement('select', 'visibility', get_string('visibility', 'enrol_event'), $options);
        $mform->addHelpButton('visibility', 'visibility', 'enrol_event');

        $mform->addElement('text', 'slug', get_string('slug', 'enrol_event'), ['size' => '40', 'maxlength' => '100']);
        $mform->setType('slug', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('slug', 'slug', 'enrol_event');
        $this->suggest_slug($mform, $instance);

        if (!empty($instance->id)) {
            $this->add_landing_url_element($mform, (int) $instance->id);
            $questionsurl = new moodle_url('/enrol/event/questions.php', ['enrolid' => $instance->id]);
            $mform->addElement(
                'static',
                'managequestions',
                get_string('questions', 'enrol_event'),
                html_writer::link($questionsurl, get_string('managequestions', 'enrol_event'))
            );
            if (has_capability('enrol/event:viewregistrations', $context)) {
                $reporturl = new moodle_url('/enrol/event/registrations.php', ['enrolid' => $instance->id]);
                $mform->addElement(
                    'static',
                    'viewregistrations',
                    get_string('registrations', 'enrol_event'),
                    html_writer::link($reporturl, get_string('viewregistrations', 'enrol_event'))
                );
            }
        }
    }

    /**
     * Adds the event elements of the instance form.
     *
     * @param MoodleQuickForm $mform
     * @param stdClass $instance
     * @param context $context
     * @return void
     */
    private function add_event_elements(MoodleQuickForm $mform, stdClass $instance, context $context): void {
        $mform->addElement('header', 'eventhdr', get_string('eventdetails', 'enrol_event'));
        $timezones = core_date::get_list_of_timezones($instance->timezone ?? '99', true);
        $timezones['99'] = get_string('timezoneeditor', 'enrol_event', core_date::get_user_timezone());
        $mform->addElement('select', 'timezone', get_string('eventtimezone', 'enrol_event'), $timezones);
        $mform->addHelpButton('timezone', 'eventtimezone', 'enrol_event');

        $dateoptions = ['step' => 5, 'timezone' => self::get_form_timezone($instance)];
        $mform->addElement('date_time_selector', 'timestart', get_string('timestart', 'enrol_event'), $dateoptions);
        $mform->addHelpButton('timestart', 'timestart', 'enrol_event');
        $mform->addElement('date_time_selector', 'timeend', get_string('timeend', 'enrol_event'), $dateoptions);

        $options = [
            self::MODALITY_ONLINE => get_string('modalityonline', 'enrol_event'),
            self::MODALITY_ONSITE => get_string('modalityonsite', 'enrol_event'),
            self::MODALITY_HYBRID => get_string('modalityhybrid', 'enrol_event'),
        ];
        $mform->addElement('select', 'modality', get_string('modality', 'enrol_event'), $options);

        $mform->addElement('text', 'location', get_string('location', 'enrol_event'), ['size' => '60', 'maxlength' => '255']);
        $mform->setType('location', PARAM_TEXT);
        $mform->addHelpButton('location', 'location', 'enrol_event');
        $mform->hideIf('location', 'modality', 'eq', self::MODALITY_ONLINE);

        $mform->addElement('text', 'meetingurl', get_string('meetingurl', 'enrol_event'), ['size' => '60', 'maxlength' => '1333']);
        $mform->setType('meetingurl', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('meetingurl', 'meetingurl', 'enrol_event');
        $mform->hideIf('meetingurl', 'modality', 'eq', self::MODALITY_ONSITE);

        $mform->addElement(
            'filemanager',
            'banner_filemanager',
            get_string('banner', 'enrol_event'),
            null,
            self::get_banner_options($context)
        );
        $mform->addHelpButton('banner_filemanager', 'banner', 'enrol_event');

        $mform->addElement('textarea', 'summary', get_string('summary', 'enrol_event'), ['rows' => 3, 'cols' => 60]);
        $mform->setType('summary', PARAM_TEXT);
        $mform->addHelpButton('summary', 'summary', 'enrol_event');

        $mform->addElement(
            'editor',
            'description_editor',
            get_string('description', 'enrol_event'),
            null,
            self::get_editor_options($context)
        );
        $mform->setType('description_editor', PARAM_RAW);
        $mform->addHelpButton('description_editor', 'description', 'enrol_event');
    }

    /**
     * Adds the registration elements of the instance form.
     *
     * @param MoodleQuickForm $mform
     * @return void
     */
    private function add_registration_elements(MoodleQuickForm $mform): void {
        $mform->addElement('header', 'registrationhdr', get_string('registration', 'enrol_event'));
        $mform->addElement('date_time_selector', 'enrolstartdate', get_string('registrationopens', 'enrol_event'), [
            'optional' => true,
            'step' => 5,
        ]);
        $mform->addHelpButton('enrolstartdate', 'registrationopens', 'enrol_event');
        $mform->addElement('date_time_selector', 'enrolenddate', get_string('registrationcloses', 'enrol_event'), [
            'optional' => true,
            'step' => 5,
        ]);
        $mform->addHelpButton('enrolenddate', 'registrationcloses', 'enrol_event');

        $mform->addElement('text', 'maxplaces', get_string('maxplaces', 'enrol_event'), ['size' => '6']);
        $mform->setType('maxplaces', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('maxplaces', 'maxplaces', 'enrol_event');

        $mform->addElement('advcheckbox', 'waitlist', get_string('waitlist', 'enrol_event'));
        $mform->addHelpButton('waitlist', 'waitlist', 'enrol_event');
    }

    /**
     * Adds the privacy notice and the confirmation email elements of the instance form.
     *
     * @param MoodleQuickForm $mform
     * @param context $context
     * @return void
     */
    private function add_privacy_and_email_elements(MoodleQuickForm $mform, context $context): void {
        $mform->addElement('header', 'privacyhdr', get_string('privacy', 'enrol_event'));
        $mform->addElement(
            'editor',
            'privacynotice_editor',
            get_string('privacynotice', 'enrol_event'),
            null,
            self::get_editor_options($context)
        );
        $mform->setType('privacynotice_editor', PARAM_RAW);
        $mform->addHelpButton('privacynotice_editor', 'privacynotice', 'enrol_event');

        $mform->addElement('header', 'emailhdr', get_string('confirmationemail', 'enrol_event'));
        $mform->addElement('text', 'emailsubject', get_string('emailsubject', 'enrol_event'), [
            'size' => '60',
            'maxlength' => '255',
        ]);
        $mform->setType('emailsubject', PARAM_TEXT);
        $mform->addHelpButton('emailsubject', 'emailsubject', 'enrol_event');
        $mform->addElement(
            'editor',
            'emailbody_editor',
            get_string('emailbody', 'enrol_event'),
            null,
            self::get_text_editor_options($context)
        );
        $mform->setType('emailbody_editor', PARAM_RAW);
        $mform->addHelpButton('emailbody_editor', 'emailbody', 'enrol_event');
    }

    /**
     * Adds the reminder and calendar elements of the instance form.
     *
     * @param MoodleQuickForm $mform
     * @return void
     */
    private function add_reminder_elements(MoodleQuickForm $mform): void {
        $mform->addElement('header', 'remindershdr', get_string('remindersandcalendar', 'enrol_event'));
        $mform->addElement('text', 'reminderhours', get_string('reminderhours', 'enrol_event'), ['size' => '6']);
        $mform->setType('reminderhours', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('reminderhours', 'reminderhours', 'enrol_event');

        $mform->addElement('advcheckbox', 'sitecalendar', get_string('sitecalendar', 'enrol_event'));
        $mform->addHelpButton('sitecalendar', 'sitecalendar', 'enrol_event');
    }

    /**
     * Validates the add/edit instance form data.
     *
     * @param array $data
     * @param array $files
     * @param stdClass $instance
     * @param context $context
     * @return array element name => error
     */
    public function edit_instance_validation($data, $files, $instance, $context) {
        $values = $data;
        $values['emailbody'] = $data['emailbody_editor']['text'] ?? ($data['emailbody'] ?? '');
        $enrolid = (int) ($instance->id ?? 0);
        $stored = $enrolid ? $this->get_event_record($enrolid) : null;

        $errors = [];
        foreach ($this->check_values($values, $enrolid, $stored->timezone ?? null) as $element => [$identifier, $a]) {
            $errors[$element] = get_string($identifier, 'enrol_event', $a);
        }

        return $errors;
    }

    /**
     * Adds a new instance. Only one instance per course is allowed.
     *
     * The event times are absolute timestamps. The form converts the times typed in the event
     * timezone before they reach this method, see {@see self::get_form_timezone()}.
     *
     * @param stdClass $course
     * @param array|null $fields instance fields, core enrol columns plus the enrol_event settings
     * @return int id of the new enrol instance
     * @throws moodle_exception when the course has an instance already or a field is not valid
     */
    public function add_instance($course, ?array $fields = null) {
        global $DB;

        if ($DB->record_exists('enrol', ['courseid' => $course->id, 'enrol' => $this->get_name()])) {
            throw new moodle_exception('oneinstancepercourse', 'enrol_event');
        }

        $data = $this->normalise_data((object) (array) $fields);
        if (empty($data->timestart) || empty($data->timeend)) {
            throw new moodle_exception('errormissingtimes', 'enrol_event');
        }
        $this->assert_valid($this->collect_values($data, []), 0, null);

        $corefields = array_intersect_key(
            (array) $data,
            array_flip(['name', 'status', 'roleid', 'enrolstartdate', 'enrolenddate'])
        );
        if (!isset($corefields['roleid'])) {
            $corefields['roleid'] = (int) $this->get_config('roleid', 0);
        }

        $transaction = $DB->start_delegated_transaction();
        $enrolid = parent::add_instance($course, $corefields);
        $this->save_event($enrolid, (int) $course->id, $data, null);
        $transaction->allow_commit();

        calendar_sync::sync($enrolid);

        return $enrolid;
    }

    /**
     * Updates an instance.
     *
     * @param stdClass $instance enrol instance
     * @param stdClass $data modified instance fields
     * @return bool
     * @throws moodle_exception when a field is not valid
     */
    public function update_instance($instance, $data) {
        global $DB;

        $existing = $this->get_event_record($instance->id);
        $data = $this->normalise_data(clone $data);

        $base = [
            'name' => $instance->name ?? '',
            'enrolstartdate' => $instance->enrolstartdate ?? 0,
            'enrolenddate' => $instance->enrolenddate ?? 0,
        ];
        foreach (self::FIELDS as $field) {
            if ($existing && isset($existing->$field)) {
                $base[$field] = $existing->$field;
            }
        }
        $this->assert_valid($this->collect_values($data, $base), $existing ? (int) $instance->id : 0, $existing->timezone ?? null);

        $transaction = $DB->start_delegated_transaction();
        $result = parent::update_instance($instance, $data);
        $this->save_event((int) $instance->id, (int) $instance->courseid, $data, $existing);
        $transaction->allow_commit();

        calendar_sync::sync((int) $instance->id);

        // More places, or an instance enabled again, may let waiting users in.
        waitlist_manager::promote_available((int) $instance->id);

        return $result;
    }

    /**
     * Updates the status of an instance. A disabled instance has no calendar events.
     *
     * @param stdClass $instance enrol instance
     * @param int $newstatus ENROL_INSTANCE_ENABLED or ENROL_INSTANCE_DISABLED
     * @return void
     */
    public function update_status($instance, $newstatus) {
        parent::update_status($instance, $newstatus);
        calendar_sync::sync((int) $instance->id);
    }

    /**
     * Deletes an instance with its settings, files, questions and registrations.
     *
     * The parent runs first so core fires its hook and unenrols the users. The database work is
     * atomic. The files go last, because their deletion cannot be rolled back.
     *
     * @param stdClass $instance enrol instance
     * @return void
     */
    public function delete_instance($instance) {
        global $DB;

        $context = context_course::instance($instance->courseid, IGNORE_MISSING);

        $transaction = $DB->start_delegated_transaction();
        parent::delete_instance($instance);
        cleanup::delete_instance_records((int) $instance->id);
        $transaction->allow_commit();

        if ($context) {
            cleanup::delete_instance_files((int) $context->id, (int) $instance->id);
        }
    }

    /**
     * Restores an instance from a backup.
     *
     * Only the core enrol row is created here, through the parent method: the guarded add_instance()
     * would refuse the data and the settings are restored by the backup plugin. A course has at
     * most one instance, so an existing one receives the restored enrolments and keeps its settings.
     *
     * @param restore_enrolments_structure_step $step
     * @param stdClass $data
     * @param stdClass $course
     * @param int $oldid
     * @return void
     */
    public function restore_instance(restore_enrolments_structure_step $step, stdClass $data, $course, $oldid) {
        global $DB;

        $existing = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => $this->get_name()], '*', IGNORE_MULTIPLE);
        if ($existing) {
            $step->set_mapping('enrol', $oldid, $existing->id);
            return;
        }
        $step->set_mapping('enrol', $oldid, parent::add_instance($course, (array) $data));
    }

    /**
     * Restores a user enrolment.
     *
     * @param restore_enrolments_structure_step $step
     * @param stdClass $data
     * @param stdClass $instance
     * @param int $userid
     * @param int $oldinstancestatus
     * @return void
     */
    public function restore_user_enrolment(restore_enrolments_structure_step $step, $data, $instance, $userid, $oldinstancestatus) {
        $this->enrol_user($instance, $userid, null, $data->timestart, $data->timeend, $data->status);
    }

    /**
     * Restores a role assignment, the plugin does not own its roles.
     *
     * @param stdClass $instance
     * @param int $roleid
     * @param int $userid
     * @param int $contextid
     * @return void
     */
    public function restore_role_assignment($instance, $roleid, $userid, $contextid) {
        role_assign($roleid, $userid, $contextid, '', 0);
    }

    /**
     * Returns the timezone the date selectors of the instance form work in.
     *
     * The selector converts the typed wall clock time when the form is built, so the timezone has
     * to be known then: the submitted one, else the stored one, else the user timezone (99).
     *
     * @param stdClass $instance instance, with the event settings loaded when it exists
     * @return string
     */
    private static function get_form_timezone(stdClass $instance): string {
        $zones = core_date::get_list_of_timezones(null, true);
        $submitted = optional_param('timezone', null, PARAM_RAW);
        if ($submitted !== null && array_key_exists($submitted, $zones)) {
            return (string) $submitted;
        }
        $stored = (string) ($instance->timezone ?? '99');
        return array_key_exists($stored, $zones) ? $stored : '99';
    }

    /**
     * Turns the "editor's timezone" option into a real timezone identifier.
     *
     * An empty value or 99 is replaced by the timezone of the current user, so the stored zone
     * never depends on who reads it later. A named zone is kept as it is.
     *
     * @param string|null $timezone
     * @return string
     */
    private static function resolve_timezone(?string $timezone): string {
        $timezone = trim((string) $timezone);
        if ($timezone === '' || $timezone === '99') {
            return core_date::get_user_timezone();
        }
        return $timezone;
    }

    /**
     * Builds an error entry.
     *
     * @param string $identifier string identifier in enrol_event
     * @param mixed $a string parameter
     * @return array
     */
    private static function error(string $identifier, $a = null): array {
        return [$identifier, $a];
    }

    /**
     * Checks the settings of an instance. Shared by the form validation and the programmatic methods.
     *
     * @param array $values name, enrolstartdate, enrolenddate and the enrol_event settings, in effect after the change
     * @param int $enrolid enrol instance that owns the slug, 0 when new
     * @param string|null $storedtimezone timezone already saved, accepted even if it is no longer a known one
     * @return array element name => [string identifier, string parameter]
     */
    private function check_values(array $values, int $enrolid, ?string $storedtimezone): array {
        $modality = filter_var($values['modality'] ?? self::MODALITY_ONLINE, FILTER_VALIDATE_INT);
        if ($modality === self::MODALITY_ONLINE) {
            // The hidden field of the other modality is ignored: hideIf works in the browser only.
            $lengthvalues = array_diff_key($values, ['location' => true]);
        } else {
            $lengthvalues = $values;
        }

        return array_merge(
            self::check_dates($values),
            self::check_timezone($values, $storedtimezone),
            self::check_modality($modality),
            self::check_meeting_url($values, $modality),
            self::check_lengths($lengthvalues),
            $this->check_slug($values, $enrolid),
            self::check_numbers($values),
            self::check_placeholders($values)
        );
    }

    /**
     * Checks the event dates and the registration window.
     *
     * @param array $values see {@see self::check_values()}
     * @return array
     */
    private static function check_dates(array $values): array {
        $timestart = (int) ($values['timestart'] ?? 0);
        $timeend = (int) ($values['timeend'] ?? 0);
        if (!$timestart && !$timeend) {
            return [];
        }
        $opens = (int) ($values['enrolstartdate'] ?? 0);
        $closes = (int) ($values['enrolenddate'] ?? 0);

        $errors = [];
        if ($timeend <= $timestart) {
            $errors['timeend'] = self::error('errorendbeforestart');
        }
        return $errors + self::check_window_order($opens, $closes, $timeend) + self::check_close_after_end($closes, $timeend);
    }

    /**
     * Checks that the registration opens before it closes and before the event ends.
     *
     * @param int $opens
     * @param int $closes
     * @param int $timeend
     * @return array
     */
    private static function check_window_order(int $opens, int $closes, int $timeend): array {
        if ($opens && $closes && $closes <= $opens) {
            return ['enrolenddate' => self::error('errorclosebeforeopen')];
        }
        if ($opens && $timeend && $opens >= $timeend) {
            return ['enrolstartdate' => self::error('erroropenafterend')];
        }
        return [];
    }

    /**
     * Checks that the registration closes before the event ends.
     *
     * @param int $closes
     * @param int $timeend
     * @return array
     */
    private static function check_close_after_end(int $closes, int $timeend): array {
        return $closes && $timeend && $closes > $timeend ? ['enrolenddate' => self::error('errorcloseafterend')] : [];
    }

    /**
     * Checks the timezone.
     *
     * @param array $values see {@see self::check_values()}
     * @param string|null $storedtimezone
     * @return array
     */
    private static function check_timezone(array $values, ?string $storedtimezone): array {
        if (!isset($values['timezone'])) {
            return [];
        }
        $timezone = (string) $values['timezone'];
        if (array_key_exists($timezone, core_date::get_list_of_timezones(null, true)) || $timezone === $storedtimezone) {
            return [];
        }
        return ['timezone' => self::error('errorinvalidtimezone')];
    }

    /**
     * Checks the modality.
     *
     * @param int|false $modality
     * @return array
     */
    private static function check_modality($modality): array {
        if (in_array($modality, [self::MODALITY_ONLINE, self::MODALITY_ONSITE, self::MODALITY_HYBRID], true)) {
            return [];
        }
        return ['modality' => self::error('errorinvalidmodality')];
    }

    /**
     * Checks the meeting URL, ignored for an on site event.
     *
     * @param array $values see {@see self::check_values()}
     * @param int|false $modality
     * @return array
     */
    private static function check_meeting_url(array $values, $modality): array {
        $meetingurl = trim((string) ($values['meetingurl'] ?? ''));
        if ($meetingurl === '' || $modality === self::MODALITY_ONSITE) {
            return [];
        }
        if (core_text::strlen($meetingurl) > self::LENGTHS['meetingurl']) {
            return ['meetingurl' => self::error('errortoolong', self::LENGTHS['meetingurl'])];
        }
        if (!preg_match('~^https?://~i', $meetingurl) || clean_param($meetingurl, PARAM_URL) !== $meetingurl) {
            return ['meetingurl' => self::error('errorinvalidurl')];
        }
        return [];
    }

    /**
     * Checks the length of the text settings.
     *
     * @param array $values see {@see self::check_values()}
     * @return array
     */
    private static function check_lengths(array $values): array {
        $errors = [];
        foreach (['name', 'location', 'summary', 'emailsubject'] as $field) {
            if (core_text::strlen((string) ($values[$field] ?? '')) > self::LENGTHS[$field]) {
                $errors[$field] = self::error('errortoolong', self::LENGTHS[$field]);
            }
        }
        return $errors;
    }

    /**
     * Checks the slug format and that it is free.
     *
     * @param array $values see {@see self::check_values()}
     * @param int $enrolid enrol instance that owns the slug, 0 when new
     * @return array
     */
    private function check_slug(array $values, int $enrolid): array {
        $slug = trim((string) ($values['slug'] ?? ''));
        if ($slug === '') {
            return [];
        }
        if (!self::is_valid_slug($slug)) {
            return ['slug' => self::error('invalidslug')];
        }
        return $this->slug_in_use($slug, $enrolid) ? ['slug' => self::error('slugtaken')] : [];
    }

    /**
     * Checks the places and the reminder hours.
     *
     * @param array $values see {@see self::check_values()}
     * @return array
     */
    private static function check_numbers(array $values): array {
        $errors = [];
        if (isset($values['maxplaces']) && !self::is_whole_between($values['maxplaces'], 0, self::MAXPLACES)) {
            $errors['maxplaces'] = self::error('errorinvalidplaces', self::MAXPLACES);
        }
        if (!self::is_whole_between($values['reminderhours'] ?? 0, 0, self::MAXREMINDERHOURS)) {
            $errors['reminderhours'] = self::error('errorinvalidreminderhours');
        }
        return $errors;
    }

    /**
     * Checks the placeholders of the email subject and body.
     *
     * @param array $values see {@see self::check_values()}
     * @return array
     */
    private static function check_placeholders(array $values): array {
        $errors = [];
        $texts = ['emailsubject' => $values['emailsubject'] ?? '', 'emailbody_editor' => $values['emailbody'] ?? ''];
        foreach ($texts as $element => $text) {
            $unknown = self::find_unknown_placeholders((string) $text);
            if ($unknown === null) {
                $errors[$element] = self::error('errorplaceholdersyntax');
            } else if ($unknown) {
                $errors[$element] = self::error('errorunknownplaceholder', implode(', ', $unknown));
            }
        }
        return $errors;
    }

    /**
     * Checks that a value is a whole number in a range.
     *
     * @param mixed $value
     * @param int $min
     * @param int $max
     * @return bool
     */
    private static function is_whole_between($value, int $min, int $max): bool {
        $options = ['options' => ['min_range' => $min, 'max_range' => $max]];
        return !is_bool($value) && !is_array($value) && filter_var($value, FILTER_VALIDATE_INT, $options) !== false;
    }

    /**
     * Throws for the first invalid setting.
     *
     * @param array $values see {@see self::check_values()}
     * @param int $enrolid
     * @param string|null $storedtimezone
     * @return void
     */
    private function assert_valid(array $values, int $enrolid, ?string $storedtimezone): void {
        $errors = $this->check_values($values, $enrolid, $storedtimezone);
        if ($errors) {
            [$identifier, $a] = reset($errors);
            throw new moodle_exception($identifier, 'enrol_event', '', $a);
        }
    }

    /**
     * Trims the text settings and turns empty optional ones into null.
     *
     * @param stdClass $data instance data, changed in place
     * @return stdClass
     */
    private function normalise_data(stdClass $data): stdClass {
        foreach (['name', 'slug', 'location', 'meetingurl', 'summary', 'emailsubject', 'timezone'] as $field) {
            if (property_exists($data, $field) && is_string($data->$field)) {
                $data->$field = trim($data->$field);
            }
        }
        foreach (['slug', 'location', 'meetingurl', 'summary'] as $field) {
            if (property_exists($data, $field) && $data->$field === '') {
                $data->$field = null;
            }
        }
        return $data;
    }

    /**
     * Overlays the settings present in the data on the current values.
     *
     * @param stdClass $data
     * @param array $base current values
     * @return array
     */
    private function collect_values(stdClass $data, array $base): array {
        $values = $base;
        foreach (array_merge(self::FIELDS, ['name', 'enrolstartdate', 'enrolenddate']) as $field) {
            if (property_exists($data, $field)) {
                $values[$field] = $data->$field;
            }
        }
        $editor = $data->emailbody_editor ?? null;
        if (is_array($editor) && isset($editor['text'])) {
            $values['emailbody'] = $editor['text'];
        }
        return $values;
    }

    /**
     * Checks whether a slug belongs to an instance other than the given one.
     *
     * @param string $slug
     * @param int $enrolid enrol instance that may own the slug
     * @return bool
     */
    private function slug_in_use(string $slug, int $enrolid): bool {
        global $DB;

        return $DB->record_exists_select('enrol_event', 'slug = :slug AND enrolid <> :enrolid', [
            'slug' => $slug,
            'enrolid' => $enrolid,
        ]);
    }

    /**
     * Inserts or updates the enrol_event row and saves the editor and banner files.
     *
     * @param int $enrolid
     * @param int $courseid
     * @param stdClass $data
     * @param stdClass|null $row existing row, null to insert
     * @return stdClass the saved row
     */
    private function save_event(int $enrolid, int $courseid, stdClass $data, ?stdClass $row): stdClass {
        global $DB, $USER;

        $now = time();
        $isnew = $row === null;
        $row ??= self::new_event_row($enrolid, $courseid, $now);
        $data = $this->save_files(clone $data, $enrolid, context_course::instance($courseid));

        $this->fill_event_row($row, $data, $isnew);
        $row->timemodified = $now;
        $row->usermodified = $USER->id;

        if ($isnew) {
            $row->id = $DB->insert_record('enrol_event', $row);
        } else {
            $DB->update_record('enrol_event', $row);
        }

        return $row;
    }

    /**
     * Returns a new enrol_event row with the defaults of the columns the data may lack.
     *
     * @param int $enrolid
     * @param int $courseid
     * @param int $now
     * @return stdClass
     */
    private static function new_event_row(int $enrolid, int $courseid, int $now): stdClass {
        return (object) [
            'enrolid' => $enrolid,
            'courseid' => $courseid,
            'timestart' => 0,
            'timeend' => 0,
            'timezone' => '99',
            'modality' => self::MODALITY_ONLINE,
            'descriptionformat' => FORMAT_HTML,
            'visibility' => self::VISIBILITY_PUBLIC,
            'maxplaces' => 0,
            'waitlist' => 0,
            'privacynoticeformat' => FORMAT_HTML,
            'emailbodyformat' => FORMAT_HTML,
            'timecreated' => $now,
        ];
    }

    /**
     * Saves the files of the editors and of the banner, and returns the data with the editor texts resolved.
     *
     * @param stdClass $data
     * @param int $enrolid
     * @param context_course $context
     * @return stdClass
     */
    private function save_files(stdClass $data, int $enrolid, context_course $context): stdClass {
        foreach (array_keys(self::EDITORS) as $field) {
            if (isset($data->{$field . '_editor'})) {
                $data = file_postupdate_standard_editor(
                    $data,
                    $field,
                    self::get_field_editor_options($context, $field),
                    $context,
                    'enrol_event',
                    $field,
                    $enrolid
                );
            }
        }
        if (isset($data->banner_filemanager)) {
            file_postupdate_standard_filemanager(
                $data,
                'banner',
                self::get_banner_options($context),
                $context,
                'enrol_event',
                'banner',
                $enrolid
            );
        }
        return $data;
    }

    /**
     * Copies the settings of the data into the row and normalises them.
     *
     * @param stdClass $row changed in place
     * @param stdClass $data
     * @param bool $isnew whether the row is not saved yet
     * @return void
     */
    private function fill_event_row(stdClass $row, stdClass $data, bool $isnew): void {
        foreach (self::FIELDS as $field) {
            if (property_exists($data, $field)) {
                $row->$field = $data->$field;
            }
        }

        $this->clean_row_text($row);
        if ($isnew) {
            $this->set_new_row_defaults($row, $data);
        }
        $this->cast_row_numbers($row);

        // The field of the other modality is cleared, so a stale value does not come back later.
        if ($row->modality === self::MODALITY_ONSITE) {
            $row->meetingurl = null;
        } else if ($row->modality === self::MODALITY_ONLINE) {
            $row->location = null;
        }
    }

    /**
     * Cleans the slug, the timezone and the description of the row.
     *
     * @param stdClass $row changed in place
     * @return void
     */
    private function clean_row_text(stdClass $row): void {
        $row->slug = isset($row->slug) && trim($row->slug) !== '' ? trim($row->slug) : null;
        $row->timezone = self::resolve_timezone($row->timezone ?? null);
        if (isset($row->description) && trim($row->description) === '') {
            $row->description = null;
        }
    }

    /**
     * Casts the numeric columns of the row to integers and keeps the places at zero or more.
     *
     * @param stdClass $row changed in place
     * @return void
     */
    private function cast_row_numbers(stdClass $row): void {
        $intfields = ['timestart', 'timeend', 'modality', 'visibility', 'maxplaces', 'waitlist', 'reminderhours', 'sitecalendar'];
        foreach ($intfields as $field) {
            $row->$field = (int) ($row->$field ?? 0);
        }
        $row->maxplaces = max(0, $row->maxplaces);
    }

    /**
     * Sets the site calendar and reminder defaults of a new row when the data does not give them.
     *
     * @param stdClass $row changed in place
     * @param stdClass $data
     * @return void
     */
    private function set_new_row_defaults(stdClass $row, stdClass $data): void {
        if (!property_exists($data, 'sitecalendar')) {
            $row->sitecalendar = (int) ($row->visibility == self::VISIBILITY_PUBLIC);
        }
        if (!property_exists($data, 'reminderhours')) {
            $row->reminderhours = (int) $this->get_config('reminderhours', 0);
        }
    }

    /**
     * Gets the roles the current user can assign, plus the instance default.
     *
     * @param context $context
     * @param int $defaultrole
     * @return array role id => role name
     */
    public function extend_assignable_roles($context, $defaultrole) {
        global $DB;

        $roles = get_assignable_roles($context, ROLENAME_BOTH);
        if ($defaultrole && !isset($roles[$defaultrole])) {
            if ($role = $DB->get_record('role', ['id' => $defaultrole])) {
                $roles[$defaultrole] = role_get_name($role, $context, ROLENAME_BOTH);
            }
        }
        return $roles;
    }
}

/**
 * Serves the files of the landing page: banner, description and privacy notice.
 *
 * A file is served only when the landing page is visible to the requester.
 *
 * @param stdClass $course course
 * @param stdClass|null $cm course module, always null here
 * @param context $context
 * @param string $filearea
 * @param array $args remaining path: item id, optional folders and file name
 * @param bool $forcedownload
 * @param array $options
 * @return bool false when the file cannot be served, else the function does not return
 */
function enrol_event_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    if (!enrol_event_can_serve_file($context, $filearea, $args)) {
        return false;
    }

    $itemid = (int) array_shift($args);
    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
    $file = get_file_storage()->get_file($context->id, 'enrol_event', $filearea, $itemid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }

    send_stored_file($file, null, 0, $forcedownload, $options);
}

/**
 * Whether the requester may be served a file of the landing page in this context.
 *
 * @param context $context
 * @param string $filearea
 * @param array $args remaining path: item id, optional folders and file name
 * @return bool
 */
function enrol_event_can_serve_file($context, $filearea, $args): bool {
    if ($context->contextlevel != CONTEXT_COURSE || !in_array($filearea, ['banner', 'description', 'privacynotice'], true)) {
        return false;
    }
    if (count($args) < 2) {
        return false;
    }

    $landing = landing_locator::find((int) $args[0]);
    return $landing
        && (int) $landing->course->id === (int) $context->instanceid
        && landing_access::check($landing) === landing_access::ALLOW;
}
