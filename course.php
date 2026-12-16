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
 * Course page, only about this course: who is notified, Send now, enrol students (search or a
 * pasted list of emails) and notify them, the course's settings and its recent sends. Each of
 * these has its own capability (see access).
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_notifystudents\form\course_form;
use local_notifystudents\form\enrol_form;
use local_notifystudents\form\paste_form;
use local_notifystudents\local\access;
use local_notifystudents\local\course_config;
use local_notifystudents\local\enroller;
use local_notifystudents\local\notifier;
use local_notifystudents\local\ui;

require_once(__DIR__ . '/../../config.php');

$courseid = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$course = get_course($courseid);
require_login($course);
$context = context_course::instance($course->id);
access::require_use($context);
$canmanage = access::can('manage', $context);
$cansend = access::can('send', $context);

$url = new moodle_url('/local/notifystudents/course.php', ['id' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('pluginname', 'local_notifystudents') . ': ' . format_string($course->shortname));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$config = course_config::get($course->id, (int) $course->category);

// Send now, after confirming. resend=1 also sends to students already notified.
if ($action === 'send') {
    require_sesskey();
    access::require_use($context, 'send');
    $resend = optional_param('resend', 0, PARAM_BOOL);
    try {
        $counts = notifier::send_course($course, (bool) $config->sendemail, (bool) $config->sendpush,
            (bool) $config->activate, 'course', (int) $USER->id, $resend);
    } catch (moodle_exception $e) {
        if ($e->errorcode !== 'sendbusy') {
            throw $e;
        }
        redirect($url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    $type = $counts['failed'] ? \core\output\notification::NOTIFY_WARNING : \core\output\notification::NOTIFY_SUCCESS;
    redirect($url, get_string('sentsummary', 'local_notifystudents', (object) $counts), null, $type);
}

// Drop the course's own settings so it follows its category schedule or the site defaults.
if ($action === 'reset') {
    require_sesskey();
    access::require_use($context, 'manage');
    course_config::reset($course->id);
    redirect($url, get_string('resetdone', 'local_notifystudents'), null, \core\output\notification::NOTIFY_SUCCESS);
}

// Enrol and notify: needs the plugin's enrol permission, the course's first enabled manual
// enrolment, and the student roles the user may assign. Not offered when any is missing.
$manual = enrol_get_plugin('manual');
$enrolinstance = null;
$enrolroles = [];
if ($manual && access::can('enrol', $context) && has_capability('enrol/manual:enrol', $context)) {
    foreach (enrol_get_instances($course->id, true) as $instance) {
        if ($instance->enrol === 'manual' && $manual->allow_enrol($instance)) {
            $enrolinstance = $instance;
            break;
        }
    }
    $enrolroles = array_intersect_key(get_assignable_roles($context, ROLENAME_ALIAS),
        array_flip(access::role_ids('studentroles')));
}
$canenrol = $enrolinstance && $enrolroles;
$channelnames = [];
if ($config->sendemail) {
    $channelnames[] = get_string('channel_email', 'local_notifystudents');
}
if ($config->sendpush) {
    $channelnames[] = get_string('channel_push', 'local_notifystudents');
}
$channels = $channelnames ? implode(', ', $channelnames) : get_string('channel_none', 'local_notifystudents');

$recipients = notifier::get_recipients($course, null, (bool) $config->activate);
$notified = notifier::already_notified($course);
$isnew = function (int $userid) use ($config, $notified): bool {
    return ($config->sendemail && empty($notified[$userid]['email']))
        || ($config->sendpush && empty($notified[$userid]['push']));
};
$newcount = count(array_filter(array_keys($recipients), $isnew));

// Every view starts with the plugin heading, its buttons and the course-level tabs.
$top = function (string $active, string $actions = '') use ($url, $canenrol, $recipients, $OUTPUT): string {
    $tabs = [
        new tabobject('overview', $url, get_string('course_tab_overview', 'local_notifystudents')),
        new tabobject('students', new moodle_url($url, ['action' => 'students']),
            get_string('course_tab_students', 'local_notifystudents', count($recipients))),
    ];
    if ($canenrol) {
        $tabs[] = new tabobject('enrol', new moodle_url($url, ['action' => 'enrol']),
            get_string('enrol_button', 'local_notifystudents'));
    }
    return ui::bar($OUTPUT->heading(get_string('pluginname', 'local_notifystudents'), 2, 'h3 mb-0'), '', $actions) .
        $OUTPUT->tabtree($tabs, $active);
};
$sendbutton = $recipients && $cansend ? html_writer::link(new moodle_url($url, ['action' => 'confirm']),
    ui::icon('fa-solid fa-paper-plane') . get_string('sendnow', 'local_notifystudents'), ['class' => 'btn btn-primary']) : '';

// A list of students with their enrolment status and the channels they were notified on.
$studentlist = function (array $list) use ($notified): string {
    $items = '';
    foreach ($list as $uid => $recipient) {
        $badges = $recipient->current
            ? ui::badge(get_string('status_active', 'local_notifystudents'), 'success')
            : ui::badge(get_string('status_notcurrent', 'local_notifystudents'), 'warning');
        foreach (['email' => 'fa-solid fa-envelope', 'push' => 'fa-solid fa-bell'] as $channel => $icon) {
            if (!empty($notified[$uid][$channel])) {
                $badges .= ' ' . html_writer::span(ui::icon($icon) . get_string('channel_' . $channel, 'local_notifystudents'),
                    'badge rounded-pill ns-badge ns-tone-info', ['title' => get_string('notified', 'local_notifystudents')]);
            }
        }
        $items .= html_writer::div(
            html_writer::div(
                html_writer::div(fullname($recipient->user), 'fw-bold font-weight-bold') .
                html_writer::div(s($recipient->user->email), 'text-muted small text-break'),
                'me-2 mr-2'
            ) . html_writer::div($badges, 'text-end text-right ns-nowrap'),
            'list-group-item d-flex justify-content-between align-items-center'
        );
    }
    return html_writer::div($items, 'list-group list-group-flush');
};

if ($action === 'enrol') {
    if (!$canenrol) {
        throw new moodle_exception('enrol_unavailable', 'local_notifystudents', $url);
    }
    $mode = optional_param('mode', 'search', PARAM_ALPHA) === 'paste' ? 'paste' : 'search';
    $enrolurl = new moodle_url($url, ['action' => 'enrol', 'mode' => $mode]);
    $formdata = [
        'course' => $course,
        'instance' => $enrolinstance,
        'context' => $context,
        'roles' => $enrolroles,
        'defaultrole' => isset($enrolroles[$enrolinstance->roleid]) ? $enrolinstance->roleid : array_key_first($enrolroles),
        'channels' => $channels,
    ];

    // Enrol, then notify the students (only those with a student role get it), and go back.
    $finish = function (array $enrolids, array $notifyids, int $roleid, bool $notify) use ($course, $config,
            $enrolinstance, $channelnames, $url, $USER): void {
        enroller::enrol($enrolinstance, $enrolids, $roleid);
        $a = (object) ['enrolled' => count($enrolids)];
        if ($notify && $notifyids && $channelnames) {
            try {
                $counts = notifier::send_course($course, (bool) $config->sendemail, (bool) $config->sendpush, false, 'enrol',
                    (int) $USER->id, false, $notifyids);
            } catch (moodle_exception $e) {
                if ($e->errorcode !== 'sendbusy') {
                    throw $e;
                }
                // Enrolled, but not notified: say so, so they can be notified from the Overview.
                redirect($url, get_string('enrol_done', 'local_notifystudents', $a) . ' ' . $e->getMessage(), null,
                    \core\output\notification::NOTIFY_WARNING);
            }
            $message = get_string('enrol_done_notified', 'local_notifystudents', (object) ($counts + (array) $a));
            $type = $counts['failed'] ? \core\output\notification::NOTIFY_WARNING : \core\output\notification::NOTIFY_SUCCESS;
        } else {
            $message = get_string('enrol_done', 'local_notifystudents', $a);
            $type = \core\output\notification::NOTIFY_SUCCESS;
        }
        redirect($url, $message, null, $type);
    };

    $body = '';
    if ($mode === 'search') {
        $enrolform = new enrol_form($enrolurl, $formdata);
        if ($enrolform->is_cancelled()) {
            redirect($url);
        } else if ($data = $enrolform->get_data()) {
            [$insql, $inparams] = $DB->get_in_or_equal(array_map('intval', (array) $data->userlist), SQL_PARAMS_NAMED);
            $ids = $DB->get_fieldset_select('user', 'id', "id $insql AND deleted = 0 AND id <> :guest",
                $inparams + ['guest' => $CFG->siteguest]);
            $finish($ids, $ids, (int) $data->roleid, !empty($data->notify));
        }
        ob_start();
        $enrolform->display();
        $body = ob_get_clean();
    } else {
        $pasteform = new paste_form($enrolurl, $formdata);
        $groups = null;
        if ($pasteform->is_cancelled()) {
            redirect($url);
        } else if (optional_param('confirm', '', PARAM_RAW) !== '' && confirm_sesskey()) {
            // Confirmed on the preview: work the list out again, so nothing stale is enrolled.
            $text = required_param('emails', PARAM_RAW);
            $roleid = required_param('roleid', PARAM_INT);
            if (!isset($enrolroles[$roleid]) || count(enroller::parse($text)[0]) > enroller::MAX_EMAILS) {
                throw new moodle_exception('invalidrequest');
            }
            $groups = enroller::preview($course, $text);
            $ids = fn(string $group) => array_map(fn($entry) => (int) $entry->user->id, $groups[$group]);
            $enrolids = array_merge($ids('ready'), $ids('suspended'));
            $finish($enrolids, array_merge($enrolids, $ids('enrolled')), $roleid, optional_param('notify', 0, PARAM_BOOL));
        } else if ($data = $pasteform->get_data()) {
            $groups = enroller::preview($course, $data->emails);
        } else if (optional_param('back', '', PARAM_RAW) !== '') {
            $pasteform->set_data(['emails' => optional_param('emails', '', PARAM_RAW),
                'roleid' => optional_param('roleid', 0, PARAM_INT), 'notify' => optional_param('notify', 0, PARAM_BOOL)]);
        }

        if ($groups === null) {
            ob_start();
            $pasteform->display();
            $body = ob_get_clean();
        } else {
            // Preview: who is enrolled, who is only notified, and who is skipped and why.
            $tones = ['ready' => 'success', 'suspended' => 'info', 'enrolled' => 'neutral', 'notfound' => 'warning',
                'ambiguous' => 'warning', 'accountsuspended' => 'warning', 'invalid' => 'danger', 'duplicate' => 'neutral'];
            $items = '';
            foreach ($groups as $group => $entries) {
                if (!$entries) {
                    continue;
                }
                $names = [];
                foreach ($entries as $entry) {
                    $names[] = $entry->user && $group !== 'ambiguous'
                        ? html_writer::tag('strong', s(fullname($entry->user))) . ' ' .
                            html_writer::span(s($entry->email), 'text-muted')
                        : s($entry->email);
                }
                $list = in_array($group, ['notfound', 'invalid'], true)
                    ? html_writer::tag('textarea', s(implode("\n", array_column($entries, 'email'))), [
                        'class' => 'form-control mt-2', 'rows' => min(6, count($entries)), 'readonly' => 'readonly',
                        'aria-label' => get_string('paste_group_' . $group, 'local_notifystudents', count($entries))])
                    : html_writer::alist($names, ['class' => 'list-unstyled small mb-0 mt-2 ns-columns']);
                $items .= html_writer::div(
                    html_writer::div(ui::badge(get_string('paste_group_' . $group, 'local_notifystudents', count($entries)),
                        $tones[$group])) .
                    html_writer::div(get_string('paste_group_' . $group . '_desc', 'local_notifystudents'),
                        'text-muted small mt-1') . $list,
                    'list-group-item');
            }
            $toenrol = count($groups['ready']) + count($groups['suspended']);
            $notify = !empty($data->notify) && $channelnames;
            if ($toenrol) {
                $label = get_string($notify ? 'paste_confirm' : 'paste_confirm_nonotify', 'local_notifystudents', $toenrol);
            } else if ($notify && $groups['enrolled']) {
                $label = get_string('paste_confirm_notifyonly', 'local_notifystudents', count($groups['enrolled']));
            } else {
                $label = '';
            }
            $hidden = '';
            foreach (['sesskey' => sesskey(), 'emails' => $data->emails, 'roleid' => (int) $data->roleid,
                    'notify' => $notify ? 1 : 0] as $name => $value) {
                $hidden .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
            }
            $buttons = ($label ? html_writer::tag('button', $label, ['type' => 'submit', 'name' => 'confirm', 'value' => 1,
                    'class' => 'btn btn-primary']) : '') .
                html_writer::tag('button', get_string('back'), ['type' => 'submit', 'name' => 'back', 'value' => 1,
                    'class' => 'btn btn-secondary']);
            $body = html_writer::tag('p', get_string('paste_previewintro', 'local_notifystudents',
                    (object) ['role' => $enrolroles[$data->roleid]]), ['class' => 'mb-3']) .
                html_writer::div($items, 'list-group mb-3') .
                html_writer::tag('form', $hidden . html_writer::div($buttons, 'd-flex flex-wrap ns-buttons'),
                    ['method' => 'post', 'action' => $enrolurl->out(false)]);
        }
    }

    $PAGE->set_url($enrolurl);
    echo $OUTPUT->header();
    echo $top('enrol');
    $modes = '';
    foreach (['search' => 'fa-solid fa-magnifying-glass', 'paste' => 'fa-solid fa-paste'] as $key => $icon) {
        $modes .= html_writer::link(new moodle_url($url, ['action' => 'enrol', 'mode' => $key]),
            ui::icon($icon) . get_string('enrol_mode_' . $key, 'local_notifystudents'),
            ['class' => 'btn btn-sm ' . ($mode === $key ? 'btn-primary' : 'btn-outline-secondary'),
                'aria-current' => $mode === $key ? 'true' : 'false']);
    }
    echo ui::card(get_string('enrol_title', 'local_notifystudents'),
        html_writer::tag('p', get_string('enrol_desc_' . $mode, 'local_notifystudents', $channels), ['class' => 'text-muted']) .
        $body, html_writer::div($modes, 'd-flex flex-wrap ns-buttons'));
    echo ui::footer();
    echo $OUTPUT->footer();
    exit;
}

// All students, filtered by whether they still need the notification, 50 to a page.
if ($action === 'students') {
    $show = optional_param('show', '', PARAM_ALPHA);
    $page = optional_param('page', 0, PARAM_INT);
    $perpage = 50;
    $pending = array_filter($recipients, fn($r, $uid) => $isnew($uid), ARRAY_FILTER_USE_BOTH);
    $done = array_diff_key($recipients, $pending);
    $list = $show === 'pending' ? $pending : ($show === 'done' ? $done : $recipients);
    $studentsurl = new moodle_url($url, ['action' => 'students']);
    $PAGE->set_url(new moodle_url($studentsurl, array_filter(['show' => $show, 'page' => $page])));
    echo $OUTPUT->header();
    echo $top('students', $sendbutton);
    $filters = '';
    foreach (['' => count($recipients), 'pending' => count($pending), 'done' => count($done)] as $key => $count) {
        $filters .= html_writer::link(new moodle_url($studentsurl, $key ? ['show' => $key] : []),
            get_string('course_show_' . ($key ?: 'all'), 'local_notifystudents', $count),
            ['class' => 'btn btn-sm ' . ($show === $key ? 'btn-primary' : 'btn-outline-secondary'),
                'aria-current' => $show === $key ? 'true' : 'false']);
    }
    $body = $list ? $studentlist(array_slice($list, $page * $perpage, $perpage, true))
        : ui::empty(get_string($recipients ? 'course_show_none' : 'norecipients', 'local_notifystudents'));
    echo ui::card(get_string('recipients', 'local_notifystudents', count($list)), $body,
        html_writer::div($filters, 'd-flex flex-wrap ns-buttons'), (bool) $list);
    echo $OUTPUT->paging_bar(count($list), $page, $perpage, new moodle_url($studentsurl, $show ? ['show' => $show] : []));
    echo ui::footer();
    echo $OUTPUT->footer();
    exit;
}

// The email and push message as a student gets them, with the first student's details (or the
// viewer's, when there are no students yet).
if ($action === 'preview') {
    $sample = $recipients ? reset($recipients)->user : $USER;
    $message = notifier::compose($course, $sample, $config, notifier::teacher_names($course));
    echo $OUTPUT->header();
    echo $top('overview', html_writer::link($url, get_string('back'), ['class' => 'btn btn-secondary']));
    $intro = html_writer::tag('p', get_string('emailpreview_intro', 'local_notifystudents', s(fullname($sample))),
        ['class' => 'text-muted']);
    $meta = html_writer::tag('dl',
        html_writer::tag('dt', get_string('emailsubject', 'local_notifystudents'), ['class' => 'col-sm-2']) .
        html_writer::tag('dd', s($message->subject), ['class' => 'col-sm-10']) .
        html_writer::tag('dt', get_string('pushbody', 'local_notifystudents'), ['class' => 'col-sm-2']) .
        html_writer::tag('dd', s($message->push), ['class' => 'col-sm-10']),
        ['class' => 'row mb-3']);
    $frame = html_writer::tag('iframe', '', ['srcdoc' => $message->html, 'class' => 'ns-emailpreview',
        'title' => get_string('emailpreview', 'local_notifystudents'), 'sandbox' => '']);
    echo ui::card(get_string('emailpreview', 'local_notifystudents'), $intro . $meta . $frame);
    echo ui::footer();
    echo $OUTPUT->footer();
    exit;
}

if ($action === 'confirm') {
    access::require_use($context, 'send');
    echo $OUTPUT->header();
    $a = (object) [
        'count' => count($recipients),
        'new' => $newcount,
        'notified' => count($recipients) - $newcount,
        'channels' => $channels,
        'activate' => $config->activate ? get_string('yes') : get_string('no'),
    ];
    $sendurl = new moodle_url($url, ['action' => 'send', 'sesskey' => sesskey()]);
    $buttons = '';
    if ($newcount) {
        $buttons .= $OUTPUT->single_button($sendurl, get_string('sendnew', 'local_notifystudents', $newcount), 'post',
            ['type' => single_button::BUTTON_PRIMARY]);
    }
    if ($a->notified) {
        $buttons .= $OUTPUT->single_button(new moodle_url($sendurl, ['resend' => 1]),
            get_string('sendall', 'local_notifystudents', count($recipients)), 'post',
            $newcount ? [] : ['type' => single_button::BUTTON_PRIMARY]);
    }
    $buttons .= $OUTPUT->single_button($url, get_string('cancel'), 'get');
    echo $top('overview');
    $saved = optional_param('saved', 0, PARAM_BOOL)
        ? html_writer::tag('p', get_string('sendnow_saved', 'local_notifystudents'), ['class' => 'text-muted']) : '';
    echo ui::card(get_string('sendnow', 'local_notifystudents'),
        html_writer::tag('p', get_string('sendnow_confirm', 'local_notifystudents', $a)) . $saved .
        html_writer::div($buttons, 'd-flex flex-wrap ns-buttons'));
    echo ui::footer();
    echo $OUTPUT->footer();
    exit;
}

$form = new course_form($url, ['readonly' => !$canmanage, 'cansend' => $cansend,
    'previewurl' => new moodle_url($url, ['action' => 'preview'])]);
$form->set_data([
    'id' => $course->id,
    'autosend' => $config->autosend,
    'daysbefore' => $config->daysbefore,
    'sendemail' => $config->sendemail,
    'sendpush' => $config->sendpush,
    'activate' => $config->activate,
    'subject' => $config->courserow->subject ?? '',
    'message' => notifier::html_to_plain((string) ($config->courserow->body ?? '')),
]);

if ($form->is_cancelled()) {
    redirect(new moodle_url('/course/view.php', ['id' => $course->id]));
} else if ($canmanage && ($data = $form->get_data())) {
    $fields = [
        'autosend' => (int) $data->autosend,
        'daysbefore' => (int) $data->daysbefore,
        'sendemail' => (int) $data->sendemail,
        'sendpush' => (int) $data->sendpush,
        'activate' => (int) $data->activate,
        'subject' => trim($data->subject),
        'body' => notifier::text_to_html((string) $data->message),
    ];
    // A message saved before 0.2.0 may be HTML (links, bold) that the plain-text box cannot hold:
    // keep it as it is unless its text was changed.
    $oldbody = (string) ($config->courserow->body ?? '');
    if ($oldbody !== '' && trim(str_replace("\r", '', (string) $data->message)) === notifier::html_to_plain($oldbody)) {
        $fields['body'] = $oldbody;
    }
    // Saving what the course already inherits would only tie it to today's category or site
    // settings, so later changes there would stop reaching it: leave it without a row.
    if ($config->courserow || !course_config::same_as_inherited(course_config::inherited($course->id,
            (int) $course->category), $fields)) {
        course_config::save($course->id, $fields);
    }
    if (!empty($data->sendnow) && $cansend) {
        redirect(new moodle_url($url, ['action' => 'confirm', 'saved' => 1]));
    }
    redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();

// Where the settings come from, and when the automatic notification goes out.
$now = time();
$format = get_string('strftimedatetime', 'langconfig');
$start = (int) $course->startdate;
if ($config->source === 'course') {
    $source = get_string('settingsfrom_course', 'local_notifystudents') . ($canmanage ? ' ' . html_writer::link(
        new moodle_url($url, ['action' => 'reset', 'sesskey' => sesskey()]),
        get_string('resettodefaults', 'local_notifystudents')
    ) : '');
} else if ($config->source === 'category') {
    $categoryname = core_course_category::get($config->rule->categoryid, IGNORE_MISSING, true);
    $source = get_string('settingsfrom_category', 'local_notifystudents',
        $categoryname ? $categoryname->get_formatted_name() : $config->rule->categoryid);
} else {
    $source = get_string('settingsfrom_site', 'local_notifystudents');
}
$due = $start ? course_config::due_time($start, (int) $config->daysbefore) : 0;
if (!$config->autosend) {
    $status = get_string('autostatus_off', 'local_notifystudents');
} else if (!$start || $start <= $now) {
    $status = get_string('autostatus_started', 'local_notifystudents');
} else {
    $status = get_string('autostatus_due', 'local_notifystudents', userdate(max($now, $due), $format));
}

$sep = ' <span class="ns-sep" aria-hidden="true">·</span> ';
$summary = $recipients ? get_string('course_notified', 'local_notifystudents', (object) [
    'notified' => count($recipients) - $newcount, 'total' => count($recipients)]) : '';
$summary = $summary ? ui::badge($summary, $newcount ? 'info' : 'success') . $sep : '';
echo $top('overview', $sendbutton);
echo html_writer::tag('p', $summary . $status . $sep . $source, ['class' => 'text-muted mb-4 ns-description']);

// The students, and the settings next to them.
ob_start();
$form->display();
$formhtml = ob_get_clean();

// Only the first few here; the Students tab has them all.
$overviewcount = 5;
$studentshtml = $recipients ? $studentlist(array_slice($recipients, 0, $overviewcount, true))
    : ui::empty(get_string('norecipients', 'local_notifystudents'));
$alllink = count($recipients) > $overviewcount ? ui::cardlink(new moodle_url($url, ['action' => 'students']),
    get_string('course_allstudents', 'local_notifystudents', count($recipients))) : '';

echo html_writer::div(
    html_writer::div(ui::card(get_string('recipients', 'local_notifystudents', count($recipients)), $studentshtml, $alllink,
        (bool) $recipients), 'col-xl-5') .
    html_writer::div(ui::card(get_string('settings', 'local_notifystudents'), $formhtml), 'col-xl-7'),
    'row'
);

// Recent sends: one row per student and send, with its channels together ("Email, Push").
$rows = $DB->get_records('local_notifystudents_log', ['courseid' => $course->id], 'timecreated DESC, id DESC', '*', 0, 200);
$logs = [];
foreach ($rows as $row) {
    $key = implode('-', [$row->userid, $row->timecreated, $row->source, $row->actorid, $row->startdate]);
    if (!isset($logs[$key])) {
        if (count($logs) === 50) {
            continue;
        }
        $logs[$key] = (object) ['userid' => $row->userid, 'email' => $row->email, 'timecreated' => $row->timecreated,
            'source' => $row->source, 'actorid' => $row->actorid, 'activated' => 0, 'channels' => [], 'failed' => [],
            'sent' => 0];
        // Fixed order, so it always reads "Email, Push".
        $logs[$key]->channels = ['email' => null, 'push' => null];
    }
    $log = $logs[$key];
    $log->activated = $log->activated || $row->activated;
    if ($row->channel !== 'none') {
        $name = get_string('channel_' . $row->channel, 'local_notifystudents');
        $log->channels[$row->channel] = $name;
        if ($row->success) {
            $log->sent++;
        } else {
            $log->failed[$row->channel] = $name;
        }
    }
}
$reportlink = has_capability('local/notifystudents:viewreport', context_system::instance())
    ? ui::cardlink(new moodle_url('/local/notifystudents/report.php', ['courseid' => $course->id]),
        get_string('dash_viewall', 'local_notifystudents'))
    : '';
if (!$logs) {
    $loghtml = ui::empty(get_string('nolog', 'local_notifystudents'));
} else {
    $userids = array_unique(array_merge(array_column($logs, 'userid'), array_column($logs, 'actorid')));
    $users = $DB->get_records_list('user', 'id', $userids);
    $table = new html_table();
    $table->head = [
        get_string('time'), get_string('user'), get_string('email'), get_string('channel', 'local_notifystudents'),
        get_string('source', 'local_notifystudents'), get_string('status'), get_string('sentby', 'local_notifystudents'),
    ];
    $table->attributes['class'] = 'table table-hover mb-0 ns-table';
    foreach ($logs as $log) {
        $result = '';
        if (!$log->failed || $log->sent) {
            $result .= ui::badge(get_string('sent', 'local_notifystudents'), 'success') . ' ';
        }
        if ($log->failed) {
            $result .= ui::badge(get_string('failedon', 'local_notifystudents', implode(', ', $log->failed)), 'danger') . ' ';
        }
        if ($log->activated) {
            $result .= ui::badge(get_string('activated', 'local_notifystudents'), 'info');
        }
        $table->data[] = [
            userdate($log->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
            isset($users[$log->userid]) ? fullname($users[$log->userid]) : $log->userid,
            s($log->email),
            array_filter($log->channels) ? implode(', ', array_filter($log->channels))
                : get_string('channel_none', 'local_notifystudents'),
            get_string('source_' . $log->source, 'local_notifystudents'),
            trim($result),
            $log->actorid && isset($users[$log->actorid]) ? fullname($users[$log->actorid])
                : get_string('source_auto', 'local_notifystudents'),
        ];
    }
    $loghtml = html_writer::div(html_writer::table($table), 'table-responsive');
}
echo ui::card(get_string('log', 'local_notifystudents'), $loghtml, $reportlink, (bool) $logs);

echo ui::footer();
echo $OUTPUT->footer();
