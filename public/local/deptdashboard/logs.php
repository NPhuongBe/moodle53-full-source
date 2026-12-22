<?php
// This file is part of Moodle - https://moodle.org/

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_deptdashboard\local\activity_log;

require_login(null, false);
$admin = activity_log::is_admin();
if (!$admin && !activity_log::teaching_courses()) {
    require_capability('moodle/site:config', context_system::instance());
}
$url = new moodle_url('/local/deptdashboard/logs.php');
$title = get_string('activitylog', 'local_deptdashboard');
if ($admin) {
    admin_externalpage_setup('local_deptdashboard_activitylog');
} else {
    $PAGE->set_context(context_system::instance());
    $PAGE->set_url($url);
    $PAGE->set_pagelayout('report');
    $PAGE->set_title($title);
    $PAGE->set_heading($title);
}
$PAGE->set_cacheable(false);

$timezone = core_date::get_user_timezone_object();
$now = new DateTimeImmutable('now', $timezone);
$currentyear = (int) $now->format('Y');
$first = (int) $DB->get_field_sql('SELECT MIN(timecreated) FROM {logstore_standard_log}');
$firstyear = $first > 0 ? (int) (new DateTimeImmutable('@' . $first))->setTimezone($timezone)->format('Y') : $currentyear;
$year = max(min($firstyear, $currentyear), min($currentyear, optional_param('year', $currentyear, PARAM_INT)));
$query = core_text::substr(trim(optional_param('account', '', PARAM_TEXT)), 0, 254);
$kind = optional_param('kind', '', PARAM_ALPHA);
$courseid = max(0, optional_param('courseid', 0, PARAM_INT));
$cmid = max(0, optional_param('cmid', 0, PARAM_INT));
$datefrom = optional_param('datefrom', '', PARAM_TEXT);
$dateto = optional_param('dateto', '', PARAM_TEXT);
$url->params(['year' => $year, 'account' => $query, 'kind' => $kind, 'courseid' => $courseid, 'cmid' => $cmid,
    'datefrom' => $datefrom, 'dateto' => $dateto]);
$noteid = optional_param('note', 0, PARAM_INT);
$data = ['url' => $url->out(false), 'account' => $query, 'admin' => $admin, 'title' => $title,
    'courseid' => $courseid ?: '', 'cmid' => $cmid ?: '', 'datefrom' => $datefrom, 'dateto' => $dateto,
    'recordsurl' => $admin ? (new moodle_url('/local/deptdashboard/records.php', ['courseid' => $courseid]))->out(false) : ''];

