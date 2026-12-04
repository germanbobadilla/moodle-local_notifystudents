# Changes

## 0.2.0 (2026-12-02)

- A simple email layout for every notification: course name and start date in a header in
  the site's brand colour, the message, an "Open the course" button, the instructor and a
  footer. Shorter default message, since the layout shows the course, date and link (a site
  still using the old default gets the new one). Empty templates fall back to the built-in
  default instead of sending a blank email.
- Course page: the message is a plain-text "Message for students" instead of an HTML editor,
  and "Preview the email" shows the email and push text as a student gets them.
- Dashboard landing page and a shared tab bar on every admin page; one "Notify students"
  entry under Site administration > Users > Accounts instead of a category under Local plugins
  that printed the settings inline. The breadcrumb on the inner pages reads
  Accounts › Notify students › page.
- Admin pages rebuilt with Moodle's own components: Mustache templates, Bootstrap cards,
  Moodle's tertiary navigation (page selector) instead of a custom tab row, and Moodle's chart
  API for sends per day. The page heading reads "Notify students" instead of the site name.
- Course page only about the course, with its own tabs: Overview (an "X of Y notified"
  summary, the first 5 students, the settings and the recent sends), Students (all of them,
  filtered by notified or not, 50 to a page) and Enrol students. Send now on the first two. The confirmation
  only offers the sends that make sense.
- Enrol students on the course page: pick users with Moodle's own user search, enrol them with
  the course's manual enrolment and send them the notification straight away (logged as
  "Enrolled here"). Only on this page; other enrolments are handled as before.
- Paste emails on the Enrol students tab: up to 100 addresses of existing accounts, a preview
  of who is enrolled, enrolled again, only notified or skipped (and why), then enrol and notify.
- Separate capabilities in the course: view, manage (settings), send (Send now) and enrol, and
  a "Roles that can enrol" setting (Manager by default). Without manage the settings are
  read-only.
- Upcoming courses page: every course not started yet, paged and filtered by window,
  category and name. The dashboard shows a summary and only the next 8 courses.

- Category schedules: saved settings and message for a category and its subcategories, used by
  the hourly task. Courses use their own settings, else the nearest category's, else the site's.
- No duplicates: every way of sending skips students already notified for the course's current
  start date on that channel, unless you choose to resend. The scheduled task keeps sending to
  late enrolments until the course starts.
- The log stores the student's email and the course start date for each send.
- Sent notifications (report and course page) show one row per student and send, with its
  channels together ("Email, Push") and any failed channel named ("Failed: Push"). The channel
  filter keeps sends that used that channel; the result filter treats any failed channel as
  failed.
- Sent notifications dashboard with totals, filters (category, course, student, channel,
  source, result, dates) and CSV/Excel download; new capability local/notifystudents:viewreport.
- Course page shows where its settings come from, who is already notified, and can reset to
  category or site settings.

## 0.1.0 (2026-12-02)

- First version: course page with settings, recipients, *Send now* and log; site settings
  (allowed roles, student roles, enrolment status, schedule, defaults, templates); hourly
  scheduled task; *Run by category*; email and push; activation of not-current enrolments;
  privacy provider; cleanup on course deletion.
