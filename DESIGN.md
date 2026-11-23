# enrol_event design

Status: draft for review. No code is written until this document is approved.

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
| reCAPTCHA | `MoodleQuickForm_recaptcha` with `verify()`, used by `login/signup_form.php`; enabled when `recaptchapublickey` and `recaptchaprivatekey` are set | `lib/form/recaptcha.php:41,89`, `lib/authlib.php:1103` |
| Rate limiting | No generic core rate limiter. Only login lockout (`login_attempt_failed()`). | `lib/authlib.php:903-1086` |
| Email rules | `validate_email()`, `email_is_not_allowed()`, `$CFG->allowaccountssameemail` | `lib/authlib.php:1188-1210`, `lib/moodlelib.php:6312` |
| Anonymous page pattern | `course/info.php`: no `require_login()` unless `$CFG->forcelogin`, `$PAGE->set_course()`, visibility check | `course/info.php:46-62` |
| Cookie-less output | `define('NO_MOODLE_COOKIES', true)` in `calendar/export_execute.php` | `calendar/export_execute.php:25` |
| Course index | `$PAGE->set_show_course_index(false)` hides it; it is also hidden when the user cannot access the course | `course/lib.php:2840-2856` |

### Accounts, confirmation and passwords

- `auth_email::user_signup_with_confirmation()` hashes a plain password, calls `user_create_user()`, fires `user_created`, then `send_confirmation_email()` with `user.secret` (`auth/email/auth.php:104-140`, `lib/moodlelib.php:6196`).
- `signup_setup_new_user()` sets `confirmed = 0`, `lang = current_language()`, `secret`, `auth = $CFG->registerauth` (`lib/authlib.php:1257`).
- Password set by token: `core_login_generate_password_reset($user)` creates a `user_password_resets` row (`login/lib.php:321`). `/login/forgot_password.php?token=...` runs `core_login_process_password_set()`, which applies the site password policy, logs the user in with `complete_user_login()` and redirects to `$SESSION->wantsurl` (`login/lib.php:224-315`). The token lives `$CFG->pwresettime` (default 1800 s).
- `setnew_password_and_mail()` and the `create_password` preference send a plain-text password. The plugin MUST NOT use them.

### tool_policy

- `api::accept_policies()` requires a logged-in user with `tool/policy:accept` (`admin/tool/policy/classes/api.php:786-958`). It cannot run for an anonymous visitor.
- `api::create_acceptances_user_created()` observes `\core\event\user_created` (`db/events.php:29-30`). If the new user row has `policyagreed = 1` and `$CFG->sitepolicyhandler === 'tool_policy'`, it inserts acceptances for every current compulsory version of audience "logged in", then calls `update_policyagreed()` (`api.php:1071-1115`).
- `update_policyagreed()` sets `policyagreed = 0` again if any current optional policy has no answer (`api.php:1020-1027`). Optional policies therefore still prompt on first login.
- Policy documents are viewable without login at `/admin/tool/policy/view.php?versionid=X` (`NO_SITEPOLICY_CHECK`, `view.php:36`).
- Not checked: the live site's `auth`, `registerauth`, `sitepolicyhandler` and whether the 2 policies are compulsory. Run `php admin/cli/cfg.php --name=<setting>` on the target site before phase 6.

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

- One `enrol_event` instance per course (see decision 4).
- Instance settings listed in the requirements, except profile field mapping.
- Question management page (6 types: short text, long text, radio, dropdown, checkboxes, country).
- Public or logged-in-only landing page, `.ics` download, Google and Outlook web links.
- Registration for anonymous, existing-account and logged-in users, with email verification.
- Account creation with policy acceptance and set-password through core.
- Capacity, waiting list, automatic promotion, cancellation by token, self-unenrol and manager.
- Registrations report with filters, search, CSV/Excel export, manual actions (promote, cancel, resend confirmation, mark attended).
- Course calendar event sync, Message API notifications, reminder task, purge task.
- Privacy API, backup/restore, events, PHPUnit, Behat.

Out of scope for v1:

- Profile fields `university` and `communityrole`: not asked, not mapped (user decision).
- Mapping a question to a profile field. It needs per-type validation against `user_info_field` menus and locking rules. It is not trivial, so it moves to v2. The question table leaves room for a `profilefield` column added by `upgrade.php`.
- Payments, multiple sessions per event, recurring events, group assignment, external webinar APIs (Teams, Zoom).
- Integration with `mod_attendance`. v1 has a simple "attended" flag (decision 5).
- A friendly route through the core router. v1 supports `view.php?e=<slug>`; the router route is phase 14, optional.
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
| timezone | char 100 | IANA name used for display and `.ics`, default `99` (user/server) |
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

