# Event registration (enrol_event)

Enrolment plugin for Moodle that publishes a course as an event. It gives the course a landing page with a Register button, a capacity limit, an optional waiting list, reminders and a registrations report.

Registered users are enrolled in the course with the role you choose.

## Requirements

- Moodle 5.2 (branch 502, `$plugin->requires = 2026042000`). No other Moodle version is supported.
- PHP 8.3 or later (the Moodle 5.2 minimum).
- Cron running, for reminders.
- The multilang filter, if you enter multilang text in event fields.

## Install

1. Copy the plugin to `public/enrol/event`.
2. Log in as admin and complete the upgrade at Site administration > Notifications.
3. Enable the plugin at Site administration > Plugins > Enrolments > Manage enrol plugins.
4. Purge all caches (Site administration > Development > Purge caches, or `php admin/cli/purge_caches.php`).

## Configuration

### Site settings

Site administration > Plugins > Enrolments > Event registration.

| Setting | Name | Default |
|---|---|---|
| Default role assignment | `enrol_event/roleid` | Student |
| Registration changes per user (10 minutes) | `enrol_event/ratelimituser` | 5 |
| Registration changes per IP address (10 minutes) | `enrol_event/ratelimitip` | 20 |
| Default reminder hours | `enrol_event/reminderhours` | 24 |

A rate limit of 0 turns that check off. A register or a cancel counts as one change.

### Instance

A course can have only one Event registration instance. Add it in the course at Participants > Enrolment methods > Add method > Event registration.

The landing page URL, the questions link and the registrations link appear only after the first save. Save, then open the instance again.

Form fields by section:

| Section | Fields |
|---|---|
| General | Custom instance name, Allow event registrations (enabled or not), Assign role, Landing page visibility (public or logged-in users only), Landing page slug, Landing page URL (read-only, with a Copy button), links to Questions and Registrations |
| Event details | Event timezone, Event start, Event end, Modality (online, on site, hybrid), Location, Online meeting URL, Banner image, Short summary, Description |
| Registration | Registration opens, Registration closes, Maximum places (0 is unlimited), Enable waiting list |
| Data protection | Data protection notice |
| Confirmation email | Email subject, Email body |
| Reminders and calendar | Reminder hours (0 disables), Show in the site calendar |

Notes:

- Event start and end are typed in the event timezone, not in your own. Choose the timezone first. Registration opens and closes use your own timezone.
- The slug has 3 to 100 lowercase letters, numbers or hyphens and is unique on the site. When you add an instance the field is pre-filled from the course short name (accents removed, other characters turned into hyphens, `-2`, `-3` added if the slug is taken). Edit or clear it. The edit form never changes an existing slug.
- The form shows a warning when self-registration is off on the site (`registerauth` empty). It does not block saving: the plugin only needs an authenticated user, whatever the authentication method, and without self-registration only existing users can register.
- The location is shown for on-site and hybrid events. The meeting URL is shown for online and hybrid events. It must start with `http://` or `https://`.
- The banner is one web image. Without it the landing page uses the course overview image.
- Without a description the landing page shows the course summary.
- The event title on the landing page is the course full name. The instance name is only the name of the enrolment method.
- Registration must open before the event ends and close no later than it ends.

### Capabilities

| Capability | Allowed by default | Use |
|---|---|---|
| `enrol/event:config` | manager, editingteacher | Add and edit the instance, manage questions |
| `enrol/event:manage` | manager, editingteacher | Promote, cancel, resend a message, mark attended |
| `enrol/event:viewregistrations` | manager, editingteacher, teacher | See and export the registrations report |
| `enrol/event:unenrol` | manager, editingteacher | Unenrol users from the participants page |
| `enrol/event:unenrolself` | student | Cancel your own registration |

A user on the waiting list can always cancel. A registered user needs `enrol/event:unenrolself`.

### Message providers

Each one is on by default for email and popup. Users can change it in their preferences.

| Provider | Sent when |
|---|---|
| `registration_confirmed` | The user is registered |
| `registration_waitlisted` | The user joins the waiting list |
| `registration_promoted` | The user is moved from the waiting list |
| `registration_cancelled` | The registration is cancelled |
| `event_reminder` | The reminder is due |

