<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * English strings for the Notify Students plugin.
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['accessheading'] = 'Access';
$string['activate'] = 'Activate not-current enrolments';
$string['activate_desc'] = 'Default for new courses. When on, students whose enrolment has not started yet get their enrolment start set to now when the notification is sent, so they can enter the course.';
$string['activate_help'] = 'When on, students whose enrolment has not started yet get their enrolment start set to now when the notification is sent, so they can enter the course right away. Enrolments that are not current because their enrolment method is disabled are not changed.';
$string['activate_label'] = 'Make "Not current" students active when sending';
$string['activated'] = 'Activated';
$string['allowedroles'] = 'Allowed roles';
$string['allowedroles_desc'] = 'Only users with one of these roles in the course (or above it) see Notify students, and they also need the local/notifystudents:manage capability. Leave empty to rely on the capability alone. Site administrators always have access.';
$string['autodefault'] = 'Send automatically by default';
$string['autodefault_desc'] = 'Whether courses with no settings of their own and no category schedule send the notification automatically.';
$string['autosend'] = 'Send automatically';
$string['autosend_help'] = 'When on, the notification is sent automatically on the day that is "Days before start" before the course start date, at the hour set by the site administrator. Students enrolled later are notified on the next hourly run, until the course starts. Nobody is notified twice for the same start date; if the start date changes, everyone is notified again.';
$string['autosend_label'] = 'Send before the course starts';
$string['autostatus_due'] = 'Automatic notification: from {$a}, then hourly for new students until the course starts.';
$string['autostatus_off'] = 'Automatic notification: off.';
$string['autostatus_started'] = 'Automatic notification: not scheduled, because the course has no start date or has already started.';
$string['categoryid'] = 'Category';
$string['categoryid_help'] = 'Courses in this category and in all of its subcategories, at any depth, are included. Pick a parent or grandparent category to cover a whole program or campus.';
$string['categoryoverride'] = 'Category message';
$string['categoryoverride_help'] = 'Leave empty to use the site template. Courses in this category use it unless they have their own message.';
$string['channel'] = 'Channel';
$string['channel_email'] = 'Email';
$string['channel_none'] = 'None (activation only)';
$string['channel_push'] = 'Push';
$string['course_allstudents'] = 'All students ({$a})';
$string['course_notified'] = '{$a->notified} of {$a->total} students notified';
$string['course_show_all'] = 'All ({$a})';
$string['course_show_done'] = 'Notified ({$a})';
$string['course_show_none'] = 'No students in this list.';
$string['course_show_pending'] = 'Not yet notified ({$a})';
$string['course_tab_overview'] = 'Overview';
$string['course_tab_students'] = 'Students ({$a})';
$string['coursemessage'] = 'Message for students';
$string['coursemessage_help'] = 'A short note about this course, in plain text. Leave a blank line between paragraphs. It goes inside the email, which already shows the course name, its start date, a button to open the course and the instructor. Leave empty to use the category or site message. Placeholders such as {firstname} or {startdate} are replaced for each student.';
$string['coursemessage_placeholder'] = 'Hello {firstname},