### `enrol_event_reg` (one row per person per instance)

| Column | Type | Notes |
|---|---|---|
| id | int 10 | PK |
| enrolid | int 10 | FK `enrol.id` |
| userid | int 10 | 0 until the account exists or is matched |
| email | char 100 | lowercased |
| firstname, lastname | char 100 | |
| lang | char 30 | page language at submit time |
| status | int 2 | 0 pending, 1 registered, 2 waiting, 3 cancelled, 4 expired |
| source | int 2 | 0 anonymous new, 1 anonymous existing, 2 logged in, 3 manager |
| policyversions | char 255 | accepted `tool_policy` version ids, comma separated |
| timeconsented | int 10 | consent checkbox time |
| attended | int 1 | |
| timecreated | int 10 | |
| timeconfirmed | int 10 | email verified or logged-in submit; orders the waiting list |
| timecancelled | int 10 | |
| timereminded | int 10 | 0 until the reminder is sent |
| timemodified | int 10 | |

Indexes: unique `enrolid, email`; `enrolid, status, timeconfirmed` (counting and promotion); `userid`; `status, timecreated` (purge).

A person who cancels and registers again reuses the row. No IP address is stored.

### `enrol_event_token`

| Column | Type | Notes |
|---|---|---|
| id | int 10 | PK |
| regid | int 10 | FK `enrol_event_reg.id` |
| purpose | char 20 | `confirm`, `cancel` |
| tokenhash | char 64 | SHA-256 hex of the raw token, unique |
| timeexpires | int 10 | |
| timeused | int 10 | 0 until used |
| timecreated | int 10 | |

Index: `regid, purpose`.

### `enrol_event_answer`

| Column | Type | Notes |
|---|---|---|
| id | int 10 | PK |
| regid | int 10 | FK `enrol_event_reg.id` |
| questionid | int 10 | FK `enrol_event_question.id` |
| value | text | plain text; checkbox answers as a JSON array of option strings; country as ISO code |

Unique: `regid, questionid`. Deleting a question deletes its answers after a confirmation dialog.

### Caches (`db/caches.php`)

- `ratelimit`: application cache, simple keys, TTL = window. Keys are `sha256(ip)` and `sha256(email)`.

## 4. Flows

Shared rules for every submit:

- The registration form is a `moodleform` posted to `view.php`. `sesskey` is checked (anonymous sessions have one).
- Checks in order: instance enabled, course visible, registration window open, honeypot empty, rate limits, reCAPTCHA (anonymous only, when configured), field validation, `email_is_not_allowed()`, consent ticked.
- Capacity is only checked when a seat is taken (confirmation), under a lock `\core\lock\lock_config::get_lock_factory('enrol_event')` keyed by `enrolid`. Pending rows hold no seat (decision 2).
- Every email to an address without a verified account goes out through `email_to_user()`, as core does for `send_confirmation_email()`. Everything after that uses the Message API.
- Emails are sent from an ad hoc task, so the new-email and existing-email paths take the same time on screen.

### 4.1 Anonymous visitor, new email

1. Visitor opens `view.php?id=<enrolid>` (or `?e=<slug>`). Instance is public.
2. Visitor fills first name, last name, email, questions, consent, policy checkboxes and reCAPTCHA.
3. Server finds no account with that email.
4. Server upserts `enrol_event_reg` (status pending, source 0) and its answers, stores accepted policy version ids, creates a `confirm` token (48 h), queues the verification email.
5. Page shows "Check your email to confirm your registration". Same text as 4.2.
6. Visitor clicks the link: `confirm.php?token=<raw>`. GET shows a "Confirm my registration" button. Nothing changes on GET, so link scanners in mail gateways cannot consume the token.
7. POST with `sesskey`: token is valid, unused, not expired. Mark it used.
8. Create the account: `auth = manual`, `confirmed = 1`, username = email if `core_user::clean_field()` keeps it intact, otherwise `<localpart><n>`; `lang = reg.lang`; `policyagreed = 1` when the stored ids cover every current compulsory version; no password (`AUTH_PASSWORD_NOT_CACHED`). `user_create_user($user, false, true)` fires `user_created`, so `tool_policy` writes the acceptances.
9. Take the seat under the lock: enrol with the instance role (status registered) or put on the waiting list (status waiting).
10. Send the confirmation (or waiting list) message with the `.ics` attached and a fresh `cancel` token link.
11. Set `$SESSION->wantsurl` to the course (registered) or landing page (waiting). Call `core_login_generate_password_reset()` and redirect to `/login/forgot_password.php?token=...`. Core shows the set-password form, applies the password policy, logs the user in and redirects.
12. If the visitor leaves before step 11 finishes, the confirmation email says "Use Forgotten password to set your password". No second email is sent.

