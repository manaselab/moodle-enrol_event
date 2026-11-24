# enrol_event design

Status: approved and implemented. Phases 1 to 15 are done (phase 14 is the README, CHANGES and demo guide, phase 15 is the friendly slug route `/enrol_event/<slug>`, a redirect to `view.php?e=<slug>`; calendar, `.ics` and messages keep the `view.php` URL). Where the code differs from this text, the code and the README win. Known differences: events and observers are used instead of the hooks in `db/hooks.php` (none exists), the cancel link is `cancel.php?enrolid=<instanceid>` (not a registration id), `ics.php` does not use `NO_MOODLE_COOKIES`, the landing page shows the event timezone (decision 9, not the browser timezone), the course calendar event links to the course page (only the site event links to the landing page), and after registering the user returns to the landing page, not to the course.

Keywords MUST, MUST NOT, SHOULD, MAY follow RFC 2119.

## 1. Environment findings

### Moodle and PHP

- Moodle 5.2+ (Build 20260525), `$version = 2026042000.05`, `$branch = '502'` (`public/version.php:32-36`).
- Web root is `public/`. The plugin lives in `public/enrol/event`.
- PHP 8.3.0 minimum (`public/admin/environment.xml:5124`, `public/lib/phpminimumversionlib.php:51`).
- Bootstrap 5 in Boost (`theme/boost/scss/bootstrap/_maps.scss`, `_accordion.scss`).
- The plugin will declare `$plugin->requires = 2026042000` and `$plugin->supported = [502, 502]`, like the theme.

### Core APIs checked

| Need | API in 5.2 | Reference |
|---|---|---|
| Enrol plugin base | `enrol_plugin`: `use_standard_editing_ui()`, `edit_instance_form()`, `edit_instance_validation()`, `add_instance()`, `update_instance()`, `delete_instance()`, `enrol_page_hook()`, `get_enrol_info()` | `lib/enrollib.php:2407-2830` |
| Enrol page widget | `\core_enrol\output\enrol_page` | `enrol/classes/output/enrol_page.php:32` |
| Standard instance form | `enrol/editinstance.php` calls `edit_instance_form()` then `set_data($instance)`, then `add_instance()` / `update_instance()`. No file handling. | `enrol/editinstance_form.php:50-67`, `enrol/editinstance.php:92-100` |
| `enrol` table slots | `name`, `status`, `roleid`, `enrolstartdate`, `enrolenddate`, `customint1-8`, `customchar1-2` (255), `customchar3` (1333), `customdec1-2`, `customtext1-4` | `lib/db/install.xml` |
| Enrol hooks | `after_user_enrolled`, `before_user_enrolment_removed`, `before_user_enrolment_updated`, `before_enrol_instance_deleted`, `after_enrol_instance_status_updated` | `enrol/classes/hook/` |
| Other hooks | `core_course\hook\before_course_deleted`, `core_user\hook\before_user_deleted`, `core\hook\output\before_http_headers` | `course/classes/hook/`, `user/classes/hook/`, `lib/classes/hook/output/` |
| Router | `#[route]` attribute controllers, URLs built by `\core\url::routed_path()`; falls back to `/r.php/...` when `$CFG->routerconfigured` is off. Plugin paths are prefixed with the frankenstyle name. | `lib/classes/url.php:680-692`, `lib/classes/router/abstract_route_loader.php:113,171` |
| Export | `\core\dataformat::download_data()`, `write_data()` | `lib/classes/dataformat.php:68,117` |
| Report UI | `core_reportbuilder` system reports (filters, search, download through dataformat) | `reportbuilder/` |
| Calendar | `calendar_event::create()`, `component` supported; component events cannot be edited by hand. Non-module events always link to the course URL. | `calendar/lib.php:260,1834,1917`, `calendar/classes/external/event_exporter.php:82-87` |
| Messages | `\core\message\message` supports `attachment` (stored_file) and `attachname` | `lib/classes/message/message.php:44-118` |
| Rate limiting | No generic core rate limiter. Only login lockout (`login_attempt_failed()`). | `lib/authlib.php:903-1086` |
| Public page pattern | `course/info.php`: no `require_login()` unless `$CFG->forcelogin`, `$PAGE->set_course()`, visibility check | `course/info.php:46-62` |
| Cookie-less output | `define('NO_MOODLE_COOKIES', true)` in `calendar/export_execute.php` | `calendar/export_execute.php:25` |
| Course index | `$PAGE->set_show_course_index(false)` hides it; it is also hidden when the user cannot access the course | `course/lib.php:2840-2856` |