if ($noteid) {
    require_capability('moodle/site:config', context_system::instance());
    $event = $DB->get_record('logstore_standard_log', ['id' => $noteid], 'id,eventname,action,target,timecreated', MUST_EXIST);
    if (data_submitted()) {
        require_sesskey();
        $action = required_param('action', PARAM_ALPHA);
        $body = trim(optional_param('body', '', PARAM_RAW));
        $delete = $action === 'delete' && optional_param('confirmdelete', 0, PARAM_BOOL);
        if ($delete || ($action === 'save' && $body !== '' && core_text::strlen($body) <= 2000)) {
            $lock = \core\lock\lock_config::get_lock_factory('local_deptdashboard')->get_lock('lognote_' . $noteid, 5);
            if (!$lock) {
                throw new moodle_exception('activitylognoteerror', 'local_deptdashboard');
            }
            try {
                $existing = $DB->get_record('local_deptdash_lognote', ['logid' => $noteid]);
                if ($delete) {
                    $DB->delete_records('local_deptdash_lognote', ['logid' => $noteid]);
                } else if ($existing) {
                    $DB->update_record('local_deptdash_lognote', (object) ['id' => $existing->id, 'body' => $body,
                        'editorid' => $USER->id, 'timemodified' => time()]);
                } else {
                    $DB->insert_record('local_deptdash_lognote', (object) ['logid' => $noteid, 'body' => $body,
                        'editorid' => $USER->id, 'timecreated' => time(), 'timemodified' => time()]);
                }
            } finally {
                $lock->release();
            }
            redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
        }
        $data['error'] = get_string('activitylognoteerror', 'local_deptdashboard');
    }
    $note = $DB->get_record('local_deptdash_lognote', ['logid' => $event->id]);
    $data += ['note' => true, 'notebody' => $body ?? ($note->body ?? ''), 'hasnote' => (bool) $note,
        'eventlabel' => activity_log::event_label($event), 'eventtime' => userdate($event->timecreated),
        'sesskey' => sesskey(), 'noteurl' => (new moodle_url($url, ['note' => $event->id]))->out(false)];
} else {
    $startyear = $now->setDate($year, 1, 1)->setTime(0, 0);
    $endyear = $startyear->modify('+1 year');
    $parsedate = static function (string $value) use ($timezone): ?DateTimeImmutable {
        if (!preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value)) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $timezone);
        return $date && $date->format('Y-m-d') === $value ? $date : null;
    };
    $start = $datefrom === '' ? $startyear : $parsedate($datefrom);
    $enddate = $dateto === '' ? $endyear : $parsedate($dateto)?->modify('+1 day');
    $invalid = !$start || !$enddate || $start < $startyear || $enddate > $endyear || $start >= $enddate;
    $data['filtererror'] = $invalid ? get_string('activitylogdateinvalid', 'local_deptdashboard') : '';
    [$fromsql, $params] = activity_log::query($invalid ? 0 : $start->getTimestamp(),
        $invalid ? 0 : $enddate->getTimestamp(), $query, $kind, $courseid, $cmid);
    $size = activity_log::PAGE_SIZE;
    $page = max(0, optional_param('page', 0, PARAM_INT));
    $sql = "SELECT l.id, l.eventname, l.action, l.target, l.component, l.timecreated,
        l.origin, l.courseid, l.contextlevel, l.contextinstanceid, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename,
        u.alternatename, u.idnumber, u.email, c.fullname AS coursename $fromsql
        ORDER BY l.timecreated DESC, l.id DESC";
    if (optional_param('export', false, PARAM_BOOL)) {
        require_capability('moodle/site:config', context_system::instance());
        require_sesskey();
        $rows = $invalid ? [] : $DB->get_records_sql($sql, $params, 0, activity_log::EXPORT_LIMIT + 1);
        if ($invalid || count($rows) > activity_log::EXPORT_LIMIT) {
            $data['filtererror'] = get_string($invalid ? 'activitylogdateinvalid' : 'activitylogexportlimit', 'local_deptdashboard');
        } else {
            require_once($CFG->libdir . '/csvlib.class.php');
            $writer = new csv_export_writer('semicolon', '"', 'text/csv; charset=utf-8', true);
            $writer->set_filename('lms-activity-' . $year);
            $writer->add_data(['log_id', 'datetime', 'user_fullname', 'user_idnumber', 'email', 'course_id', 'course',
                'course_module_id', 'event', 'event_code', 'component', 'origin']);
            foreach ($rows as $event) {
                $writer->add_data(array_map([activity_log::class, 'csv_cell'], [
                    (string) $event->id, (new DateTimeImmutable('@' . $event->timecreated))->setTimezone($timezone)->format(DATE_ATOM),
                    fullname($event), (string) $event->idnumber, (string) $event->email, (string) $event->courseid,
                    (string) $event->coursename, (int) $event->contextlevel === CONTEXT_MODULE ? (string) $event->contextinstanceid : '',
                    activity_log::event_label($event), $event->eventname, $event->component, (string) $event->origin,
                ]));
            }
            $writer->download_file();
            exit;
        }
    }
    $records = $invalid ? [] : $DB->get_records_sql($sql, $params, $page * $size, $size + 1);
    $hasnext = count($records) > $size;
    $records = array_slice($records, 0, $size, true);
    $notes = $admin && $records ? $DB->get_records_list('local_deptdash_lognote', 'logid', array_keys($records), '', 'logid,body') : [];
    $data['years'] = array_map(static fn(int $value): array => ['value' => $value, 'selected' => $value === $year],
        range($currentyear, max(1970, min($firstyear, $currentyear))));
    $data['kinds'] = array_map(static fn(string $value): array => ['value' => $value, 'selected' => $kind === $value,
        'label' => get_string('activitylogkind' . ($value ?: 'all'), 'local_deptdashboard')], ['', ...activity_log::event_filters()]);
    $data['exportsesskey'] = $admin ? sesskey() : '';
    $data['total'] = get_string('activitylogcount', 'local_deptdashboard', ['count' => count($records), 'page' => $page + 1]);
    $data['rows'] = [];
    foreach ($records as $event) {
        $data['rows'][] = [
            'time' => userdate($event->timecreated, get_string('strftimedatetimeshortaccurate', 'langconfig')),
            'logid' => $event->id,
            'name' => fullname($event),
            'accountid' => $event->idnumber,
            'email' => $admin ? $event->email : '',
            'event' => activity_log::event_label($event),
            'course' => (int) $event->courseid !== SITEID ? $event->coursename : '',
            'external' => activity_log::external_tool($event),
            'note' => $notes[$event->id]->body ?? '',
            'noteurl' => $admin ? (new moodle_url($url, ['note' => $event->id]))->out(false) : '',
        ];
    }
    if ($query !== '' && $records && $page === 0 && $kind === '' && !$cmid) {
        $summary = activity_log::summary($fromsql, $params);
        $data['summary'] = ['online' => format_time($summary['online']), 'external' => $summary['external'],
            'truncated' => $summary['truncated'], 'hascourses' => !empty($summary['courses']),
            'courses' => array_map(static fn(array $course): array =>
                ['name' => $course['name'], 'time' => format_time($course['seconds'])], $summary['courses'])];
    }
    $data['haspages'] = $page > 0 || $hasnext;
    $data['prev'] = $page > 0 ? (new moodle_url($url, ['page' => $page - 1]))->out(false) : '';
    $data['next'] = $hasnext ? (new moodle_url($url, ['page' => $page + 1]))->out(false) : '';
    $data['reset'] = (new moodle_url('/local/deptdashboard/logs.php'))->out(false);
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_deptdashboard/activity_log', $data);
echo $OUTPUT->footer();