### 4.2 Anonymous visitor, existing email

1. Steps 1-2 of 4.1.
2. Server finds one or more accounts with that email. Nothing is disclosed: the page shows the same "Check your email" text.
3. Server upserts the pending row (source 1, userid = matched id, or 0 if several accounts share the email), stores answers, creates a `confirm` token, queues a different email: "Someone asked to register this address for <event>. Confirm here. If it was not you, ignore this email."
4. Click: GET page with a button, POST with `sesskey`, token marked used.
5. If `userid = 0` (shared email), the page asks the user to log in. After login, the confirm page matches `$USER->email` and links the row.
6. Take the seat (4.1 step 9). Send the confirmation message.
7. Page shows "You are registered" with a "Log in to open the space" button. The token does not create a session (decision 1).

Answers given anonymously replace earlier answers only after confirmation. Before it, they live in the pending row.

### 4.3 Logged-in user

1. User opens the landing page. First name, last name and email are prefilled and read-only.
2. Policy checkboxes are hidden (already accepted at login). Consent checkbox stays.
3. No reCAPTCHA, no email verification.
4. Submit: create or reuse the row with source 2, `timeconfirmed = now`, take the seat, send the confirmation message.
5. A user already enrolled in the course by another method sees "You already have access to this space" and no form.
6. The guest user is treated as anonymous.

### 4.4 Full event, waiting list and promotion

1. At seat time, `registered count >= maxplaces` and `maxplaces > 0`.
2. Waiting list on: status waiting, no course enrolment, "waiting list" message with a cancel link.
3. Waiting list off: the confirm step tells the user the event filled up and the row goes to cancelled. While full, the landing page shows the "Full" badge and disables the Register button.
4. A seat frees up when a registration is cancelled (4.5), the user is unenrolled by any path (hook `before_user_enrolment_removed`), or a manager raises `maxplaces`.
5. Under the lock, promote the oldest waiting row by `timeconfirmed`: enrol, status registered, event `registration_promoted`, "promoted" message with `.ics` and cancel link. Repeat while seats remain.
6. A manager MAY promote by hand from the report, even above capacity, with a confirmation dialog.

### 4.5 Cancel through the token

1. Every confirmation, waiting and promotion message carries `cancel.php?token=<raw>`. The `cancel` token expires at `timeend`.
2. GET shows the event and a "Cancel my registration" button. Nothing changes on GET.
3. POST with `sesskey`: token valid. Under the lock, unenrol (registered) or drop from the list (waiting), status cancelled, `timecancelled`, mark token used.
4. Event `registration_cancelled`, cancellation message, promotion (4.4 step 5).
5. A logged-in registered user can also cancel from the landing page (`enrol/event:unenrolself`).

### 4.6 Reminder task

1. Scheduled task `send_reminders`, every 15 minutes.
2. Select instances with `reminderhours > 0` and `timestart - reminderhours * 3600 <= now < timestart`.
3. For each registered row with `timereminded = 0`: send the reminder message (meeting URL for online and hybrid), set `timereminded`.
4. Waiting rows get no reminder.
5. Idempotent: a second run sends nothing.

### 4.7 Purge task

1. Scheduled task `purge_pending`, daily.
2. Pending rows whose `confirm` token expired more than `pendingretention` days ago (default 7) are deleted with their answers and tokens. Used and expired tokens older than 30 days are deleted.

## 5. Decisions

### 5.1 Description source

Decision: own editor in the instance form. When empty, the landing page shows the course summary.

Why: the theme cards read the course summary and cut it at two lines (`README.md:193-200`). A full agenda with links would land there. The own editor also allows files scoped to the instance and different text per event if a space ever has more than one.

Alternative: course summary only. Less configuration, but couples the catalogue card to the landing page.

### 5.2 Account creation

