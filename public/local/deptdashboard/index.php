<?php
require('../../../config.php');

use local_deptdashboard\local\dashboard;

require_login();
if (!dashboard::can_access_dashboard()) {
    throw new moodle_exception('nopermissions', 'error', '', 'view department dashboard');
}
$categories = dashboard::department_categories();
if (!$categories) {
    throw new moodle_exception('nocategories', 'local_deptdashboard');
}
$categoryid = optional_param('categoryid', 0, PARAM_INT);
$departmentonly = optional_param('departmentonly', 0, PARAM_BOOL);
if ($departmentonly && !isset($categories[$categoryid])) {
    throw new moodle_exception('nopermissions', 'error', '', 'view department dashboard');
}
if ($categoryid === 0 && dashboard::can_view_all()) {
    // Institution-wide reporting is available only to site administrators and users with viewall.
} else if (!isset($categories[$categoryid])) {
    $categoryid = (int)array_key_first($categories);
}
$filtercatalog = dashboard::filter_catalog();
if ($departmentonly) {
    $categories = [$categoryid => $categories[$categoryid]];
    $filtercatalog = [$categoryid => $filtercatalog[$categoryid] ?? ['years' => [], 'semesters' => [], 'cohorts' => []]];
}
$departmentfilters = $filtercatalog[$categoryid] ?? ['years' => [], 'semesters' => [], 'cohorts' => []];
$yearid = optional_param('yearid', 0, PARAM_INT);
$years = $departmentfilters['years'];
if ($yearid && !isset($years[$yearid])) {
    $yearid = 0;
}
$semesterid = optional_param('semesterid', 0, PARAM_INT);
$semesters = $yearid ? ($departmentfilters['semesters'][$yearid] ?? []) : [];
if ($semesterid && !isset($semesters[$semesterid])) {
    $semesterid = 0;
}
$cohortkey = optional_param('cohortkey', '', PARAM_ALPHANUMEXT);
$cohorts = $yearid ? ($departmentfilters['cohorts'][$yearid] ?? []) : [];
if ($cohortkey !== '' && !isset($cohorts[$cohortkey])) {
    $cohortkey = '';
}
$page = max(0, optional_param('page', 0, PARAM_INT));
$report = dashboard::report_for_view($categoryid, $yearid, $semesterid, $cohortkey, $page,
    dashboard::COURSES_PER_PAGE, array_keys($cohorts));
$context = $categoryid ? context_coursecat::instance($categoryid) : context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/deptdashboard/index.php', [
    'categoryid' => $categoryid, 'yearid' => $yearid, 'semesterid' => $semesterid,
    'cohortkey' => $cohortkey, 'page' => $page, 'departmentonly' => $departmentonly,
]));
$PAGE->set_title(get_string('dashboard', 'local_deptdashboard'));
$PAGE->set_heading(get_string('dashboard', 'local_deptdashboard'));
$PAGE->set_pagelayout('standard');
$PAGE->requires->css(new moodle_url('/local/deptdashboard/styles.css'));

echo $OUTPUT->header();
if ($departmentonly) {
    echo html_writer::link(new moodle_url('/my/'), 'Quay lại Dashboard', ['class' => 'btn btn-secondary mb-3']);
}
if (is_siteadmin()) {
    echo html_writer::link(new moodle_url('/local/deptdashboard/managegroups.php'),
        'Quản lý nhóm Khoa – Bộ môn', ['class' => 'btn btn-primary mb-3 me-2']);
    echo html_writer::link(new moodle_url('/local/deptdashboard/manageheads.php'), 'Quản lý quyền Head of Department', ['class' => 'btn btn-secondary mb-3']);
}
echo $OUTPUT->heading(format_string($report['category']->name), 3, 'local-deptdashboard-heading');

echo \local_deptdashboard\local\filters::render($categoryid, $yearid, $semesterid, $cohortkey, $categories,
    $filtercatalog, dashboard::can_view_all() && !$departmentonly, '', new moodle_url('/local/deptdashboard/index.php'),
    (bool)$departmentonly);

if (!$yearid) {
    echo $OUTPUT->footer();
    exit;
}
if (!empty($report['pending'])) {
    echo \local_deptdashboard\local\filters::pending($categoryid, $yearid, $semesterid, $page);
    echo $OUTPUT->footer();
    exit;
}
echo html_writer::div(get_string('reportdaterange', 'local_deptdashboard', $report['daterange']),
    'local-deptdashboard-date-range');

$totals = $report['totals'];
$cards = [
    ['courses', (string)$totals['courses']],
    ['lecturers', (string)$totals['lecturers']],
    ['activelecturers', dashboard::ratio($totals['activelecturers'], $totals['lecturers'])],
    ['courseswithteachers', dashboard::ratio($totals['withteachers'], $totals['courses'])],
    ['courseswithmaterials', dashboard::ratio($totals['completecourses'], $totals['courses'])],
    ['materialcount', (string)$totals['materialcount']],
    ['learningstudents', dashboard::ratio($totals['learningstudents'], $totals['enrolledstudents'])],
    ['studentcourseviews', (string)$totals['studentcourseviews']],
    ['materialviews', (string)$totals['materialviews']],
];
echo html_writer::start_div('local-deptdashboard-cards');
$activitytypes = ['activelecturers' => 'teacher', 'learningstudents' => 'student'];
foreach ($cards as [$label, $value]) {
    $cardcontent = html_writer::tag('div', (string)$value, ['class' => 'local-deptdashboard-value']) .
        html_writer::tag('div', get_string($label, 'local_deptdashboard'), ['class' => 'local-deptdashboard-label']);
    if (isset($activitytypes[$label])) {
        $url = new moodle_url('/local/deptdashboard/activity.php', [
            'categoryid' => $categoryid,
            'yearid' => $yearid,
            'semesterid' => $semesterid,
            'cohortkey' => $cohortkey,
            'departmentonly' => $departmentonly,
            'type' => $activitytypes[$label],
        ]);
        echo html_writer::link($url, $cardcontent, ['class' => 'local-deptdashboard-card local-deptdashboard-card-link']);
    } else {
        echo html_writer::div($cardcontent, 'local-deptdashboard-card');
    }
}
echo html_writer::end_div();
echo $OUTPUT->notification(get_string('scopewarning', 'local_deptdashboard'), 'info');
echo $OUTPUT->notification(get_string('materialcountnote', 'local_deptdashboard'), 'info');