Messages are sent in the language of the recipient.

### Scheduled task

`\enrol_event\task\send_reminders`, every 15 minutes. It sends one reminder per registered user, when the event starts in the future and no more than "Reminder hours" from now. A second run sends nothing for the same user.

### Caches

`enrol_event/ratelimit`: application cache with the registration counters. TTL 600 seconds. With several web nodes, use a shared cache store or the limits are per node.

## Landing page

Two URLs, same page:

- `/enrol/event/view.php?id=<instanceid>`
- `/enrol/event/view.php?e=<slug>`
- `/r.php/enrol_event/<slug>` (friendly, needs a slug). It becomes `/enrol_event/<slug>` when the site has `$CFG->routerconfigured = true` and the web server rewrites unknown paths to the router.

The friendly URL redirects (302) to `view.php?e=<slug>`. It never looks the event up, so it does not reveal which slugs exist: `view.php` decides, and shows "not found" for unknown, disabled or hidden events. A slug that is not 3 to 100 lowercase letters, numbers or hyphens gives a 404.

The Landing page URL field of the instance form shows the one to share. It shows the friendly URL when there is a slug, else `view.php?id=<instanceid>`. The site calendar event, `.ics` files and messages keep the `view.php` URL.

Who sees it:

- Public instance and `forcelogin` off: anyone.
- Landing page visibility "Logged-in users only", or `forcelogin` on: visitors go to the login page and come back.
- Disabled instance or hidden course: "not found", except for users with `enrol/event:config`.

The page shows banner, title, summary, description, status, date and time in the event timezone, modality, location, places left, calendar links and the data protection notice. The meeting URL appears only for registered users. Other users see a hint.

Status values: Open, Full, Closed, Past, Not yet open, Registered, On the waiting list.

## Registration flows

Registering always needs a real account.

1. A visitor clicks Register. Moodle sends them to the site login (and its signup link, if self-registration is on) and returns them to the form.
2. The form shows name and email read-only, the questions, the data protection notice and a required consent checkbox.
3. On submit:
   - Places free: the user is enrolled and gets the confirmation message with an `.ics` file. They return to the landing page, which now shows a Go to the course button.
   - Event full and waiting list on: the user joins the list and gets the waiting list message.
   - Event full and waiting list off: the form is not offered and the page says the event is full.
4. A user already enrolled in the course by another method gets a notice and no form.

Registering again after a cancellation reuses the same row. If the event has ended, registering and cancelling are refused.

### Waiting list

The place goes to the oldest waiting user (by last submit time). It is given when a registration is cancelled, when a registered user is unenrolled by any route, and when a manager raises the maximum places. A manager can also promote someone by hand, even above capacity.

### Cancel

The landing page and the messages link to `/enrol/event/cancel.php?enrolid=<instanceid>`. The page requires login and shows "Do you want to cancel your registration?". Only the POST of the confirm button cancels, so opening the link changes nothing. The page cancels the registration of the logged-in user only. A manager cancels others from the report.

After a cancellation the next waiting user is promoted and notified.

## Questions

At `/enrol/event/questions.php?enrolid=<instanceid>` (link in the instance form). Types: short text, long text, radio buttons, dropdown, checkboxes, country.

- Label: up to 255 characters. Multilang tags are allowed.
- Options: one per line, up to 255 characters each, all different.
- Once a question has answers, its type cannot change and its options cannot be removed or renamed. You can add and reorder options.
- Reorder and delete use POST. Deleting asks for confirmation and removes the answers.

## Notifications and placeholders

The confirmation message uses the Email subject and Email body of the instance. Allowed placeholders:

`{firstname}`, `{eventname}`, `{eventdate}`, `{location}`, `{meetingurl}`, `{cancelurl}`

The form rejects unknown placeholders and unbalanced braces. The other four messages use fixed texts (language strings) and also have `{landingurl}`.