### Login, signup and return URL

- `require_login()` stores the current URL in `$SESSION->wantsurl` and redirects visitors and, when `$autologinguest` is false, guests to the login page (`lib/moodlelib.php:2258`).
- `login/index.php` also accepts a `wantsurl` parameter (`login/index.php:43-45`) and redirects there after a successful login (`:63-68`).
- The login page shows the "Create new account" link when self-registration is enabled (`$CFG->registerauth`). The plugin does not change it.
- Self-signup through `auth_email` saves `wantsurl` as the user preference `auth_email_wantsurl` (`auth/email/auth.php:122-124`). `login/confirm.php` restores it after the email is confirmed (`login/confirm.php:55-118`). A new user therefore lands back on the landing page.
- Site policies: `require_login()` sends a logged-in user with `policyagreed = 0` to the policy page before any other page (`lib/moodlelib.php:2452-2465`). With `tool_policy`, acceptance happens in core. The plugin does nothing for policies.

Not applicable any more: account creation, password set by token, `tool_policy` acceptance at account creation, reCAPTCHA and email allow/deny checks. The plugin never handles an address without an account.

### theme_manaselab

Facts (paths relative to the theme clone):

- Child of Boost (`config.php:31`). Declares only `login` and `frontpage` layouts (`config.php:43-56`); every other layout, `base` and `standard` included, comes from Boost `drawers.php` (`theme/boost/config.php:40-49`).
- `core_renderer` extends the Boost renderer (`classes/output/core_renderer.php:35`):
  - `navbar_plugin_output()` adds the language menu for everyone and a "Create account" button for visitors when signup is enabled (`:56-73`).
  - `standard_after_main_region_html()` appends the institutional footer (compact variant) on every drawers page (`:87-106`). The landing page gets it for free.
- `hook_callbacks::before_http_headers()` moves `login-signup` and `login-confirm` onto the login layout (`classes/hook_callbacks.php:36-59`). It does not touch other pages.
- Visitors see no primary menu: `.notloggedin .primary-navigation` is hidden by CSS (`scss/manaselab/_navbar.scss:12-16`).
- Design tokens are CSS custom properties `--manaselab-*` (`scss/pre.scss:252-301`).
- Styled globally: buttons (`components/_button.scss`), form fields and validation (`components/_forms.scss`), cards (`components/_card.scss`), status pill (`components/_pill.scss`, template `templates/components/status_pill.mustache` with tones neutral, info, progress, review, success, danger), alerts, empty state, bands, accessibility rules (3 px focus ring, 44 px targets, `_a11y.scss`).
- Not styled: anything of `enrol_*`, report builder tables beyond Boost defaults, any event or registration layout. There is no date/time component except `manaselab-datebox`, which only exists inside its `core_calendar/upcoming_mini` override (`templates/core_calendar/upcoming_mini.mustache`).
- Template overrides it already ships: `core_calendar/upcoming_mini`, `theme_boost/language_menu`.
- The README states the theme "does not modify the code or the templates of any other plugin" and restyles `mod_booking` with CSS only (`README.md:33-37, 384-404`).
- The multilang filter is a prerequisite for admin-entered content (`README.md:299-309`).
- Theme language packs: ca, en, es, ky, ru, tr.

How the landing page plugs into the theme:

1. The landing page MUST use the `base` layout (Boost `drawers.php`, no block regions). It gets the theme navbar (language menu, Log in, Create account) and the institutional footer without theme changes. The `login` layout MUST NOT be used: it is a single sign-in column. `frontpage` MUST NOT be used: its layout file builds the site home bands.
2. The page MUST call `$PAGE->set_show_course_index(false)` and `$PAGE->set_secondary_navigation(false)`. Body id is `page-enrol-event-view`.
3. Templates ship as `enrol_event/<name>.mustache`. A theme overrides one by copying it to `theme/manaselab/templates/enrol_event/<name>.mustache` (`lib/classes/output/mustache_template_finder.php:70-84`). `templates/local/` is not a Moodle lookup path and MUST NOT be documented as one.
4. Given the theme's own rule (CSS only for other plugins), the plugin MUST expose stable BEM classes (`enrol-event-landing__*`) and a `tone` value per status using the theme's vocabulary (info, progress, neutral, danger, success). The theme can then style it from a new `scss/manaselab/_enrol_event.scss` without overriding templates. Template overrides stay possible but SHOULD NOT be needed.
5. The plugin MUST NOT depend on theme classes or tokens. It ships a small `styles.css` (two-column grid from 992 px, sticky side card) and renders correctly on Boost.