if (!$report['courses']) {
    echo $OUTPUT->notification(get_string('nocourses', 'local_deptdashboard'), 'info');
} else {
    $totalpages = (int)ceil($report['totalcourses'] / $report['perpage']);
    $fromcourse = ($page * $report['perpage']) + 1;
    $tocourse = min(($page + 1) * $report['perpage'], $report['totalcourses']);
    $range = (object)['from' => $fromcourse, 'to' => $tocourse, 'total' => $report['totalcourses']];
    echo $OUTPUT->notification(get_string('showingcourses', 'local_deptdashboard', $range), 'info');
    $table = new html_table();
    $table->attributes['class'] = 'generaltable local-deptdashboard-table';
    $table->head = [get_string('subject', 'local_deptdashboard'), get_string('courseclass', 'local_deptdashboard'),
        get_string('teachers', 'local_deptdashboard'), get_string('teachingactivitydetail', 'local_deptdashboard'),
        get_string('learningstudents', 'local_deptdashboard'), get_string('studentcourseviews', 'local_deptdashboard'),
        get_string('materialchecklist', 'local_deptdashboard'), get_string('details', 'local_deptdashboard')];
    foreach ($report['courses'] as $course) {
        $materials = [html_writer::tag('div', html_writer::tag('strong',
            get_string('uploadedfiles', 'local_deptdashboard', $course->uploaded_file_count)))];
        foreach (dashboard::material_types() as $type) {
            $mapping = $course->materials[$type] ?? null;
            $materials[] = html_writer::tag('div', html_writer::tag('strong', get_string($type, 'local_deptdashboard')) . ': ' .
                get_string($mapping ? 'linked' : 'notlinked', 'local_deptdashboard'),
                ['class' => $mapping ? 'local-deptdashboard-ok' : 'local-deptdashboard-missing']);
        }
        $teachers = $course->teachers ? implode(html_writer::empty_tag('br'), array_map('s', array_values($course->teachers))) :
            html_writer::tag('span', get_string('teacherunassigned', 'local_deptdashboard'), ['class' => 'local-deptdashboard-missing']);
        $teacheractivities = [];
        foreach ($course->teachers as $teacherid => $teachername) {
            $activity = $course->teacher_activity[$teacherid] ?? ['count' => 0, 'summary' => ''];
            $eventcount = (int)$activity['count'];
            $activitylabel = $eventcount ? get_string('teachingeventcount', 'local_deptdashboard', $eventcount) :
                get_string('noteachingevents', 'local_deptdashboard');
            if ($eventcount && !empty($activity['summary'])) {
                $activitylabel .= html_writer::tag('div', s($activity['summary']), ['class' => 'local-deptdashboard-activity-summary']);
            }
            $teacheractivities[] = html_writer::tag('div', s($teachername) . ': ' . $activitylabel, [
                'class' => $eventcount ? 'local-deptdashboard-ok' : 'local-deptdashboard-missing',
            ]);
        }
        $teacheractivity = $teacheractivities ? implode('', $teacheractivities) :
            html_writer::tag('span', get_string('teacherunassigned', 'local_deptdashboard'), ['class' => 'local-deptdashboard-missing']);
        $students = dashboard::ratio($course->active_students, $course->enrolled_students);
        $table->data[] = [
            format_string($course->fullname),
            format_string($course->shortname),
            $teachers,
            $teacheractivity,
            $students,
            (string)$course->student_visits,
            implode('', $materials),
            html_writer::link(new moodle_url('/course/view.php', ['id' => $course->id]),
                get_string('details', 'local_deptdashboard'), ['class' => 'btn btn-secondary']),
        ];
    }
    echo html_writer::start_div('local-deptdashboard-table-wrap');
    echo html_writer::table($table);
    echo html_writer::end_div();
    if ($totalpages > 1) {
        echo html_writer::start_div('local-deptdashboard-pagination');
        if ($page > 0) {
            echo html_writer::link(new moodle_url('/local/deptdashboard/index.php', [
                'categoryid' => $categoryid, 'yearid' => $yearid, 'semesterid' => $semesterid,
                'cohortkey' => $cohortkey, 'page' => $page - 1, 'departmentonly' => $departmentonly]),
                get_string('previouspage', 'local_deptdashboard'), ['class' => 'btn btn-secondary']);
        }
        echo html_writer::tag('span', get_string('pageof', 'local_deptdashboard', (object)[
            'page' => $page + 1, 'total' => $totalpages]), ['class' => 'local-deptdashboard-pagecount']);
        if ($page + 1 < $totalpages) {
            echo html_writer::link(new moodle_url('/local/deptdashboard/index.php', [
                'categoryid' => $categoryid, 'yearid' => $yearid, 'semesterid' => $semesterid,
                'cohortkey' => $cohortkey, 'page' => $page + 1, 'departmentonly' => $departmentonly]),
                get_string('nextpage', 'local_deptdashboard'), ['class' => 'btn btn-secondary']);
        }
        echo html_writer::end_div();
    }
}
echo $OUTPUT->footer();