Welcome to {coursename}! We start on {startdate}. Please open the course before then and read the first section.';
$string['courseoverride'] = 'Course subject';
$string['courseoverride_help'] = 'Leave empty to use the site subject. Placeholders such as {coursename} or {startdate} are replaced for each student.';
$string['coursestart'] = 'Course start date: {$a}';
$string['dash_allupcoming'] = 'All upcoming courses';
$string['dash_auto_done'] = 'Everyone notified';
$string['dash_auto_from'] = 'From {$a}';
$string['dash_auto_nostudents'] = 'No students';
$string['dash_auto_off'] = 'Automatic sending off';
$string['dash_auto_sending'] = 'Sending since {$a}';
$string['dash_automatic'] = 'Automatic';
$string['dash_chart'] = 'Notifications sent per day';
$string['dash_disabled'] = 'Plugin turned off';
$string['dash_enabled'] = 'Enabled';
$string['dash_last30'] = 'Last 30 days';
$string['dash_lastrun'] = 'Task last ran {$a}';
$string['dash_manage'] = 'Manage';
$string['dash_more'] = 'And {$a} more starting in the next 30 days.';
$string['dash_nextrun'] = 'next run {$a}';
$string['dash_norecent'] = 'Nothing sent yet.';
$string['dash_noupcoming'] = 'No courses start in the next 30 days.';
$string['dash_pending'] = '{$a->pending} of {$a->total}';
$string['dash_queued'] = 'Queued courses';
$string['dash_recent'] = 'Recent sends';
$string['dash_ruledetail'] = '{$a->days} days before · {$a->channels}';
$string['dash_runcounts'] = '{$a->students} students · {$a->emails} emails · {$a->push} push';
$string['dash_runfailed'] = '{$a} failed';
$string['dash_sendhour'] = 'Sends at {$a}';
$string['dash_settings'] = 'Settings';
$string['dash_students'] = 'Students notified';
$string['dash_sum_auto'] = 'Automatic on';
$string['dash_sum_manual'] = 'Automatic off';
$string['dash_sum_started'] = 'Already notified';
$string['dash_sum_total'] = 'Courses';
$string['dash_tonotify'] = 'To notify';
$string['dash_upcoming'] = 'Starting in the next 30 days';
$string['dash_viewall'] = 'View all';
$string['dashboard'] = 'Dashboard';
$string['daysbefore'] = 'Days before start';
$string['daysbefore_desc'] = 'Default number of days before the course start date to send the notification, 0 to 365. Each course can change it.';
$string['daysbefore_error'] = 'Enter a number from 0 to 365.';
$string['daysbefore_help'] = 'How many days before the course start date the automatic notification is sent. 0 = on the start day; if "Send at" is later than the course\'s start time, it goes out in the hour before the start.';
$string['defaultsheading'] = 'Defaults for courses';
$string['defaultsheading_desc'] = 'Used by courses with no settings of their own and no category schedule.';
$string['email_button'] = 'Open the course';
$string['email_footer'] = 'You are receiving this email because you are enrolled in {$a->course} at {$a->site}.';
$string['email_starts'] = 'Starts on {$a}';
$string['email_teachers'] = 'Instructor';
$string['emailbody'] = 'Email body';
$string['emailbody_default'] = '<p>Hello {firstname},</p>
<p>Welcome to <strong>{coursename}</strong>. The course starts on <strong>{startdate}</strong>, in {daysuntilstart} days.</p>
<p>Open the course before then to look around and get ready. See you there!</p>';
$string['emailpreview'] = 'Preview the email';
$string['emailpreview_intro'] = 'This is what students get, shown with {$a}\'s details. The email is shown only if Send email is on, the push message only if Send push notification is on.';
$string['emailbody_desc'] = 'The main message. It goes inside the email layout, which already shows the site name, the course name, its start date, a button to open the course, the instructor and a short footer. Courses can write their own simpler message on their Notify students page.';
$string['emailsubject'] = 'Email subject';
$string['emailsubject_default'] = '{coursename} starts on {startdate}';
$string['enabled'] = 'Enabled';
$string['enabled_desc'] = 'Turn the plugin off to hide it from courses and stop all automatic notifications.';
$string['enrol_button'] = 'Enrol students';
$string['enrol_desc_paste'] = 'Paste the email addresses of students who already have an account. You see who will be enrolled before anything happens. With Notify ticked they get the course-start notification right away by {$a}, unless they already had it.';
$string['enrol_desc_search'] = 'Search for students and enrol them with this course\'s manual enrolment. With Notify ticked they get the course-start notification right away by {$a}, with this course\'s message, unless they already had it. Students enrolled any other way are notified by the scheduled task or Send now, as before.';
$string['enrol_done'] = 'Students enrolled: {$a->enrolled}.';
$string['enrol_done_notified'] = 'Students enrolled: {$a->enrolled}. Emails sent: {$a->email}. Push notifications sent: {$a->push}. Already notified: {$a->skipped}. Failed: {$a->failed}.';
$string['enrol_mode_paste'] = 'Paste emails';
$string['enrol_mode_search'] = 'Search';
$string['enrol_notify'] = 'Notify';
$string['enrol_notify_label'] = 'Send them the course-start notification now ({$a})';
$string['enrol_submit'] = 'Enrol and notify';
$string['enrol_title'] = 'Enrol students and notify them';
$string['enrol_unavailable'] = 'You can\'t enrol students here: the course needs an enabled manual enrolment, and you need to be able to enrol users and assign a student role.';
$string['enrolroles'] = 'Roles that can enrol';
$string['enrolroles_desc'] = 'Only users with one of these roles in the course (or above it) get the Enrol students tab, and they also need the local/notifystudents:enrol and enrol/manual:enrol capabilities. Leave empty to rely on the capabilities alone. Site administrators always can.';
$string['failed'] = 'Failed';
$string['failedon'] = 'Failed: {$a}';
$string['filter_categoryid'] = 'Category';
$string['filter_channel'] = 'Channel';
$string['filter_courseid'] = 'Course';
$string['filter_from'] = 'From';
$string['filter_q'] = 'Student';
$string['filter_source'] = 'Source';
$string['filter_status'] = 'Result';
$string['filter_to'] = 'To';
$string['governed'] = '{$a->governed} use it; {$a->own} have their own settings';
$string['howheader'] = 'How';
$string['log'] = 'Sent notifications (last 50)';
$string['messageheader'] = 'Message';
$string['messageprovider:coursestart'] = 'Your course is about to start';
$string['nocourses'] = 'No courses match.';
$string['nolog'] = 'Nothing has been sent from this course yet.';
$string['norecipients'] = 'No students to notify. Check the student roles and that enrolments are not suspended or ended.';
$string['noschedules'] = 'No category schedules yet. Courses follow their own settings or the site defaults.';
$string['notified'] = 'Notified';
$string['notifiedcount'] = 'Already notified for this start date: {$a->notified} of {$a->count} students. They are skipped when sending again.';
$string['notifystudents:enrol'] = 'Enrol students from Notify students and notify them';
$string['notifystudents:manage'] = 'Notify students about the course start';
$string['notifystudents:send'] = 'Send the course-start notification now';
$string['notifystudents:view'] = 'Open Notify students in a course';
$string['notifystudents:viewreport'] = 'View the sent notifications dashboard';
$string['openreport'] = 'Open the sent notifications dashboard';
$string['pagetitle'] = 'Notify students: {$a}';
$string['paste_confirm'] = 'Enrol {$a} and notify';
$string['paste_confirm_nonotify'] = 'Enrol {$a}';
$string['paste_confirm_notifyonly'] = 'Notify the {$a} already enrolled';
$string['paste_emails'] = 'Email addresses';
$string['paste_emails_help'] = 'One per line, or separated by commas, semicolons or spaces. A list copied from an email\'s To field ("Name <email>") works too. Only existing accounts are used, matched by email; no accounts are created. Up to 100 at a time.';
$string['paste_group_accountsuspended'] = 'Account suspended ({$a})';
$string['paste_group_accountsuspended_desc'] = 'The account is suspended or cannot log in, so it is skipped.';
$string['paste_group_ambiguous'] = 'More than one account ({$a})';
$string['paste_group_ambiguous_desc'] = 'Several accounts use this email, so it is skipped. Enrol the right one with Search.';
$string['paste_group_duplicate'] = 'Pasted more than once ({$a})';
$string['paste_group_duplicate_desc'] = 'Counted once.';
$string['paste_group_enrolled'] = 'Already enrolled ({$a})';
$string['paste_group_enrolled_desc'] = 'Not enrolled again. With Notify ticked they get the notification if they have not had it yet.';
$string['paste_group_invalid'] = 'Not an email address ({$a})';
$string['paste_group_invalid_desc'] = 'Check the spelling and paste them again.';
$string['paste_group_notfound'] = 'No account found ({$a})';
$string['paste_group_notfound_desc'] = 'No account uses this email, so nothing is done for them. Copy the list from here.';
$string['paste_group_ready'] = 'Will be enrolled ({$a})';
$string['paste_group_ready_desc'] = 'They have an account and no enrolment in this course.';
$string['paste_group_suspended'] = 'Will be enrolled again ({$a})';
$string['paste_group_suspended_desc'] = 'Their enrolment here is suspended or has ended; they get an active manual enrolment.';
$string['paste_noemails'] = 'No email addresses found in the text.';
$string['paste_placeholder'] = 'ana.perez@example.com
luis.garcia@example.com';
$string['paste_preview'] = 'Preview';
$string['paste_previewintro'] = 'Nothing has changed yet. Check the list, then confirm. Role: {$a->role}.';
$string['paste_toomany'] = '{$a->count} email addresses; the most at a time is {$a->max}.';
$string['placeholders_desc'] = 'Placeholders: {firstname}, {lastname}, {fullname}, {email}, {coursename}, {courseshortname}, {courseurl}, {startdate}, {enddate}, {daysuntilstart}, {teachers}, {sitename}, {siteurl}.';
$string['pluginname'] = 'Notify students';
$string['preview'] = 'Preview courses';
$string['previewcourses'] = 'Courses ({$a})';
$string['privacy:metadata:cat'] = 'Notification schedules for course categories.';
$string['privacy:metadata:core_message'] = 'The push notification is sent through the Message API.';
$string['privacy:metadata:course'] = 'Each course\'s notification settings.';
$string['privacy:metadata:course:timemodified'] = 'When the settings were last changed.';
$string['privacy:metadata:course:usermodified'] = 'Who last changed the settings.';
$string['privacy:metadata:email'] = 'The notification is emailed to the student.';
$string['privacy:metadata:email:email'] = 'The student\'s email address.';
$string['privacy:metadata:email:fullname'] = 'The student\'s name, used in the message.';
$string['privacy:metadata:log'] = 'A record of each notification sent to a student.';
$string['privacy:metadata:log:activated'] = 'Whether the student\'s enrolment was made current.';
$string['privacy:metadata:log:actorid'] = 'Who sent it.';
$string['privacy:metadata:log:channel'] = 'Email or push.';
$string['privacy:metadata:log:courseid'] = 'The course.';
$string['privacy:metadata:log:email'] = 'The student\'s email address when the notice was sent.';
$string['privacy:metadata:log:startdate'] = 'The course start date the notice was about.';
$string['privacy:metadata:log:timecreated'] = 'When it was sent.';
$string['privacy:metadata:log:userid'] = 'The student.';
$string['pushbody'] = 'Push message';
$string['pushbody_default'] = '{coursename} starts on {startdate}. Open the course: {courseurl}';
$string['pushbody_desc'] = 'Short plain-text message for the web notification and the mobile app. The email subject is used as its title.';
$string['queue'] = 'Send to these courses';
$string['queued'] = 'Queued {$a} courses. They are sent on the next cron run.';
$string['recipients'] = 'Students to notify ({$a})';
$string['recipientsheading'] = 'Recipients';
$string['recipientstatus'] = 'Enrolment status';
$string['recipientstatus_desc'] = 'Which students are notified. "Not current" means enrolled, but the enrolment has not started yet or its enrolment method is disabled. Suspended and ended enrolments, and accounts that cannot log in, are never notified. With "Active only" and "Activate not-current enrolments" on, students whose enrolment is activated are notified too.';
$string['report'] = 'Sent notifications';
$string['report_desc'] = 'Every notification sent: one row per student and send, with its channels together.';
$string['resend'] = 'Resend';
$string['resend_help'] = 'Off: students already notified about a course\'s current start date, on that channel, are skipped, however it was sent (scheduled, Send now or by category). On: everyone is sent the notice again.';
$string['resend_label'] = 'Also send to students already notified';
$string['resetdone'] = 'This course now follows its category schedule or the site defaults.';
$string['resettodefaults'] = 'Reset to category or site settings';
$string['runbycategory'] = 'Run by category';
$string['runbycategory_desc'] = 'Notify the students of every course in a category and its subcategories. Each course uses its own message if it has one, otherwise the site template.';
$string['scheduleadd'] = 'Add category schedule';
$string['schedulecategory'] = 'Category';
$string['schedulecategory_help'] = 'Applies to courses in this category and all of its subcategories. If a subcategory has its own schedule, that one applies there instead. Courses with their own settings ignore category schedules.';
$string['scheduledelete_confirm'] = 'Delete the schedule for "{$a}"? Its courses will follow a parent category\'s schedule, or the site defaults.';
$string['scheduledeleted'] = 'Schedule deleted.';
$string['scheduleedit'] = 'Edit category schedule';
$string['scheduleheading'] = 'Schedule';
$string['scheduleheading_desc'] = 'The scheduled task "Send course start notifications" runs every hour and sends each course\'s notification on the first run at or after the hour below.';
$string['schedules'] = 'Category schedules';
$string['schedules_desc'] = 'Saved settings for every course in a category and its subcategories. The hourly task sends each course N days before its start date, at the site\'s "Send at" hour. A course\'s own settings win over its category, and the nearest category wins when several apply.';
$string['scope'] = 'Courses';
$string['scope_days'] = 'Starting within (days)';
$string['scope_upcoming'] = 'All courses that have not started';
$string['scope_window'] = 'Courses starting within N days';
$string['sendall'] = 'Send to all {$a} students again';
$string['sendbusy'] = 'Another send of this course is still running. Wait a moment and try again; students it reaches will not be sent to twice.';
$string['sendemail'] = 'Send email';
$string['sendhour'] = 'Send at';
$string['sendhour_desc'] = 'Hour of the day, in the server time zone, when automatic notifications go out. 00:00 = midnight.';
$string['sendnew'] = 'Send to the {$a} not yet notified';
$string['sendnow'] = 'Send now';
$string['sendnow_confirm'] = '{$a->count} students: {$a->new} not yet notified, {$a->notified} already notified for this start date.<br>Channels: {$a->channels}<br>Activate not-current enrolments: {$a->activate}';
$string['sendnow_saved'] = 'Your settings were saved.';
$string['sendpush'] = 'Send push notification';
$string['sendpush_desc'] = 'Web notification and mobile app push. Students can turn these off in their notification preferences.';
$string['sendpush_help'] = 'Sends a web notification (the bell) and, if the student uses the Moodle app, a mobile push notification.';
$string['sent'] = 'Sent';
$string['sentby'] = 'Sent by';
$string['sentsummary'] = 'Done: {$a->recipients} students, {$a->email} emails, {$a->push} push notifications, {$a->skipped} already notified (skipped), {$a->failed} failed, {$a->activated} activated.';
$string['settings'] = 'Settings';
$string['settingsfrom_category'] = 'Settings: from the category schedule for "{$a}".';
$string['settingsfrom_course'] = 'Settings: this course\'s own.';
$string['settingsfrom_site'] = 'Settings: site defaults.';
$string['source'] = 'Source';
$string['source_auto'] = 'Scheduled';
$string['source_category'] = 'By category';
$string['source_categorysettings'] = 'Category';
$string['source_course'] = 'Send now';
$string['source_coursesettings'] = 'Course';
$string['source_enrol'] = 'Enrolled here';
$string['source_sitesettings'] = 'Site defaults';
$string['status_active'] = 'Active';
$string['status_activeonly'] = 'Active only';
$string['status_both'] = 'Active and not current';
$string['status_notcurrent'] = 'Not current';
$string['status_notcurrentonly'] = 'Not current only';
$string['studentroles'] = 'Student roles';
$string['studentroles_desc'] = 'Users with one of these roles in the course are notified.';
$string['task_sendscheduled'] = 'Send course start notifications';
$string['templatesheading'] = 'Message templates';
$string['tonotify'] = 'To notify';
$string['total_activated'] = 'Activated';
$string['total_courses'] = 'Courses';
$string['total_emails'] = 'Emails sent';
$string['total_failed'] = 'Failed';
$string['total_push'] = 'Push sent';
$string['total_students'] = 'Students';
$string['upcoming_all'] = 'Every course not started yet';
$string['upcoming_count'] = 'Courses ({$a})';
$string['upcoming_days'] = 'Next {$a} days';
$string['upcoming_desc'] = 'Courses that have not started yet, soonest first, and whether and when their students will be notified.';
$string['upcoming_none'] = 'No courses match.';
$string['upcoming_window'] = 'Starting within';
$string['upcomingcourses'] = 'Upcoming courses';
$string['whenheader'] = 'When';