Decision: the plugin verifies the email itself (token) and creates the account only after the click, with `auth = manual` and `confirmed = 1`.

Why:
- The user asked for email confirmation before enrolling. This is the same contract as `auth_email`: no account and no seat until the address is proven.
- `auth_email` needs `registerauth = email` and public self-registration. Turning it on also opens `/login/signup.php` to everyone, which the site may not want.
- `auth_manual` cannot be disabled, so these users can always log in.
- Creating the account after the click leaves no unconfirmed accounts and no blocked usernames from typos or abuse.

Alternative: `auth_email::user_signup_with_confirmation()` with a custom confirmation URL. It needs a plain password at signup (`auth/email/auth.php:107-108`), which the form does not ask for, and creates the account before verification.

### 5.3 Password setting

Decision: after confirmation, redirect to core `/login/forgot_password.php?token=...` from `core_login_generate_password_reset()`. Core applies the password policy, stores the hash and logs the user in.

Why: no plain-text password ever exists, and no password UI is duplicated. The 30-minute core token is fine because it is used right away.

Rejected: `setnew_password_and_mail()` and `create_password` (plain-text password by email).

### 5.4 Site policies

Decision: when `sitepolicyhandler = tool_policy`, the form lists the current versions of audience "logged in" with links to `/admin/tool/policy/view.php?versionid=X` and one required checkbox per compulsory policy. The new user is created with `policyagreed = 1` only if the stored ids match the current compulsory versions. The `tool_policy` observer then writes the acceptances. When the handler is core `$CFG->sitepolicy`, one checkbox links to that URL.

Limits: optional policies cannot be recorded without a session, so they prompt on first login. A version published between submit and confirmation also prompts on first login.

### 5.5 Abuse protection

- Honeypot: one text field (`website`) hidden by CSS, `aria-hidden="true"`, `tabindex="-1"`, `autocomplete="off"`, plus a signed form timestamp; submits faster than 3 s are treated as bots. Bot submits get the normal "Check your email" page and nothing is stored.
- Rate limits in the `ratelimit` cache: per IP hash 10 submits per 10 minutes, per email hash 3 verification emails per hour. Both are admin settings. Over the limit, the form shows a generic "Try again later" error.
- reCAPTCHA: `recaptcha` form element for anonymous users when both keys are set and the plugin setting `userecaptcha` is on (default on). Validation through the element, as `login/signup_form.php` does. Google's script is the only external request, and only because the site configured it.
- `email_is_not_allowed()` applies the site allow and deny lists.

Alternative: rate limits in a DB table. More reliable across a cluster with a file cache store. Switch if the site runs several web nodes without a shared cache.

### 5.6 Tokens

- Raw token: 32 bytes from `random_bytes()`, base64url (43 chars). Only shown in the email.
- Stored as SHA-256 hex. Lookup by hash. A database leak does not expose usable links.
- Purpose-bound (`confirm`, `cancel`), one registration each.
- Expiry: `confirm` 48 h (setting), `cancel` until `timeend`.
- Single use: `UPDATE ... SET timeused = :now WHERE id = :id AND timeused = 0`, checked by affected rows.
- Resending a confirmation creates new tokens and expires the old ones.
- GET never changes state; actions are POST with `sesskey`.

### 5.7 Slug

Decision: optional per-instance slug, unique site-wide, validated `[a-z0-9-]{3,100}`, suggested from the course short name. URL `view.php?e=<slug>`, which needs no web server change. `view.php?id=<enrolid>` always works.

Later: a router route `/enrol_event/{slug}` (served as `/r.php/enrol_event/{slug}` until `routerconfigured` is on) that redirects to `view.php`. Not in v1 because the site may not have the router rewrite configured.

### 5.8 Calendar sync

- One course event per instance: `eventtype = course`, `component = enrol_event`, `courseid`, `timestart`, `timeduration = timeend - timestart`, name from the course name, description with the landing page link. Id kept in `calendareventid`.
- Created or updated in `add_instance()` / `update_instance()`, deleted in `delete_instance()`, hidden when the instance is disabled.
- Core links non-module events to the course page (`event_exporter.php:82-87`), so the landing link goes in the description.
- Course events are only shown to people enrolled in the course. Visitors on the Home page will not see it. Optional site event: see decision 3.

### 5.9 Public page and its security model

