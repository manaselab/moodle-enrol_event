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
 * Strings for component 'enrol_event', language 'en'.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['aboutevent'] = 'About this event';
$string['addtocalendar'] = 'Add to calendar';
$string['alreadyenrolled'] = 'You already have access to this space.';
$string['attended'] = 'Attended';
$string['attendedmark'] = 'Mark as attended';
$string['attendedunmark'] = 'Remove attended mark';
$string['banner'] = 'Banner image';
$string['banner_help'] = 'Image shown at the top of the landing page. If empty, the course overview image is used.';
$string['cachedef_ratelimit'] = 'Registration attempt counters';
$string['calendargoogle'] = 'Google Calendar';
$string['calendarics'] = 'Download .ics file';
$string['calendaroutlook'] = 'Outlook on the web';
$string['cancelconfirm'] = 'Do you want to cancel your registration?';
$string['cancelconfirmbutton'] = 'Confirm cancellation';
$string['cancelkeep'] = 'Keep my registration';
$string['cancelregistration'] = 'Cancel my registration';
$string['cancelregistrationaction'] = 'Cancel registration';
$string['confirmationemail'] = 'Confirmation email';
$string['confirmattended'] = 'Mark {$a} as attended?';
$string['confirmcancel'] = 'Cancel the registration of {$a}? If a place is freed, the next person on the waiting list is moved in.';
$string['confirmpromote'] = 'Move {$a} from the waiting list and enrol the user, even if the event is full?';
$string['confirmresend'] = 'Send the registration message to {$a} again?';
$string['confirmunattended'] = 'Remove the attended mark of {$a}?';
$string['consent'] = 'I have read the privacy notice and I agree to the processing of my data for this event.';
$string['copylandingurl'] = 'Copy';
$string['defaultemailbody'] = '<p>Hello {firstname},</p><p>Your registration for {eventname} is confirmed.</p><p>Date: {eventdate}</p><p>Location: {location}</p><p>Meeting link: {meetingurl}</p><p>If you can no longer attend, you can cancel your registration here: {cancelurl}</p>';
$string['defaultemailsubject'] = 'Registration confirmed: {eventname}';
$string['defaultreminderhours'] = 'Default reminder hours';
$string['defaultreminderhours_desc'] = 'Hours before the event start to send the reminder. Zero disables the reminder.';
$string['defaultrole'] = 'Default role assignment';
$string['defaultrole_desc'] = 'Role assigned to users when they register for an event.';
$string['description'] = 'Description';
$string['description_help'] = 'Full description of the event, shown on the landing page. If empty, the course summary is shown instead.';
$string['emailbody'] = 'Email body';
$string['emailbody_help'] = 'Body of the confirmation message. Allowed placeholders: {firstname}, {eventname}, {eventdate}, {location}, {meetingurl}, {cancelurl}.';
$string['emailsubject'] = 'Email subject';
$string['emailsubject_help'] = 'Subject of the confirmation message. Allowed placeholders: {firstname}, {eventname}, {eventdate}, {location}, {meetingurl}, {cancelurl}.';
$string['entityregistration'] = 'Event registration';
$string['erroralreadyenrolled'] = 'You already have access to this space.';
$string['erroralreadyregistered'] = 'You are already registered for this event.';
$string['errorcloseafterend'] = 'Registration must not close after the event ends.';
$string['errorclosebeforeopen'] = 'Registration must close after it opens.';
$string['errorconsentrequired'] = 'You must accept the privacy notice to register.';
$string['errorendbeforestart'] = 'The event must end after it starts.';
$string['erroreventfull'] = 'This event is full.';
$string['erroreventpast'] = 'This event has already ended.';
$string['errorinvalidanswer'] = 'Choose a valid answer.';
$string['errorinvalidmodality'] = 'Choose a valid modality.';
$string['errorinvalidplaces'] = 'Enter a whole number of places between 0 and {$a}.';
$string['errorinvalidreminderhours'] = 'Enter a whole number of hours between 0 and 9999.';
$string['errorinvalidtimezone'] = 'Choose a valid timezone.';
$string['errorinvalidurl'] = 'Enter a valid URL starting with http:// or https://.';
$string['errorlockbusy'] = 'Registration is busy right now. Try again in a moment.';
$string['errorloginrequired'] = 'You must log in to register.';
$string['errormissingtimes'] = 'Enter the event start and end.';
$string['errornotavailable'] = 'This event is not open for registration.';
$string['errornotopenyet'] = 'Registration has not opened yet.';
$string['errornotregistered'] = 'You are not registered for this event.';
$string['errornotwaiting'] = 'This registration is not on the waiting list.';
$string['erroropenafterend'] = 'Registration must open before the event ends.';
$string['errorplaceholdersyntax'] = 'Unbalanced braces. Use placeholders such as {firstname}, or remove the braces.';
$string['errorquestionduplicateoptions'] = 'Options must be different from each other.';
$string['errorquestionlabel'] = 'Enter the question text.';
$string['errorquestionnotfound'] = 'The question does not exist.';
$string['errorquestionoptions'] = 'Enter at least one option, one per line.';
$string['errorquestionoptionslocked'] = 'Options that already have answers cannot be removed or renamed. Missing: {$a}';
$string['errorquestiontype'] = 'Choose a valid question type.';
$string['errorquestiontypelocked'] = 'The type of a question that already has answers cannot be changed.';
$string['errorratelimit'] = 'Too many registration attempts. Try again later.';
$string['errorregistrationclosed'] = 'Registration is closed.';
$string['errorrequiredanswer'] = 'This question is required.';
$string['errortoolong'] = 'Enter at most {$a} characters.';
$string['errorunknownplaceholder'] = 'Unknown placeholders: {$a}';
$string['event:config'] = 'Configure event registration instances';
$string['event:manage'] = 'Manage event registrations';
$string['event:unenrol'] = 'Unenrol users from the event';
$string['event:unenrolself'] = 'Cancel own event registration';
$string['event:viewregistrations'] = 'View event registrations';
$string['eventdetails'] = 'Event details';
$string['eventregistrationcancelled'] = 'Event registration cancelled';
$string['eventregistrationcancelleddesc'] = 'The user with id \'{$a->userid}\' cancelled the registration of the user with id \'{$a->relateduserid}\' for the event of the enrol instance with id \'{$a->enrolid}\'.';
$string['eventregistrationcreated'] = 'Event registration created';
$string['eventregistrationcreateddesc'] = 'The user with id \'{$a->userid}\' registered the user with id \'{$a->relateduserid}\' for the event of the enrol instance with id \'{$a->enrolid}\'.';
$string['eventregistrationpromoted'] = 'Event registration promoted';
$string['eventregistrationpromoteddesc'] = 'The user with id \'{$a->relateduserid}\' was moved from the waiting list to the registered users of the event of the enrol instance with id \'{$a->enrolid}\'. Triggered by the user with id \'{$a->userid}\'.';
$string['eventregistrationwaitlisted'] = 'Event registration waitlisted';
$string['eventregistrationwaitlisteddesc'] = 'The user with id \'{$a->relateduserid}\' joined the waiting list of the event of the enrol instance with id \'{$a->enrolid}\'.';
$string['eventtimezone'] = 'Event timezone';
$string['eventtimezone_help'] = 'Timezone of the event. The event start and end are entered and shown in this timezone, whatever your own timezone is, and visitors see the event in it. Choose it before you enter the times. With the default option the times are in your own timezone, and that timezone is saved with the event, so the event does not move if you change your profile timezone later. The registration opening and closing dates always use your own timezone.';
$string['gotocourse'] = 'Go to the course';
$string['invalidslug'] = 'The slug must have 3 to 100 characters: lowercase letters, numbers and hyphens.';
$string['joinmeeting'] = 'Join the meeting';
$string['joinwaitlist'] = 'Join the waiting list';
$string['landingnotfound'] = 'This event does not exist or is not available.';
$string['landingurl'] = 'Landing page URL';
$string['landingurl_help'] = 'Address of the public page of this event. Share it to let people register. It uses the slug when the event has one, otherwise the instance id. After you change the slug, save the form to update this address.';
$string['landingurlcopied'] = 'Landing page URL copied to the clipboard.';
$string['location'] = 'Location';
$string['location_help'] = 'Address or room of the on-site event. Multilang tags are allowed.';
$string['managequestions'] = 'Manage registration questions';
$string['maxplaces'] = 'Maximum places';
$string['maxplaces_help'] = 'Number of places available. Zero means unlimited.';
$string['meetinglink'] = 'Meeting link';
$string['meetinglinkhidden'] = 'The meeting link is shown to registered users.';
$string['meetingurl'] = 'Online meeting URL';
$string['meetingurl_help'] = 'Link to the online meeting. Only registered users can see it.';
$string['messagecancelledbody'] = '<p>Hello {firstname},</p><p>Your registration for {eventname} has been cancelled.</p><p>If you want to register again, go to the event page: {landingurl}</p>';
$string['messagecancelledsubject'] = 'Registration cancelled: {eventname}';
$string['messagenotsent'] = 'The message to {$a} was not sent.';
$string['messagepromotedbody'] = '<p>Hello {firstname},</p><p>A place became free and you are now registered for {eventname}.</p><p>Date: {eventdate}</p><p>Location: {location}</p><p>Meeting link: {meetingurl}</p><p>If you can no longer attend, you can cancel your registration here: {cancelurl}</p>';
$string['messagepromotedsubject'] = 'A place is free for you: {eventname}';
$string['messageprovider:event_reminder'] = 'Event reminder';
$string['messageprovider:registration_cancelled'] = 'Registration cancelled';
$string['messageprovider:registration_confirmed'] = 'Registration confirmed';
$string['messageprovider:registration_promoted'] = 'Moved from the waiting list';
$string['messageprovider:registration_waitlisted'] = 'Added to the waiting list';
$string['messagereminderbody'] = '<p>Hello {firstname},</p><p>This is a reminder that {eventname} starts soon.</p><p>Date: {eventdate}</p><p>Location: {location}</p><p>Meeting link: {meetingurl}</p><p>Event page: {landingurl}</p><p>If you can no longer attend, you can cancel your registration here: {cancelurl}</p>';
$string['messageremindersubject'] = 'Reminder: {eventname}';
$string['messageresent'] = 'The message was sent to {$a}.';
$string['messagewaitlistedbody'] = '<p>Hello {firstname},</p><p>{eventname} is full and you are on the waiting list. You will be enrolled and notified if a place becomes free.</p><p>Date: {eventdate}</p><p>Event page: {landingurl}</p><p>To leave the waiting list, cancel your registration here: {cancelurl}</p>';
$string['messagewaitlistedsubject'] = 'You are on the waiting list: {eventname}';
$string['modality'] = 'Modality';
$string['modalityhybrid'] = 'Hybrid';
$string['modalityonline'] = 'Online';
$string['modalityonsite'] = 'On site';
$string['noquestions'] = 'This event has no registration questions yet.';
$string['oneinstancepercourse'] = 'A course can have only one event registration instance.';
$string['placesleft'] = '{$a->left} of {$a->total} places left';
$string['pluginname'] = 'Event registration';
$string['pluginname_desc'] = 'The event registration plugin lets users sign up for an event through a public landing page. Registered users are enrolled in the course. Optional capacity and waiting list.';
$string['privacy'] = 'Data protection';
$string['privacynotice'] = 'Data protection notice';
$string['privacynotice_help'] = 'Notice shown next to the consent checkbox in the registration form. Multilang tags are allowed.';
$string['promote'] = 'Move from the waiting list';
$string['questionadd'] = 'Add question';
$string['questionadded'] = 'Question added.';
$string['questioncolumn'] = '{$a}';
$string['questiondeleteconfirm'] = 'Delete the question "{$a->label}"? The {$a->answers} answers already given to it will be deleted too. This cannot be undone.';
$string['questiondeleted'] = 'Question deleted.';
$string['questionedit'] = 'Edit question';
$string['questionlabel'] = 'Question';
$string['questionlabel_help'] = 'Text shown to the user in the registration form, up to 255 characters. Multilang tags are allowed.';
$string['questionmovedown'] = 'Move down';
$string['questionmoveup'] = 'Move up';
$string['questionoptions'] = 'Options';
$string['questionoptions_help'] = 'One option per line. Used by radio buttons, dropdown and checkboxes questions only, ignored for the other types.';
$string['questionrequired'] = 'Required';
$string['questions'] = 'Registration questions';
$string['questiontype'] = 'Question type';
$string['questiontype_help'] = 'The type cannot be changed once users have answered the question.';
$string['questiontypecheckbox'] = 'Checkboxes';
$string['questiontypecountry'] = 'Country';
$string['questiontyperadio'] = 'Radio buttons';
$string['questiontypeselect'] = 'Dropdown';
$string['questiontypetext'] = 'Short text';
$string['questiontypetextarea'] = 'Long text';
$string['questionupdated'] = 'Question updated.';
$string['ratelimitip'] = 'Registration changes per IP address';
$string['ratelimitip_desc'] = 'Maximum registration changes (register or cancel) per IP address in 10 minutes.';
$string['ratelimituser'] = 'Registration changes per user';
$string['ratelimituser_desc'] = 'Maximum registration changes (register or cancel) per user in 10 minutes.';
$string['register'] = 'Register';
$string['registerbutton'] = 'Complete registration';
$string['registration'] = 'Registration';
$string['registrationattendedupdated'] = 'The attended mark of {$a} was updated.';
$string['registrationcancelled'] = 'Your registration has been cancelled.';
$string['registrationcancelledfor'] = 'The registration of {$a} was cancelled.';
$string['registrationcloses'] = 'Registration closes';
$string['registrationcloses_help'] = 'Last moment to register. It must not be later than the end of the event. Disabled means registration stays open until the event ends.';
$string['registrationcomplete'] = 'You are registered for this event.';
$string['registrationopens'] = 'Registration opens';
$string['registrationopens_help'] = 'First moment to register. Disabled means registration is open as soon as the instance is enabled.';
$string['registrationpromoted'] = '{$a} was moved from the waiting list and enrolled.';
$string['registrationquestions'] = 'Questions';
$string['registrations'] = 'Registrations';
$string['reminderhours'] = 'Reminder hours';
$string['reminderhours_help'] = 'Hours before the event start to send the reminder to registered users. Zero disables the reminder.';
$string['remindersandcalendar'] = 'Reminders and calendar';
$string['resendmessage'] = 'Send the message again';
$string['role'] = 'Assign role';
$string['sitecalendar'] = 'Show in the site calendar';
$string['sitecalendar_help'] = 'Also publish the event in the site calendar, so visitors and users not enrolled in the course can see it.';
$string['slug'] = 'Landing page slug';
$string['slug_help'] = 'Optional short name for the landing page address, for example spring-meetup. Use 3 to 100 lowercase letters, numbers or hyphens. It must be unique on the site.';
$string['slugtaken'] = 'This slug is already used by another event.';
$string['source'] = 'Source';
$string['sourcemanager'] = 'Added by a manager';
$string['sourceself'] = 'Self registration';
$string['status'] = 'Allow event registrations';
$string['status_help'] = 'If disabled, nobody can register for this event and the landing page is hidden.';
$string['statuscancelled'] = 'Cancelled';
$string['statusclosed'] = 'Closed';
$string['statusfull'] = 'Full';
$string['statusnotyet'] = 'Not yet open';
$string['statusopen'] = 'Open';
$string['statuspast'] = 'Past';
$string['statusregistered'] = 'Registered';
$string['statuswaiting'] = 'On the waiting list';
$string['summary'] = 'Short summary';
$string['summary_help'] = 'One or two sentences shown in the event header and in cards. Multilang tags are allowed.';
$string['tasksendreminders'] = 'Send event reminders';
$string['timecancelled'] = 'Cancelled on';
$string['timeconsented'] = 'Consent given on';
$string['timeend'] = 'Event end';
$string['timeregistered'] = 'Registered on';
$string['timestart'] = 'Event start';
$string['timestart_help'] = 'Date and time when the event starts, in the event timezone.';
$string['timezoneeditor'] = 'My timezone ({$a})';
$string['viewregistrations'] = 'View registrations';
$string['visibility'] = 'Landing page visibility';
$string['visibility_help'] = 'Public: anyone can see the landing page. Logged-in users only: visitors are asked to log in first. Registering always requires login.';
$string['visibilityloggedin'] = 'Logged-in users only';
$string['visibilitypublic'] = 'Public';
$string['waitingnotice'] = 'You are on the waiting list. You will be enrolled automatically if a place becomes free.';
$string['waitlist'] = 'Enable waiting list';
$string['waitlist_help'] = 'When all places are taken, new registrations join a waiting list. The first person on the list gets the place when someone cancels. Without a waiting list, registration closes when the event is full.';
$string['waitlistjoined'] = 'This event is full. You are on the waiting list and will be enrolled if a place becomes free.';
$string['waitlistnotice'] = 'This event is full. If you register, you join the waiting list and you are enrolled when a place becomes free.';
$string['when'] = 'When';
$string['where'] = 'Where';
$string['yourdetails'] = 'Your details';
