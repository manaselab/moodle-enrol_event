# Demo guide: European Student Card, Technical Development Forum

Script to demo `enrol_event` end to end. The local dev stack is assumed: Moodle at `http://localhost:8052` (or `http://moodle52.test`), mail at `http://localhost:18025` (Mailpit). Commands run from the host in the `moodle-docker` folder.

Event: 1 December 2026 (Tuesday), 10:30 to 12:00, online, 50 places, 3 questions.

## 1. Preparation

### 1.1 Site

1. Site administration > Plugins > Enrolments > Manage enrol plugins: enable Event registration.
2. Purge caches: `docker compose exec moodle52 php admin/cli/purge_caches.php`
3. Site administration > Plugins > Authentication > Manage authentication: enable Email-based self-registration, so a new visitor can create an account.
4. Check `forcelogin` is off (Site administration > Security > Site security settings), or the landing page asks for login.
5. Create two test users: one student (`student1`) and one more (`student2`) for the waiting list.

### 1.2 Course

Create a course:

| Field | Value |
|---|---|
| Course full name | `European Student Card: Technical Development Forum` |
| Course short name | `ESC-FORUM` |
| Visibility | Show |

The landing page title is the course full name.

### 1.3 Enrolment method

In the course: Participants > Enrolment methods > Add method > Event registration. Use these values.

| Field | Value |
|---|---|
| Custom instance name | `Technical Development Forum` |
| Allow event registrations | Yes |
| Assign role | Student |
| Landing page visibility | Public |
| Landing page slug | `esc-forum` |
| Event timezone | `Europe/Brussels` (choose it before the times) |
| Event start | 1 December 2026, 10:30 |
| Event end | 1 December 2026, 12:00 |
| Modality | Online |
| Online meeting URL | `https://meet.example.com/esc-forum` |
| Banner image | any web image, for example 1200 x 400 |
| Short summary | `Technical forum about the European Student Card.` |
| Description | Agenda and links, a few lines |
| Registration opens | disabled |
| Registration closes | disabled |
| Maximum places | `50` |
| Enable waiting list | Yes |
| Data protection notice | Two lines: who handles the data and why |
| Email subject | keep the default |
| Email body | keep the default |
| Reminder hours | `240` (so the reminder is due now, see 8) |
| Show in the site calendar | Yes |

Save. Open the instance again with the edit icon: the landing URL, the questions link and the registrations link are there now.

### 1.4 Questions

In the instance form click Manage registration questions, then Add question, three times:

| Order | Question | Type | Options | Required |
|---|---|---|---|---|
| 1 | Organisation | Short text | | Yes |
| 2 | Job title | Short text | | Yes |
| 3 | Country | Country | | Yes |

## 2. Publish the landing URL

1. Open the instance form. In "Landing page URL" click Copy. The URL is `http://localhost:8052/enrol/event/view.php?e=esc-forum`.
2. Site calendar: with "Show in the site calendar" on, the event is already in the site calendar. If the front page has the Upcoming events block, it shows there. Its link goes to the course page. The landing URL is in the event description.
3. Front page link: Site home > Turn editing on > Add a block > Text. Title "European Student Card Forum", content a link to the copied URL. Save.
4. Open the front page logged out and check both entries.

## 3. Visitor flow

1. Logged out, open the landing URL. Show: banner, title, summary, status Open, "50 of 50 places left", date and time with the timezone name, modality Online, the Add to calendar links.
2. Point out: "The meeting link is shown to registered users." The URL is not on the page.
3. Click Register. The login page opens.
4. Option A: log in as `student1`. Option B: click Create new account, confirm the email from Mailpit, then log in. Core returns to the form.
5. The form shows name and email read-only, the 3 questions, the data protection notice and the consent box.
6. Press "Complete registration" without consent: "You must accept the privacy notice to register." Fill in the answers, tick consent, submit.
7. "You are registered for this event." The user lands in the course.
8. Open the landing page again: status Registered, "49 of 50 places left", the Join the meeting link, a Cancel my registration button.

## 4. Waiting list

1. As admin, edit the instance and set Maximum places to `1`. Save. One user is registered, so the event is full.
2. Logged out, log in as `student2` and open the landing page: status Full and a "Join the waiting list" link.
3. Register: "This event is full. You are on the waiting list ...". Status "On the waiting list".
4. Keep this state for the cancel flow. Afterwards set the places back to `50` if you want to continue with the full flow.