- `view.php` does not call `require_login()` when the instance is public and `$CFG->forcelogin` is off. With `forcelogin` on, or with visibility "logged-in users", it calls `require_login()` (no course) and refuses guests.
- The page returns "not found" when the instance is disabled, the course is hidden, or the course does not exist, unless the user has `enrol/event:config`.
- Anonymous users see: banner, course name, summary, description, dates in their browser timezone with the event timezone named, modality, on-site location, remaining places, status badge, Register button, `.ics` without meeting URL.
- Only users with a registered row see the meeting URL: on the page when logged in, in the messages and in the `.ics` attachment.
- Nobody but `enrol/event:viewregistrations` sees the list of registrants.
- `ics.php` uses `NO_MOODLE_COOKIES` for public instances and never includes the meeting URL.
- `enrol_event_pluginfile()` serves `banner` and `description` files without login only for public, enabled instances in visible courses.
- All admin text goes through `format_string()` / `format_text()` in the course context. Emails are rendered with `force_current_language()` set to the recipient language, so the multilang filter picks the right language.
- The `.ics` text is escaped per RFC 5545.

### 5.10 Registrations report

Decision: a `core_reportbuilder` system report. It gives filters, search, paging and download in every dataformat, and one column per question can be added at runtime.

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

`manage` covers promote, cancel, resend, mark attended. Export requires `viewregistrations`.

### Events (`classes/event/`)

`registration_created`, `registration_confirmed`, `registration_waitlisted`, `registration_promoted`, `registration_cancelled`. Context course, `objecttable = enrol_event_reg`, `relateduserid` when known, `other.enrolid`.

### Message providers (`db/messages.php`)

`registration_confirmed`, `registration_waitlisted`, `registration_promoted`, `registration_cancelled`, `event_reminder`. Defaults: email and popup permitted and enabled. Verification emails (no account yet, or unverified address) are not message providers; they use `email_to_user()`.

The confirmation message uses the instance subject and body. Placeholders: `{firstname}`, `{eventname}`, `{eventdate}`, `{location}`, `{meetingurl}`, `{cancelurl}`. The other messages use language strings.

### Hooks (`db/hooks.php`)

- `core_enrol\hook\before_user_enrolment_removed`: mark the row cancelled, promote.
- `core_enrol\hook\before_enrol_instance_deleted`: clean tables, files, calendar events.
- `core_user\hook\before_user_deleted`: delete the user's rows and answers.
- `core_enrol\hook\after_enrol_instance_status_updated`: show or hide calendar events.

The core course welcome message is off for this plugin (`send_course_welcome_message_to_user` not used); the confirmation message replaces it.

### Scheduled and ad hoc tasks (`db/tasks.php`)

- `\enrol_event\task\send_reminders`: every 15 minutes.
- `\enrol_event\task\purge_pending`: daily, 03:xx random minute.
- `\enrol_event\task\send_registration_email`: ad hoc, verification emails.

### Privacy API

- Metadata: `enrol_event_reg` (email, names, lang, status, consent time, policy ids, attended, times), `enrol_event_answer` (value), `enrol_event_token` (hash, times). Link `core_message` and `core_enrol`.
- Contexts for user: course contexts with rows where `userid = :userid` or (`userid = 0` and `email = user.email`), so pending rows made before the account existed are found.
- Export per course context: registration, answers with question labels.
- Delete for user and for context: rows, answers, tokens. `core_userlist_provider` implemented.
- Pending rows of people who never got an account cannot be found by user id. They are removed by `purge_pending` after the retention period, stated in the privacy notice default text.

### Backup and restore

- `backup/moodle2/backup_enrol_event_plugin.class.php` and `restore_enrol_event_plugin.class.php`, like `enrol/lti/backup/moodle2/`.
- Always: `enrol_event` row, questions, files (`banner`, `description`, `privacynotice`).
- With user data: registrations and answers. Tokens are never backed up.
- Restore: slug cleared if it collides, calendar events recreated, user ids mapped, rows of unmapped users dropped.

### Admin settings (`settings.php`)

Default role, confirm token lifetime, pending retention days, rate limits, `userecaptcha`, default reminder hours.

## 7. Testing plan

PHPUnit (`tests/`), with a data generator (`tests/generator/lib.php`: `create_instance`, `create_question`, `create_registration`):

