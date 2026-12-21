<?php
require('../../../config.php');

use local_deptdashboard\local\dashboard;

require_login();
if (!dashboard::can_access_dashboard()) {
    throw new moodle_exception('nopermissions', 'error', '', 'view department activity');
}
$categoryid = required_param('categoryid', PARAM_INT);
$departmentonly = optional_param('departmentonly', 0, PARAM_BOOL);
$yearid = required_param('yearid', PARAM_INT);
$semesterid = optional_param('semesterid', 0, PARAM_INT);
$cohortkey = optional_param('cohortkey', '', PARAM_ALPHANUMEXT);
$type = optional_param('type', '', PARAM_ALPHA);
$page = max(0, optional_param('page', 0, PARAM_INT));
if (!in_array($type, ['teacher', 'student'], true)) {
    throw new moodle_exception('invalidparameter');
}

$categories = dashboard::department_categories();
if ($categoryid === 0 && dashboard::can_view_all()) {
    $category = (object)['id' => 0, 'name' => get_string('allinstitution', 'local_deptdashboard')];
} else if (isset($categories[$categoryid])) {
    $category = $categories[$categoryid];
} else {
    throw new moodle_exception('nopermissions', 'error', '', 'view department activity');
}
$catalog = dashboard::filter_catalog();
$cohorts = $catalog[$categoryid]['cohorts'][$yearid] ?? [];
if ($cohortkey !== '' && !isset($cohorts[$cohortkey])) {
    throw new moodle_exception('invalidparameter');
}
$rows = dashboard::activity_export_rows($categoryid, $yearid, $semesterid, $type, $cohortkey);
$perpage = 100;
$totalrows = count($rows);
$totalpages = max(1, (int)ceil($totalrows / $perpage));
$page = min($page, $totalpages - 1);
$visible = array_slice($rows, $page * $perpage, $perpage);

$context = $categoryid ? context_coursecat::instance($categoryid) : context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/deptdashboard/activity.php', [
    'categoryid' => $categoryid, 'yearid' => $yearid, 'semesterid' => $semesterid, 'cohortkey' => $cohortkey,
    'departmentonly' => $departmentonly,
    'type' => $type, 'page' => $page,
]));
$title = get_string($type === 'teacher' ? 'teacheractivity' : 'studentactivity', 'local_deptdashboard');
$PAGE->set_title($title);
$PAGE->set_heading($title);
$PAGE->set_pagelayout('standard');
$PAGE->requires->css(new moodle_url('/local/deptdashboard/styles.css'));

echo $OUTPUT->header();
echo $OUTPUT->heading(format_string($category->name) . ' — ' . $title);
echo html_writer::link(new moodle_url('/local/deptdashboard/index.php', [
    'categoryid' => $categoryid, 'yearid' => $yearid, 'semesterid' => $semesterid, 'cohortkey' => $cohortkey,
    'departmentonly' => $departmentonly,
]), get_string('backtodashboard', 'local_deptdashboard'), ['class' => 'btn btn-secondary']);
echo ' ';
echo html_writer::link(new moodle_url('/local/deptdashboard/export.php', [
    'categoryid' => $categoryid, 'yearid' => $yearid, 'semesterid' => $semesterid,
    'cohortkey' => $cohortkey, 'type' => $type,
]), get_string($type === 'teacher' ? 'exportteachers' : 'exportstudents', 'local_deptdashboard'),
    ['class' => 'btn btn-primary']);

if (!$totalrows) {
    echo $OUTPUT->notification(get_string('noactivityusers', 'local_deptdashboard'), 'info');
} else {
    $range = (object)[
        'from' => ($page * $perpage) + 1,
        'to' => min(($page + 1) * $perpage, $totalrows),
        'total' => $totalrows,
    ];
    echo $OUTPUT->notification(get_string('showingactivityusers', 'local_deptdashboard', $range), 'info');
    $table = new html_table();
    $table->attributes['class'] = 'generaltable local-deptdashboard-table';
    $table->head = [get_string('fullname_label', 'local_deptdashboard'),
        get_string('username_label', 'local_deptdashboard'), get_string('email_label', 'local_deptdashboard')];
    if ($type === 'teacher') {
        $table->head[] = get_string('department_label', 'local_deptdashboard');
    }
    $table->head = array_merge($table->head, [
        get_string('activitycount', 'local_deptdashboard'),
        get_string('activitycourses', 'local_deptdashboard'),
        get_string('activitycourselist', 'local_deptdashboard'),
        get_string('firstactivity', 'local_deptdashboard'),
        get_string('lastactivity', 'local_deptdashboard'),
    ]);
    $dateformat = get_string('strftimedatetime', 'langconfig');
    foreach ($visible as $row) {
        $values = [
            format_string($row['fullname']),
            s($row['username']),
            s($row['email']),
        ];
        if ($type === 'teacher') {
            $values[] = s($row['department']);
        }
        $values = array_merge($values, [
            (string)$row['activitycount'],
            (string)$row['coursecount'],
            s($row['courses']),
            userdate($row['firstactivity'], $dateformat),
            userdate($row['lastactivity'], $dateformat),
        ]);
        $table->data[] = $values;
    }
    echo html_writer::table($table);
    if ($totalpages > 1) {
        echo html_writer::start_div('local-deptdashboard-pagination');
        if ($page > 0) {
            echo html_writer::link(new moodle_url('/local/deptdashboard/activity.php', [
                'categoryid' => $categoryid, 'yearid' => $yearid, 'semesterid' => $semesterid,
                'cohortkey' => $cohortkey,
                'type' => $type, 'page' => $page - 1,
            ]), get_string('previouspage', 'local_deptdashboard'), ['class' => 'btn btn-secondary']);
        }
        echo html_writer::tag('span', get_string('pageof', 'local_deptdashboard', (object)[
            'page' => $page + 1, 'total' => $totalpages,
        ]), ['class' => 'local-deptdashboard-pagecount']);
        if ($page + 1 < $totalpages) {
            echo html_writer::link(new moodle_url('/local/deptdashboard/activity.php', [
                'categoryid' => $categoryid, 'yearid' => $yearid, 'semesterid' => $semesterid,
                'cohortkey' => $cohortkey,
                'type' => $type, 'page' => $page + 1,
            ]), get_string('nextpage', 'local_deptdashboard'), ['class' => 'btn btn-secondary']);
        }
        echo html_writer::end_div();
    }
}
echo $OUTPUT->footer();