## 2. Scope and non-goals for v1

In scope:

- One `enrol_event` instance per course (decision 4).
- Instance settings listed in the requirements, except profile field mapping.
- Question management page (6 types: short text, long text, radio, dropdown, checkboxes, country).
- Public or logged-in-only landing page, `.ics` download, Google and Outlook web links.
- Registration by authenticated users only. Visitors who click Register go through the core login (and core signup, when the site allows it) and come back to the page.
- Capacity, waiting list, automatic promotion, cancellation (always after login and an explicit confirmation), from the landing page, from the emailed link and by a manager.
- Registrations report with filters, search, CSV/Excel export, manual actions (promote, cancel, resend confirmation, mark attended).
- Course calendar event sync, Message API notifications, reminder task.
- Privacy API, backup/restore, events, PHPUnit, Behat.

Out of scope for v1:

- Registration without an account (decision 7).
- Account creation, email verification or password handling by the plugin. Core login and signup own them.
- Profile fields `university` and `communityrole`: not asked, not mapped (user decision).
- Mapping a question to a profile field. It needs per-type validation against `user_info_field` menus and locking rules. It is not trivial, so it moves to v2. The question table leaves room for a `profilefield` column added by `upgrade.php`.
- Payments, multiple sessions per event, recurring events, group assignment, external webinar APIs (Teams, Zoom).
- Integration with `mod_attendance`. v1 has a simple "attended" flag (decision 5).
- A friendly route through the core router. v1 supports `view.php?e=<slug>`; the router route is phase 15, optional.
- Theme SCSS for the landing page. It belongs in `theme_manaselab`, as a separate change.

## 3. Data model

### What goes in `enrol` and what goes in plugin tables

Core `enrol` columns are used only where core already gives them meaning:

| `enrol` column | Use |
|---|---|
| `name` | Instance name (optional, defaults to "Event registration") |
| `status` | Enabled/disabled, as every enrol plugin |
| `roleid` | Role assigned on enrolment, default student |
| `enrolstartdate` | Registration opens |
| `enrolenddate` | Registration closes |
| `customint1` | Not used. All other custom slots stay empty. |

Everything else goes in a 1:1 plugin table. Reasons: the slug needs a unique index, the event times need indexes for the reminder task, 13+ typed settings do not fit the 8+3+4 untyped slots without a decoding layer, and the requirements forbid serialized config for questions.

### `enrol_event` (one row per instance)