- `registration_manager_test`: new email creates pending row and no user; confirm creates user with `auth = manual`, `confirmed = 1`, right lang, enrolment with instance role; existing email links the right user; shared email asks for login; logged-in path enrols at once; already-enrolled user is refused; disabled instance, closed window, disallowed email rejected.
- `waitlist_test`: capacity reached goes to waiting; promotion order by `timeconfirmed`; raising `maxplaces` promotes several; core unenrol through the participants page promotes; waiting list off refuses the seat.
- `token_test`: hash stored, raw never stored; expiry; single use under a second attempt; purpose mismatch rejected; resend invalidates old tokens.
- `cancel_test`: cancel via token unenrols, sets status, fires event, sends message, promotes.
- `policy_test`: with `tool_policy` handler and 2 compulsory policies, the new user has 2 acceptances and `policyagreed = 1`; with a stale version id, `policyagreed = 0`.
- `ratelimit_test`, `honeypot_test`.
- `calendar_test`: create, update, disable, delete.
- `task/send_reminders_test`, `task/purge_pending_test`.
- `privacy/provider_test`: metadata, contexts (including email-matched pending rows), export, delete for user, delete for context, userlist.
- `backup_restore_test`: with and without user data, slug collision.
- `ics_test`: RFC 5545 escaping, no meeting URL in the public file.
- `message_test`: placeholders, language switching, attachment present.

Behat (`tests/behat/`), with a step that generates a token for a given email so the test can follow the email link:

- Anonymous visitor registers with a new email, confirms, sets a password and lands in the space.
- Anonymous visitor uses an existing email, sees the same message, confirms, logs in, has access.
- Logged-in user sees prefilled fields and registers in one step.
- Full event with waiting list: second user waits, first cancels through the link, second is enrolled.
- Logged-in-only instance redirects visitors to the login page.
- Manager filters the report, exports CSV, promotes and marks attended.
- Landing page and form pass `the page should meet accessibility standards` (`@accessibility`).

## 8. Phased delivery (small commits)

Each commit carries its tests and keeps phpcs clean.

1. `feat: add enrol_event skeleton` (version.php, lang/en, lib.php with `use_standard_editing_ui`, access.php, install.xml with all tables, settings.php).
2. `feat: add instance form and settings storage` (edit_instance_form, files, enrol_event row, validation).
3. `feat: add registration questions management`.
4. `feat: add public landing page and ics export` (renderables, templates, styles.css, pluginfile, slug lookup).
5. `feat: register logged-in users` (form, registration manager, seat lock, events).
6. `feat: register anonymous users with email verification` (tokens, ad hoc email task, account creation, policies, set-password redirect).
7. `feat: add abuse protection` (honeypot, rate limit cache, reCAPTCHA).
8. `feat: add waiting list, promotion and cancellation` (cancel.php, hooks).
9. `feat: add notifications and reminder task` (messages.php, templates, placeholders, `.ics` attachment, purge task).
10. `feat: sync calendar events`.
11. `feat: add registrations report and manual actions`.
12. `feat: implement privacy provider`.
13. `feat: support backup and restore`.
14. `test: add behat registration scenarios`.
15. `docs: add README, CHANGES and demo guide`.
16. Optional: `feat: add friendly route for slugs`.

## 9. Risks

- Mail gateways that prefetch links. Mitigated by GET-confirm pages (5.6).
- Seat races between two confirmations. Mitigated by the per-instance lock.
- Optional policies and new policy versions still prompt at first login (5.4).
- `$CFG->allowaccountssameemail` on: an email can match several accounts; the flow asks for login (4.2 step 5).
- File-based MUC on several web nodes weakens rate limits (5.5).
- `forcelogin` on makes every landing page require login (5.9).
- Course events are invisible to non-enrolled visitors on the Home page (5.8).
- reCAPTCHA loads a Google script; it only appears when the site already configured it.
- The theme's "CSS only for other plugins" rule means landing page polish depends on a separate theme change.

## 10. Decisions (resolved with the user)

1. Existing account: the confirmation link only confirms and enrols. It never logs the user in. The user logs in normally afterwards.
2. Seat timing: logged-in users take the seat at form submit. Anonymous users take it at email confirmation, because the address is not proven before that. A temporary hold for anonymous users is out of scope for v1.
3. Site calendar: per-instance option `sitecalendar`, default on for public instances. Events the user is enrolled in already show as course events.
4. One `enrol_event` instance per space in v1.
5. Attendance: a manual "attended" flag in the report in v1. Document how to combine it with activity completion.
6. Site policies: both are compulsory, so the `policyagreed=1` path at account creation covers them. Check `sitepolicyhandler` and the audience on the live site before phase 6.