- `{meetingurl}` is empty unless the recipient holds a place. A line made only of a label and an empty placeholder is removed.
- `{eventdate}` is in the event timezone, with its name.
- Confirmation and promotion messages attach an `.ics` file that includes the meeting URL.

## .ics and calendar

- `/enrol/event/ics.php?id=<instanceid>` (or `?e=<slug>`) downloads the file. It has the same visibility rules as the landing page and never contains the meeting URL.
- The landing page also has Google Calendar and Outlook on the web links.
- Course event: each enabled instance has one course calendar event, shown to enrolled users. The name is the course full name. The description has the summary and the link to the course page, where the contents are.
- Site event: with "Show in the site calendar" on and the course visible, a site event is created too. Everyone sees it in the site calendar and in the upcoming events block on the front page.
- The site event description has the summary and the landing URL, because visitors who see it are not enrolled and cannot open the course page.
- Events follow the instance: they are updated on save, removed when the instance is disabled or deleted, and updated when the course name or visibility changes.

## Registrations report and manual actions

`/enrol/event/registrations.php?enrolid=<instanceid>`, or "View registrations" in the instance form. Needs `enrol/event:viewregistrations`.

Columns: name, email, status, source, registered on, consent given on, attended, cancelled on, and one column per question. Filters: status, source, attended, registered on, name, email. Use the report download for CSV, Excel and the other formats.

Actions (need `enrol/event:manage`). Each opens a confirmation page.

- Mark as attended, remove the mark.
- Move from the waiting list.
- Send the message again.
- Cancel registration.

"Attended" is a manual flag. It is not connected to attendance or completion. To use it for completion, mark attendance here and set completion manually or by your own process.

## Privacy

Privacy API provider with metadata, export, and deletion for a user, for a context and for a user list. It covers registrations (status, source, consent time, attended, timestamps) and answers. The plugin stores no IP address. The rate limit cache keeps a hash of it for 10 minutes.

## Backup and restore

- Always: instance settings, questions, banner, description and notice files.
- With user data: registrations and answers.
- On restore the slug is cleared if it is already used. Calendar events are rebuilt. Registrations of users not in the target site are dropped.
- If the target course already has an Event registration instance, it keeps its own data and the backup data is ignored.

## Theme integration

The plugin renders `enrol_event/landing` on the `base` layout and ships a small `styles.css`. It works on Boost without theme changes.

Preferred way to style it: CSS in the theme. In `theme_manaselab`, add a file such as `scss/manaselab/_enrol_event.scss`. These classes are stable:

- Root: `.enrol-event-landing`, with `.enrol-event-landing--<status>` (`open`, `full`, `closed`, `past`, `notyet`, `registered`, `waiting`)
- Layout: `__banner`, `__bannerimage`, `__layout`, `__main`, `__side`, `__card`
- Content: `__header`, `__title`, `__summary`, `__description`, `__heading`, `__body`
- Facts: `__statusline`, `__status`, `__places`, `__facts`, `__label`, `__value`, `__when`, `__time`, `__timezone`, `__modality`, `__location`, `__meeting`, `__meetinghint`
- Actions: `__actions`, `__register`, `__cancel`, `__course`, `__access`, `__waiting`
- Calendar and privacy: `__calendar`, `__calendarlinks`, `__ics`, `__google`, `__outlook`, `__privacy`, `__privacytext`
- Registration form wrapper: `#enrol-event-registration` (class `enrol-event-registration`)

Every class above is prefixed with `enrol-event-landing`, for example `.enrol-event-landing__status`. The status badge has the modifier `.enrol-event-landing__status--<tone>` and a `data-tone` attribute.

| Tone | Statuses |
|---|---|
| `success` | Open, Registered |
| `progress` | On the waiting list |
| `info` | Not yet open |
| `danger` | Full |
| `neutral` | Closed, Past |

These match the tone names of the theme status pill (neutral, info, progress, review, success, danger). `review` is not used.

To override the template, copy it to `theme/manaselab/templates/enrol_event/landing.mustache`. Keep the class names. Purge caches after adding it.

## Known limitations and deviations from the original brief