| Column | Type | Notes |
|---|---|---|
| id | int 10 | PK |
| enrolid | int 10 | FK `enrol.id`, unique |
| courseid | int 10 | FK `course.id`, denormalised for queries |
| slug | char 100 | nullable, unique. `[a-z0-9-]{3,100}` |
| timestart | int 10 | event start, UTC |
| timeend | int 10 | event end, UTC |
| timezone | char 100 | IANA name. `timestart` and `timeend` are typed in this timezone (decision 9) and it is used for display and `.ics`. The form offers `99` (editor's timezone) as the default option, but the stored value is always a real identifier (10.11) |
| modality | int 2 | 0 online, 1 on site, 2 hybrid |
| location | char 255 | on-site location, multilang allowed |
| meetingurl | char 1333 | registered users only |
| summary | char 1333 | short summary, multilang |
| description | text | own editor, nullable; empty means "use course summary" |
| descriptionformat | int 2 | |
| visibility | int 2 | 0 public, 1 logged-in users only |
| maxplaces | int 10 | 0 unlimited |
| waitlist | int 1 | 0/1 |
| privacynotice | text | editor, multilang |
| privacynoticeformat | int 2 | |
| emailsubject | char 255 | placeholders allowed |
| emailbody | text | placeholders allowed |
| emailbodyformat | int 2 | |
| reminderhours | int 4 | 0 disables the reminder |
| sitecalendar | int 1 | also publish a site event (decision 3) |
| calendareventid | int 10 | course event id, nullable |
| sitecalendareventid | int 10 | nullable |
| timecreated, timemodified, usermodified | int 10 | |

Indexes: unique `enrolid`, unique `slug`, `courseid`, `timestart`.

Files, context course, itemid = `enrolid`: `banner` (filemanager, 1 image, falls back to the course overview image), `description`, `privacynotice`.

### `enrol_event_question`

| Column | Type | Notes |
|---|---|---|
| id | int 10 | PK |
| enrolid | int 10 | FK `enrol.id` |
| qtype | char 20 | `text`, `textarea`, `radio`, `select`, `checkbox`, `country` |
| label | text | multilang, `format_string()` on output |
| options | text | one option per line, for radio/select/checkbox |
| required | int 1 | |
| sortorder | int 10 | |
| timecreated, timemodified | int 10 | |

Index: `enrolid, sortorder`.

### `enrol_event_reg` (one row per user per instance)

| Column | Type | Notes |
|---|---|---|
| id | int 10 | PK |
| enrolid | int 10 | FK `enrol.id` |
| userid | int 10 | FK `user.id`, not null |
| status | int 2 | 0 registered, 1 waiting, 2 cancelled |
| source | int 2 | 0 self, 1 manager |
| timeconsented | int 10 | consent checkbox time |
| attended | int 1 | |
| timeregistered | int 10 | set at each submit; orders the waiting list |
| timecancelled | int 10 | |
| timereminded | int 10 | 0 until the reminder is sent |
| timecreated, timemodified | int 10 | |

Indexes: unique `enrolid, userid`; `enrolid, status, timeregistered` (counting and promotion); `userid`.

Names, email and language come from the `user` record. The row stores no copy. A user who cancels and registers again reuses the row. No IP address is stored.

### `enrol_event_answer`

| Column | Type | Notes |
|---|---|---|
| id | int 10 | PK |
| regid | int 10 | FK `enrol_event_reg.id` |
| questionid | int 10 | FK `enrol_event_question.id` |
| value | text | plain text; checkbox answers as a JSON array of option strings; country as ISO code |

Unique: `regid, questionid`. Deleting a question deletes its answers after a confirmation dialog.

### Caches (`db/caches.php`)

- `ratelimit`: application cache, simple keys, TTL = window. Keys are `u<userid>` and `sha256(ip)`.

## 4. Flows

Shared rules for every submit:

- The registration form is a `moodleform` posted to `view.php`. The page calls `require_login()` before it builds or processes the form, so every submit has a real, non-guest user. `sesskey` is checked.
- Checks in order: instance enabled, course visible, registration window open, rate limits, user not already enrolled by another method, field validation, consent ticked.
- The seat is taken at submit, under a lock `\core\lock\lock_config::get_lock_factory('enrol_event')` keyed by `enrolid`.
- All notifications use the Message API. There is no `email_to_user()` call and no ad hoc email task.

### 4.1 Visitor, not logged in

1. Visitor opens `view.php?id=<enrolid>` (or `?e=<slug>`). The instance is public, so the page renders without login.
2. The side card shows the Register button. For a visitor (or the guest user) it is a link to `view.php?id=<enrolid>&register=1`.
3. That request calls `require_login(null, false)`. Core stores the URL in `$SESSION->wantsurl` and redirects to the site login.
4. The login page offers the "Create new account" link when self-registration is enabled. With `auth_email`, core keeps `wantsurl` through email confirmation.
5. After login (and after accepting site policies, enforced by `require_login()`), core returns the user to `view.php?...&register=1`.
6. Flow 4.2 continues from step 2. With `register=1`, the page scrolls to and focuses the form.

### 4.2 Logged-in user

1. User opens the landing page.
2. Name and email are shown read-only from the profile. The form asks only the questions and the consent checkbox.
3. Submit: under the lock, create or reuse the row with source 0 and `timeregistered = now`, store answers, then take the seat (status registered, course enrolment with the instance role) or queue (4.3).
4. Send the confirmation (or waiting list) message with the `.ics` attached and the cancel link (5.5). Fire `registration_created`.
5. Redirect: registered goes to the course, waiting stays on the landing page with a notice.
6. A user already enrolled in the course by another method sees "You already have access to this space" and no form.
7. A registered or waiting user sees their status and a "Cancel my registration" button instead of the form.

### 4.3 Full event, waiting list and promotion

1. At submit, `registered count >= maxplaces` and `maxplaces > 0`.
2. Waiting list on: status waiting, no course enrolment, "waiting list" message with the cancel link.
3. Waiting list off: no row is stored, the page shows "This event is full". While full, the landing page shows the "Full" badge and disables the Register button.
4. A seat frees up when a registration is cancelled (4.4), the user is unenrolled by any path (observer of `\core\event\user_enrolment_deleted`), or a manager raises `maxplaces`.
5. Under the lock, promote the oldest waiting row by `timeregistered`: enrol, status registered, event `registration_promoted`, "promoted" message with `.ics` and the cancel link. Repeat while seats remain.
6. A manager MAY promote by hand from the report, even above capacity, with a confirmation dialog.

### 4.4 Cancel

Cancelling always requires login and an explicit confirmation. Three paths, one service method:

1. Landing page, logged in: "Cancel my registration" links to `cancel.php?enrolid=<instanceid>`. Capability `enrol/event:unenrolself`.
2. Emailed `{cancelurl}`: the same `cancel.php?enrolid=<instanceid>` page. `cancel.php` calls `require_login()`. An anonymous user is sent to the login page and returned to the cancel page (`$SESSION->wantsurl`). The page always acts on the registration of the current user; there is no registration id in the URL.
3. Manager from the report (`enrol/event:manage`).

`cancel.php` shows the event and the question "Do you want to cancel your registration?" with Confirm and Keep buttons. GET never changes state, so mail gateway link scanners cannot cancel. Only a POST with `require_sesskey()` cancels.

Then, under the lock: unenrol (registered) or drop from the list (waiting), status cancelled, `timecancelled`. Event `registration_cancelled`, cancellation message, promotion (4.3 step 5).

### 4.5 Reminder task

1. Scheduled task `send_reminders`, every 15 minutes.
2. Select instances with `reminderhours > 0` and `timestart - reminderhours * 3600 <= now < timestart`.
3. For each registered row with `timereminded = 0`: send the reminder message (meeting URL for online and hybrid), set `timereminded`.
4. Waiting rows get no reminder.
5. Idempotent: a second run sends nothing.

## 5. Decisions

### 5.1 Description source

Decision: own editor in the instance form. When empty, the landing page shows the course summary.

Why: the theme cards read the course summary and cut it at two lines (`README.md:193-200`). A full agenda with links would land there. The own editor also allows files scoped to the instance and different text per event if a space ever has more than one.

Alternative: course summary only. Less configuration, but couples the catalogue card to the landing page.

### 5.2 Login required to register

Decision: the landing page is public; the register action calls `require_login(null, false)`. Account creation, email verification, passwords and site policies stay in core.

Why:
- No unverified addresses, no accounts created by a plugin, no password flows to secure.
- Core already returns the user to `wantsurl` after login and after `auth_email` confirmation (section 1).
- `require_login()` enforces site policy acceptance, so the plugin has no policy code.

Cost: a visitor without an account needs self-registration enabled on the site. If the site keeps signup off, only existing users can register (risk 9).

### 5.3 Site policies

Decision: no plugin code. Both policies are compulsory and accepted through the core login flow (decision 6). The form only shows the event's own privacy notice and the consent checkbox.

### 5.4 Abuse protection

- Rate limit in the `ratelimit` cache: per user id 5 registration changes (submit or cancel) per 10 minutes, per IP hash 20 per 10 minutes. Both are admin settings. Over the limit, the form shows "Try again later". Why: a register/cancel loop sends a message every time and churns the waiting list.
- No reCAPTCHA. Dropped: bots are stopped where accounts are made, and core signup has its own reCAPTCHA. A logged-in bot is an account problem, not an event form problem.
- No honeypot. Dropped for the same reason: it only made sense on an anonymous form.

Alternative: rate limits in a DB table. More reliable across a cluster with a file cache store. Switch if the site runs several web nodes without a shared cache.

### 5.5 Cancel link

Decision: cancelling always requires login and an explicit confirmation. `{cancelurl}` in the messages points to `cancel.php?enrolid=<instanceid>`. The page calls `require_login()`, acts only on the registration of the current user, shows "Do you want to cancel your registration?" and cancels only on POST with `require_sesskey()`.

Why:
- No secret in the email: a forwarded or leaked message gives nobody the power to cancel.
- Nothing to store, rotate or expire. No extra column or table.
- Login and the site policies stay in core, as for registering.
- GET never changes state, so link prefetchers are harmless.

Cost: a user reading the email on a phone without a session logs in first. Accepted.

### 5.6 Slug

Decision: optional per-instance slug, unique site-wide, validated `[a-z0-9-]{3,100}`, suggested from the course short name. URL `view.php?e=<slug>`, which needs no web server change. `view.php?id=<enrolid>` always works.

Implemented in phase 15 (`classes/route/controller/landing.php`): a router route `/enrol_event/{slug}` (served as `/r.php/enrol_event/{slug}` until `routerconfigured` is on) that redirects to `view.php`. It does not rely on the rewrite: the `/r.php` form always works.

### 5.7 Calendar sync

- One course event per instance: `eventtype = course`, `component = enrol_event`, `courseid`, `timestart`, `timeduration = timeend - timestart`, name from the course name, description with the course page link (the site event, when enabled, links to the landing page instead). Id kept in `calendareventid`.
- Created or updated in `add_instance()` / `update_instance()`, deleted in `delete_instance()`, hidden when the instance is disabled.
- Core links non-module events to the course page (`event_exporter.php:82-87`). The course event description repeats that link. The site event description holds the landing link, because its viewers are not enrolled.
- Course events are only shown to people enrolled in the course. Visitors on the Home page will not see it. Optional site event: see decision 3.

### 5.8 Public page and its security model

- `view.php` does not call `require_login()` to render a public instance when `$CFG->forcelogin` is off. With `forcelogin` on, or with visibility "logged-in users", it calls `require_login()` (no course) and refuses guests. Registering always calls `require_login(null, false)`.
- The page returns "not found" when the instance is disabled, the course is hidden, or the course does not exist, unless the user has `enrol/event:config`.
- Visitors see: banner, course name, summary, description, dates in their browser timezone with the event timezone named, modality, on-site location, remaining places, status badge, Register button, `.ics` without meeting URL.
- Only users with a registered row see the meeting URL: on the page, in the messages and in the `.ics` attachment.
- Nobody but `enrol/event:viewregistrations` sees the list of registrants.
- `ics.php` is a normal Moodle page (no `NO_MOODLE_COOKIES`) and public instances are served to guests. The landing `.ics` never includes the meeting URL.
- `enrol_event_pluginfile()` serves `banner` and `description` files without login only for public, enabled instances in visible courses.
- All admin text goes through `format_string()` / `format_text()` in the course context. Messages are rendered with `force_current_language()` set to the recipient language, so the multilang filter picks the right language.
- The `.ics` text is escaped per RFC 5545.

### 5.9 Registrations report

Decision: a `core_reportbuilder` system report. It gives filters, search, paging and download in every dataformat, and one column per question can be added at runtime. Name and email columns join the `user` table.

Alternative: `table_sql` with `\core\dataformat::download_data()`. Fewer dependencies, more code for filters.

## 6. Plugin surface

### Capabilities (`db/access.php`)

| Capability | Context | Archetypes | Risk |
|---|---|---|---|
| `enrol/event:config` | course | manager, editingteacher | RISK_CONFIG |
| `enrol/event:manage` | course | manager, editingteacher | RISK_PERSONAL |
| `enrol/event:viewregistrations` | course | manager, editingteacher, teacher | RISK_PERSONAL |
| `enrol/event:unenrol` | course | manager, editingteacher | |
| `enrol/event:unenrolself` | course | student | |

`manage` covers promote, cancel, resend, mark attended. Export requires `viewregistrations`. Cancelling needs login: own registration through `enrol/event:unenrolself`, any registration through `enrol/event:manage`.

### Events (`classes/event/`)

`registration_created`, `registration_waitlisted`, `registration_promoted`, `registration_cancelled`. Context course, `objecttable = enrol_event_reg`, `relateduserid`, `other.enrolid`.

### Message providers (`db/messages.php`)

`registration_confirmed`, `registration_waitlisted`, `registration_promoted`, `registration_cancelled`, `event_reminder`. Defaults: email and popup permitted and enabled.

The confirmation message uses the instance subject and body. Placeholders: `{firstname}`, `{eventname}`, `{eventdate}`, `{location}`, `{meetingurl}`, `{cancelurl}`. The other messages use language strings.

### Observers (`db/events.php`)

The plugin has no `db/hooks.php`. It uses event observers and the `enrol_plugin` methods.

- `\core\event\user_enrolment_deleted`: mark the row cancelled and promote the next person on the waiting list.
- `\core\event\course_deleted`: removes the rows and files of the course when the plugin was disabled and core skipped `delete_instance()`. Idempotent with `delete_instance()`.
- `\core\event\course_updated`: keeps the calendar events in step with the course.
- The plugin's own `registration_created`, `registration_waitlisted`, `registration_promoted` and `registration_cancelled` events: send the messages.
- `delete_instance()` cleans tables, files and calendar events, and `update_status()` shows or hides the calendar events.
- User deletion is handled by the privacy provider (export and delete on request), not by an observer.

The core course welcome message is off for this plugin (`send_course_welcome_message_to_user` not used); the confirmation message replaces it.

### Scheduled tasks (`db/tasks.php`)

- `\enrol_event\task\send_reminders`: every 15 minutes.

### Privacy API

- Metadata: `enrol_event_reg` (status, source, consent time, attended, times), `enrol_event_answer` (value). Link `core_message` and `core_enrol`.
- Contexts for user: course contexts with rows where `userid = :userid`.
- Export per course context: registration, answers with question labels.
- Delete for user and for context: rows and answers. `core_userlist_provider` implemented.

### Backup and restore

- `backup/moodle2/backup_enrol_event_plugin.class.php` and `restore_enrol_event_plugin.class.php`, like `enrol/lti/backup/moodle2/`.
- Always: `enrol_event` row, questions, files (`banner`, `description`, `privacynotice`).
- With user data: registrations and answers. - Restore: slug cleared if it collides, calendar events recreated, user ids mapped, rows of unmapped users dropped.

### Admin settings (`settings.php`)

Default role, rate limits (per user, per IP), default reminder hours.

## 7. Testing plan

PHPUnit (`tests/`), with a data generator (`tests/generator/lib.php`: `create_instance`, `create_question`, `create_registration`):

- `registration_manager_test`: logged-in submit enrols with the instance role and stores answers; re-registering after cancel reuses the row; already-enrolled user is refused; guest user is refused; disabled instance, closed window, missing consent rejected.
- `waitlist_test`: capacity reached goes to waiting; promotion order by `timeregistered`; raising `maxplaces` promotes several; core unenrol through the participants page promotes; waiting list off stores nothing and reports full.
- `cancel_test`: cancel from the page, from the emailed link and by manager each unenrol, set status, fire the event, send the message, promote; cancel requires login; confirmation required (GET never cancels, only POST with sesskey); other users cannot cancel; manager with `enrol/event:manage` can; cancelling twice is refused.
- `ratelimit_test`: per user and per IP limits.
- `calendar_test`: create, update, disable, delete.
- `task/send_reminders_test`.
- `privacy/provider_test`: metadata, contexts, export, delete for user, delete for context, userlist.
- `backup_restore_test`: with and without user data, slug collision.
- `ics_test`: RFC 5545 escaping, no meeting URL in the public file.
- `message_test`: placeholders, language switching, attachment present.

Behat (`tests/behat/`):

- Visitor opens a public landing page without login and sees the event details.
- Visitor clicks Register, is sent to the login page, logs in and returns to the landing page with the form, then registers in one step.
- Logged-in user sees read-only name and email and registers in one step.
- Full event with waiting list: second user waits, first cancels through the emailed link (login, then confirmation), second is enrolled.
- Cancel link opened while logged out redirects to login, returns to the confirmation page and cancels only after Confirm.
- Another user opening a cancel link cannot cancel.
- Logged-in-only instance redirects visitors to the login page.
- Manager filters the report, exports CSV, promotes and marks attended.
- Landing page and form pass `the page should meet accessibility standards` (`@accessibility`).

## 8. Phased delivery (small commits)

Each commit carries its tests and keeps phpcs clean.

1. `feat: add enrol_event skeleton` (version.php, lang/en, lib.php with `use_standard_editing_ui`, access.php, install.xml with all tables, settings.php).
2. `feat: add instance form and settings storage` (edit_instance_form, files, enrol_event row, validation).
3. `feat: add registration questions management`.
4. `feat: add public landing page and ics export` (renderables, templates, styles.css, pluginfile, slug lookup).
5. `feat: register logged-in users` (form, login redirect with return URL, registration manager, seat lock, events).
6. `feat: add registration rate limit`.
7. `feat: add waiting list, promotion and cancellation` (cancel.php with login and confirmation, page cancel, observers).
8. `feat: add notifications and reminder task` (messages.php, placeholders, `.ics` attachment).
9. `feat: sync calendar events`.
10. `feat: add registrations report and manual actions`.
11. `feat: implement privacy provider`.
12. `feat: support backup and restore`.
13. `test: add behat registration scenarios`.
14. `docs: add README, CHANGES and demo guide`.
15. Optional: `feat: add friendly route for slugs`.

## 9. Risks

- Self-registration off on the site: visitors without an account cannot register. Check `registerauth` on the live site before phase 5.
- Return after signup depends on core keeping `auth_email_wantsurl`; other signup plugins (OAuth2, custom auth) MAY drop it. Covered by Behat for login; signup is checked by hand.
- Mail gateways that prefetch links. Harmless: GET never cancels (5.5).
- Seat races between two submits. Mitigated by the per-instance lock.
- File-based MUC on several web nodes weakens rate limits (5.4).
- `forcelogin` on makes every landing page require login (5.8).
- Course events are invisible to non-enrolled visitors on the Home page (5.7).
- Restore MUST call `parent::add_instance()` (as `enrol_lti` does), not the guarded `add_instance()`, which enforces one instance per course and validates the data.
- The one-instance-per-course rule is check-then-insert. There is no unique key on `enrol.courseid`, so two concurrent adds can race.
- The theme's "CSS only for other plugins" rule means landing page polish depends on a separate theme change.

## 10. Decisions (resolved with the user)

1. Existing account: nothing ever logs a user in except core login. (Originally about the confirmation link, now moot with decision 7.)
2. Seat timing: the seat is taken at form submit. All registrants are logged in.
3. Site calendar: per-instance option `sitecalendar`, default on for public instances. Events the user is enrolled in already show as course events.
4. One `enrol_event` instance per space in v1.
5. Attendance: a manual "attended" flag in the report in v1. Document how to combine it with activity completion.
6. Site policies: both are compulsory and handled by the core login flow. The plugin has no policy code.
7. No anonymous registration. The landing page stays public when the instance is public; the Register action requires login. Visitors go to the site login with a return URL to the landing page (signup link available when self-registration is on) and register in one step after login.
8. Cancellation always requires login and an explicit confirmation; no token links.
9. Event start and end are interpreted in the event timezone, not in the editor's timezone. The `date_time_selector` converts the typed wall clock time when the form is built, so the form reads the submitted `timezone` (else the stored one, else `99`) in `edit_instance_form()` and passes it as the selector `timezone` option. The same timezone is used to show the stored times when editing. The timezone select comes first among the event fields, before the date selectors. The stored timestamps stay UTC. `add_instance()` and `update_instance()` take absolute timestamps and do no conversion. Registration open and close dates stay in the editor's timezone. Tradeoff: the form relies on `optional_param()` during form definition, and changing the timezone select does not move the typed times until the form is saved, so the time typed is always the local time in the chosen timezone.
10. Questions (phase 3): label up to 255 characters, each option up to 255, options must be unique per question (checkbox answers store option strings). The type of a question cannot change once it has answers, and its options cannot be removed or renamed (adding and reordering are allowed, answers store the option strings). Label and options are stored as typed (a `<` is kept) and escaped on output with `question_manager::format_text()`. Reordering and deleting go through POST with sesskey; the management page is `questions.php?enrolid=<enrolid>`, reached from the instance list icon and the instance form. The landing URL on the instance form reuses `core/copy_to_clipboard`, no own AMD module.
11. (10.11) Stored timezone: the option `99` of the form means the timezone of the editor at save time. `add_instance()` and `update_instance()` replace `99` (or an empty value) with `core_date::get_user_timezone()`, so `enrol_event.timezone` is always a real identifier and the event does not move when a profile timezone changes. Named zones are kept as they are.
12. Numeric text fields (`maxplaces`, `reminderhours`) are read as raw text so that values such as `many`, `1.5` or `1e3` fail validation instead of becoming 0. `add_instance()` also requires the event start and end, because the calendar events, the reminder and the `.ics` file need them.