Alternative without changing places: set places to 1 before the first registration.

## 5. Cancel flow

1. Log in as `student1` and open the cancel link (button on the landing page, or the link in the confirmation email).
2. Show that opening the page does nothing: "Do you want to cancel your registration?".
3. Press "Keep my registration": nothing changes. Open again and press "Confirm cancellation".
4. "Your registration has been cancelled."
5. Log in as `student2`: the landing page shows Registered. They are enrolled in the course.
6. Show the mail of both (see 7).

Opening the cancel link logged out goes to the login page, then back to the confirmation.

## 6. Manager view

1. Log in as admin or teacher. Instance form > View registrations.
2. Show the columns (status, source, dates, attended, and the 3 questions) and the filters.
3. Click Mark as attended on a registered user, Confirm. The icon changes to Remove attended mark.
4. Export: use the report download at the bottom (CSV or Excel).
5. Optional: with a waiting user, click Move from the waiting list, Confirm.

## 7. Emails

Open Mailpit at `http://localhost:18025`. Expected messages:

| Action | Message | Attachment |
|---|---|---|
| Registered | "Registration confirmed: European Student Card: Technical Development Forum" with date, meeting link, cancel link | `esc-forum.ics` |
| Joined the waiting list | "You are on the waiting list: ..." | none |
| Moved from the waiting list | "A place is free for you: ..." | `esc-forum.ics` |
| Cancelled | "Registration cancelled: ..." | none |
| Reminder | "Reminder: ..." | none |

If a mail is missing, check the user's message preferences and run cron: `docker compose exec moodle52 php admin/cli/cron.php`.

## 8. Reminder

The reminder is sent to registered users when the event starts within "Reminder hours" from now. With 240 hours the event on 1 December is in range from 21 November.

```
docker compose exec moodle52 php admin/cli/scheduled_task.php --execute='\enrol_event\task\send_reminders'
```

Expected output: `enrol_event: N reminders sent`. Run it again: `0 reminders sent`. The dev stack cron runs every minute, so it may have sent them already. Then Mailpit has the mail and the command prints 0.

To demo it twice, reset the sent time in the database: `UPDATE mdl_enrol_event_reg SET timereminded = 0;` (adjust the prefix).

## 9. Calendar file

1. On the landing page click "Download .ics file". Open it in a calendar app or a text editor: event name, start and end in UTC, the landing URL. There is no meeting URL in this file.
2. Show the Google Calendar and Outlook on the web links.
3. The `.ics` in the confirmation email is the version with the meeting URL.

## 10. Cleanup

1. Delete the front page Text block.
2. Delete the test course (this removes the instance, registrations and calendar events).
3. Delete `student1`, `student2`.
4. Clear Mailpit (Delete all in the UI).
5. Restore the plugin state if you changed settings: Maximum places `50`.

## Checklist

| Show | Expected |
|---|---|
| Landing page, logged out | Banner, title, summary, Open, 50 of 50 places left, no meeting URL |
| Register as a visitor | Login page, then the form after login |
| Submit without consent | Error "You must accept the privacy notice to register." |
| Submit with answers | "You are registered for this event.", enrolled in the course |
| Landing page as registered user | Status Registered, meeting link visible, 49 of 50 places left |
| Full event with waiting list | Status Full, Join the waiting list, then On the waiting list |
| Cancel page | Asks first, cancels only after Confirm |
| After a cancel | Next waiting user is Registered and gets a mail |
| Registrations report | Rows with answers, filters, export works |
| Mark as attended | Success message, icon changes |
| Mailpit | Confirmation with .ics, waiting list, promoted, cancelled |
| Reminder task | `N reminders sent`, second run 0 |
| .ics download | Valid file, no meeting URL |
| Front page / site calendar | Event visible to visitors |

## What not to promise

- Registration without an account. Visitors must log in or create an account first. Without self-registration on the site, new people cannot register.
- Cancel by a link in one click. It asks for login and confirmation.
- Spam protection beyond the rate limit. No captcha, no honeypot.
- Filling profile fields (university, community role) from the answers.
- Attendance tracking or completion from "attended". It is a manual flag.
- More than one event per course.
- A short URL like `/enrol_event/<slug>`. Use `view.php?e=<slug>`.
- Managers adding people by hand to the event.
- Landing page in the Manas E-Lab look. The theme styling is a separate change.
- Other languages. Strings are in English for now.
- That visitors see the event in the front page calendar unless "Show in the site calendar" is on.