- **No registration without an account.** The brief asked for anonymous registration with account creation. The plugin requires login. Visitors use the site login and signup. Without self-registration on the site, only existing users can register.
- **No one-time tokens.** No email confirmation links, no account creation, no password flows, no `tool_policy` code. Core handles policies at login.
- **Cancel needs login and a confirmation.** The brief asked for a cancel token link.
- **No honeypot and no reCAPTCHA.** Only the rate limit. Bots are stopped at account creation.
- **No profile field mapping.** A question cannot fill a profile field such as `university`. The plugin does not ask for `university` or `communityrole`.
- **Attendance is a manual flag.** No link to attendance or completion.
- **One instance per course.** Enforced by check then insert, with no database unique key, so two simultaneous adds could race.
- **Friendly URL is a redirect.** `/enrol_event/<slug>` redirects to `view.php?e=<slug>`. The site calendar event, `.ics` files and messages still carry the `view.php` URL.
- **Managers cannot register other people.** The registrations report has no "add registration" action. Managers can promote, cancel, resend and mark attended.
- **Translations are machine-made.** The plugin ships Catalan (`ca`), Spanish (`es`), Russian (`ru`), Turkish (`tr`) and Kyrgyz (`ky`) next to English. They were produced with AI and checked only for keys and placeholders, so a native speaker should review them, Kyrgyz above all. English is the source: a new string goes to `lang/en` first and then to the other five files.
- **No AMD module.** The copy button reuses core `core/copy_to_clipboard`.
- **No theme SCSS.** Styling belongs to `theme_manaselab`, as a separate change.
- **Course event visibility.** The course calendar event is seen only by enrolled users. Use "Show in the site calendar" so visitors see it on the front page.
- **Calendar entries link to the course page.** The course event leads to the course, where the contents are. Only the site event links to the landing page.
- **Rate limit cache** is per node on a file-based cache store.
- **Deleting a user** marks their registration cancelled through the unenrolment event. The rows stay until a privacy deletion request runs.
- **`moodle-plugin-ci phpmd` is not clean.** `lib.php` (`enrol_plugin` size, complexity and signatures fixed by the base class) and the test classes (public method count, coupling) are accepted warnings.
- **Maturity is alpha** (`0.1.0`).

## Testing

From the Moodle project root (the folder with `admin/` and `public/`). Initialise the PHPUnit environment once:

```
php public/admin/tool/phpunit/cli/init.php
vendor/bin/phpunit --testsuite enrol_event_testsuite
```

`phpunit.xml` and `tests/phpunit.xml` are generated by the init step and ignored by git. Add the plugin to the generated config with `php public/admin/tool/phpunit/cli/util.php --buildcomponentconfigs` if the suite is missing.

Behat:

```
php public/admin/tool/behat/cli/init.php
php public/admin/tool/behat/cli/run.php --tags=@enrol_event
```

`@enrol_event` selects all the scenarios. The accessibility ones are also tagged `@accessibility` and `@javascript`, so they need a browser driver.

Requires dev dependencies (`composer install` without `--no-dev`).

## Troubleshooting

- **The method is not in "Add method".** Enable the plugin in Manage enrol plugins.
- **New pages or settings do not show after install or upgrade.** Purge all caches.
- **Visitors are sent to login on a public event.** The site has `forcelogin` on, or the instance visibility is "Logged-in users only".
- **`/r.php/enrol_event/<slug>` gives a router 404.** Purge all caches once after installing or upgrading: the router keeps its route list in the `routes` cache.
- **Landing page says not found.** The instance is disabled, the course is hidden, or the URL has the wrong id or slug.
- **No reminders.** Check cron and the scheduled task "Send event reminders". Reminder hours must be above 0 and the event must start within that many hours. Each user gets one.
- **"Registration is busy right now".** Another registration holds the lock for that instance. Retry.
- **"Too many registration attempts".** The rate limit was reached. Wait 10 minutes or raise the limits in the site settings.
- **A visitor cannot create an account.** Enable self-registration in Site administration > Plugins > Authentication.
- **Wrong event time.** Check "Event timezone" first, then retype the times. Changing the timezone does not move times already typed in the form.
