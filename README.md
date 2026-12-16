# Notify Students

**Notify Students** (`local_notifystudents`) emails and pushes a "your course is about to
start" notice to the students of a course, N days before its start date. Moodle 4.5 and 5.3.

## Who can use it

- **Site administrators**: everything, including the global settings and *Run by category*.
- **In a course**: *Notify students* in the course's *More* menu. Each part has its own
  capability, and every one also needs a role from the *Allowed roles* setting:

  | Capability | What it allows | Default |
  | --- | --- | --- |
  | `local/notifystudents:view` | Open the page: students, who is notified, recent sends | Editing teacher, Manager |
  | `local/notifystudents:manage` | Change the course's settings and message, or reset them | Editing teacher, Manager |
  | `local/notifystudents:send` | Send now | Editing teacher, Manager |
  | `local/notifystudents:enrol` | Enrol students (search or paste emails) and notify them | Manager |

  Enrolling also needs `enrol/manual:enrol`, an enabled manual enrolment in the course, and a
  role from the *Roles that can enrol* setting (Manager by default). Without `manage` the
  settings are shown read-only.

## Recipients

Users with a *Student role* (setting) in the course whose enrolment is not suspended and has
not ended:

- **Active**: the enrolment has started.
- **Not current**: enrolled, but the enrolment starts in the future (or its enrolment method is
  disabled).

*Enrolment status* chooses both, active only, or not current only. With **Activate
not-current enrolments** on, a future enrolment's start is set to now when the notice is sent,
through the enrolment plugin, so the usual events fire; with *Active only*, those students are
notified too, since they are active once activated. Accounts that cannot log in (suspended, or
the *No login* authentication) are never notified.

## Channels

- **Email**: sent from the no-reply address, HTML with a plain-text part.
- **Push**: a Moodle notification (`coursestart` provider): the web bell and the Moodle app.
  Email is disallowed for this provider so nobody gets two emails.

## Message templates

Every email uses the same simple layout (`templates/email.mustache`): the site name, a header
in the site's brand colour with the course name and start date, the message, an *Open the
course* button, the instructor and a one-line footer. Tables and inline styles, so it looks the
same in mail clients; a plain-text version goes with it.

- **Site:** the main template for the email subject, email body (HTML) and push text.
- **Category schedule:** its own subject and body (HTML), optional.
- **Course:** an optional subject and a plain-text *Message for students* (a blank line
  starts a paragraph). *Preview the email* on the course page shows the email and the push
  text as the first student gets them.

An empty template at every level falls back to the built-in default, so a notification is
never sent blank. Placeholders: `{firstname}`, `{lastname}`, `{fullname}`,
`{email}`, `{coursename}`, `{courseshortname}`, `{courseurl}`, `{startdate}`, `{enddate}`,
`{daysuntilstart}`, `{teachers}` (course contacts), `{sitename}`, `{siteurl}`.

## Which settings a course uses

The first that exists wins:

1. **The course's own settings**, saved on its *Notify students* page. *Reset to category or
   site settings* removes them.
2. **The nearest category schedule** (Site administration > Users > Accounts > Notify
   students > *Category schedules*): its own category, then the parent, then the grandparent.
3. **The site defaults.**

The email subject and body fall back the same way, each on its own: an empty course message
uses the category's, and an empty category message uses the site template.

## Four ways to send

1. **Automatically**: the scheduled task *Send course start notifications* runs hourly. For a
   course whose effective *Send automatically* is on, it starts sending at *Send at* (server
   time, 00:00 = midnight) on the day *Days before start* before the start date, or in the hour
   before the start if that would be later. Each run after
   that, until the course starts, sends to students not notified yet, so late enrolments are
   covered.
2. **Send now** on the course page: saves the settings, then offers *Send to the N not yet
   notified* or *Send to all again*.
3. **Run by category** (admins): a one-off run over a category and all of its subcategories.
   *Preview* lists the courses with how many students are still to notify; *Send* queues one
   ad hoc task per course for the next cron run. It saves nothing: use *Category schedules*
   for anything recurring.
4. **Enrol students** on the course page, two ways:
   - *Search*: Moodle's own user search, as on the Participants page.
   - *Paste emails*: up to 100 addresses, one per line or separated by commas, semicolons or
     spaces ("Name <email>" works too). Matched by email to existing accounts only; no accounts
     are created. A preview shows who will be enrolled, who is enrolled again (suspended or
     ended), who is already enrolled (only notified), and who is skipped: no account, more than
     one account with the email, suspended account, not an email, pasted twice.

   Students are enrolled with the course's manual enrolment, with a student role, and with
   *Notify* ticked they get the notification at once. Enrolments made anywhere else are not
   touched.

## No duplicates

A student counts as notified once a successful send is logged for the same **user id +
course id + channel + course start date**. Every way of sending checks this, so the
scheduled task, Send now, Run by category and Enrol students never repeat each other. Only an explicit
*resend* sends again. If the course's start date changes, everyone is due again. The user id
is the key, not the email (emails change, and accounts can share one). The email at send time
is stored in the log.

Only one send per course runs at a time; another one waits a few seconds, then gives up (the
hourly task tries again next run, Send now asks you to retry). Each student's send is logged
as soon as it goes out, so a send that stops half way does not repeat the students it reached.

When a channel fails for a student three times, the scheduled task stops retrying it for that
start date; *Send now* still tries.

## Admin pages

Site administration > Users > Accounts > **Notify students** opens the dashboard. The page
selector in its action bar (Moodle's tertiary navigation) leads to the other pages, which are
hidden from the admin tree. The pages are built from Moodle's own components: Mustache
templates with Bootstrap cards, Moodle tables and Moodle's chart API; styles.css only adds the
stat icons and status colours.

- **Dashboard**: last 30 days (students notified, emails, push, failed, activated, queued);
  a summary of the courses starting in the next 30 days (how many, automatic on and off,
  already notified) with the next 8 and their status; sends per day as a chart; recent sends
  and the category schedules.
- **Upcoming courses**: every course that has not started yet, soonest first, 25 to a page,
  filtered by window (7 to 90 days or all), category with subcategories, and name. Each row
  shows whether and when it sends, where its settings come from and how many are left to
  notify. The status is only worked out for the rows shown, so large sites stay fast.
- **Sent notifications**, **Category schedules**, **Run by category** and **Settings**.

## Sent notifications dashboard

Site administration > Users > Accounts > Notify students > *Sent notifications*
(capability `local/notifystudents:viewreport`, managers by default). It shows totals
(students, courses, emails, push, failed, activated) and every send. You can filter by
category (with its subcategories), course, student name or email, channel, source, result and
date range, sort, and download as CSV or Excel. Each course page also lists its last 50 sends.
