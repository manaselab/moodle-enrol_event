# Changelog - enrol_event

All notable changes to this plugin are documented here.

## 0.1.0 - 2026-11-24 (`2026112400`)

First release (alpha). Requires Moodle 5.2 (branch 502). Supported: 5.2 only.

### Added

- **Event registration enrolment method** - a course gets one "Event registration" instance with event dates and timezone, modality (online, on site, hybrid), location, meeting URL, banner, summary, description, registration window, maximum places, waiting list, data protection notice, confirmation email text, reminder hours and a site calendar option.
- **Public landing page** - `enrol/event/view.php?id=<instanceid>` or `view.php?e=<slug>` shows the event without login when the instance is public. The meeting URL is shown only to registered users.
- **Registration for logged-in users** - the Register button sends visitors to the site login and back. The form asks the configured questions and a consent checkbox. Registered users are enrolled with the instance role.
- **Registration questions** - six types (short text, long text, radio buttons, dropdown, checkboxes, country), required flag, ordering, stored in plugin tables.
- **Capacity and waiting list** - places are taken under a lock. When a place is freed by cancellation or unenrolment, the oldest waiting user is enrolled and notified.
- **Cancellation** - own registration from the landing page or from the emailed link. It always needs login and a confirmation click.
- **Notifications** - five message providers (confirmation, waiting list, moved from the waiting list, cancellation, reminder). Confirmation and promotion messages carry an `.ics` file.
- **Reminder task** - `\enrol_event\task\send_reminders` runs every 15 minutes.
- **Calendar** - `.ics` download, Google and Outlook links, a course calendar event and an optional site calendar event.
- **Registrations report** - filters, search, one column per question, CSV/Excel/other exports, and manual actions: promote, cancel, resend message, mark attended.
- **Admin settings** - default role, registration rate limits per user and per IP, default reminder hours.
- **Privacy API** - metadata, export and deletion of registrations and answers.
- **Backup and restore** - settings, questions and files always. Registrations and answers with user data.
- **Capabilities** - `enrol/event:config`, `enrol/event:manage`, `enrol/event:viewregistrations`, `enrol/event:unenrol`, `enrol/event:unenrolself`.
- **Friendly landing URL** - `/r.php/enrol_event/<slug>` (`/enrol_event/<slug>` with `routerconfigured`) redirects to `view.php?e=<slug>`. The instance form shows it as the Landing page URL when there is a slug. `view.php?id=` and `?e=` are unchanged. Purge caches after installing so the router finds the route.
- **Tests** - PHPUnit tests and Behat scenarios (`@enrol_event`).

### Security

- **Rate limit** - registering and cancelling are limited per user and per IP address (5 and 20 changes in 10 minutes by default).
- **No state change on GET** - cancel and manual actions ask for confirmation and act only on POST with a valid sesskey.
- **Meeting URL** - it is never in the public `.ics` file or on the page for visitors.

### Notes

- Registration requires an account. Visitors without one need self-registration enabled on the site. The instance form warns when it is off.
- After registering the user returns to the landing page. The course calendar event links to the course page and the site event to the landing page.
- Enable the plugin in Site administration > Plugins > Enrolments > Manage enrol plugins, then purge caches.
- Reminders need cron.
- Strings ship in English, Catalan, Spanish, Russian, Turkish and Kyrgyz. The five translations are machine-made and not yet reviewed by native speakers.
- The theme styling of the landing page is not included. See the README for the CSS classes.
