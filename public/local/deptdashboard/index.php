<?php
require_once(__DIR__ . '/../../config.php');

use local_deptdashboard\local\dashboard;
use local_deptdashboard\local\activity_log;
use local_deptdashboard\local\home_charts;

require_login();
if (!dashboard::can_access_dashboard()) {
    throw new moodle_exception('nopermissions', 'error', '', 'view department dashboard');
}
$categories = dashboard::department_categories();
if (!$categories && !dashboard::can_view_all()) {
    throw new moodle_exception('nocategories', 'local_deptdashboard');
}
$categoryid = optional_param('categoryid', 0, PARAM_INT);
if ($categoryid === 0 && dashboard::can_view_all()) {
    // Institution-wide reporting is available only to site administrators and users with viewall.
} else if (!isset($categories[$categoryid])) {
    $categoryid = (int)array_key_first($categories);
}
$filtercatalog = dashboard::filter_catalog();
$departmentfilters = $filtercatalog[$categoryid] ?? ['years' => [], 'semesters' => []];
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
$cohorts = $yearid ? ($departmentfilters['cohorts'][$yearid] ?? []) : [];
$cohortkey = optional_param('cohortkey', '', PARAM_ALPHANUMEXT);
if ($cohortkey !== '' && !isset($cohorts[$cohortkey])) { $cohortkey = ''; }
$page = max(0, optional_param('page', 0, PARAM_INT));
[$dateparams, $datebounds] = dashboard::date_filter();
$timezone = core_date::get_user_timezone_object();
$scope = ['categoryid' => $categoryid, 'yearid' => $yearid, 'semesterid' => $semesterid, 'cohortkey' => $cohortkey] + $dateparams;
$report = dashboard::report($categoryid, $yearid, $semesterid, $page, dashboard::COURSES_PER_PAGE, $datebounds, $timezone, cohortkey: $cohortkey);
$context = $categoryid ? context_coursecat::instance($categoryid) : context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/deptdashboard/index.php', [
    'categoryid' => $categoryid, 'yearid' => $yearid, 'semesterid' => $semesterid, 'cohortkey' => $cohortkey, 'page' => $page,
] + $dateparams));
$PAGE->set_title(get_string('dashboard', 'local_deptdashboard'));
$PAGE->set_heading(get_string('dashboard', 'local_deptdashboard'));
$PAGE->set_pagelayout('standard');
$PAGE->add_body_class('tlu-department-report');
$PAGE->requires->css(new moodle_url('/local/deptdashboard/styles.css', ['rev' => theme_get_revision()]));
$isevidenceadmin = activity_log::is_admin();

echo $OUTPUT->header();
echo html_writer::start_div('local-deptdashboard-page');
if (is_siteadmin()) {
    echo html_writer::div(html_writer::link(new moodle_url('/local/deptdashboard/managegroups.php'), get_string('managegroups','local_deptdashboard'), ['class'=>'btn btn-outline-primary me-2']) .
        html_writer::link(new moodle_url('/local/deptdashboard/manageheads.php'), get_string('manageheads','local_deptdashboard'), ['class'=>'btn btn-outline-primary me-2']) .
        html_writer::link(new moodle_url('/local/mytlu/schedule.php'), 'Đồng bộ đào tạo', ['class'=>'btn btn-outline-primary me-2']) .
        html_writer::link(new moodle_url('/local/mytlu/formula.php'), 'Công thức điểm quá trình', ['class'=>'btn btn-outline-primary me-2']) .
        html_writer::link(new moodle_url('/local/deptdashboard/calendar.php'), 'Lịch học kỳ', ['class'=>'btn btn-outline-primary']), 'mb-3');
}
echo html_writer::start_tag('section', ['class' => 'local-deptdashboard-filter-panel'] +
    ($categoryid ? ['aria-labelledby' => 'deptdashboard-scope'] : ['aria-label' => get_string('filter')]));
if ($categoryid) {
    echo html_writer::tag('h2', format_string($report['category']->name), [
        'id' => 'deptdashboard-scope', 'class' => 'local-deptdashboard-scope',
    ]);
}

echo html_writer::start_tag('form', ['method' => 'get', 'action' => new moodle_url('/local/deptdashboard/index.php'), 'class' => 'local-deptdashboard-filters', 'id' => 'deptdashboard-report-filters']);
foreach ($dateparams as $name => $value) {
    echo html_writer::empty_tag('input', ['name' => $name, 'value' => $value, 'type' => 'hidden']);
}
if (count($categories) > 1 || dashboard::can_view_all()) {
echo html_writer::start_div('local-deptdashboard-filter-field');
echo html_writer::label(get_string('choosecategory', 'local_deptdashboard'), 'categoryid');
$options = [];
foreach ($categories as $category) {
    $options[$category->id] = format_string($category->name);
}
$categoryselect = '';
if (dashboard::can_view_all()) {
    $categoryselect .= html_writer::tag('option', get_string('allinstitution', 'local_deptdashboard'),
        ['value' => 0, 'selected' => $categoryid === 0 ? 'selected' : null]);
}
foreach ($options as $id => $label) {
    $categoryselect .= html_writer::tag('option', $label, ['value' => $id, 'selected' => (int)$id === $categoryid ? 'selected' : null]);
}
echo html_writer::tag('select', $categoryselect, ['id' => 'categoryid', 'name' => 'categoryid',
    'data-dependent-category' => '1']);
echo html_writer::end_div();
}
echo html_writer::start_div('local-deptdashboard-filter-field');
echo html_writer::label(get_string('academicyear', 'local_deptdashboard'), 'yearid');
$yearselect = html_writer::tag('option', get_string('chooseyear', 'local_deptdashboard'),
    ['value' => 0, 'selected' => !$yearid ? 'selected' : null]);
foreach ($years as $year) {
    $yearselect .= html_writer::tag('option', format_string($year->name), [
        'value' => $year->id, 'selected' => (int)$year->id === $yearid ? 'selected' : null,
    ]);
}
echo html_writer::tag('select', $yearselect, ['id' => 'yearid', 'name' => 'yearid']);
echo html_writer::end_div();
echo html_writer::start_div('local-deptdashboard-filter-field');
echo html_writer::label(get_string('semester', 'local_deptdashboard'), 'semesterid');
$semesterselect = html_writer::tag('option', get_string('allyear', 'local_deptdashboard'),
    ['value' => 0, 'selected' => !$semesterid ? 'selected' : null]);
$semesterlabels = [];
foreach ($semesters as $semester) {
    if (!isset($semesterlabels[$semester->id])) {
        $semesterlabels[$semester->id] = dashboard::semester_label($semester);
    }
    $semesterselect .= html_writer::tag('option', $semesterlabels[$semester->id], [
        'value' => $semester->id, 'data-yearid' => $yearid,
        'selected' => (int)$semester->id === $semesterid ? 'selected' : null,
    ]);
}
$semesterattrs = ['id' => 'semesterid', 'name' => 'semesterid'];
if (!$yearid) {
    $semesterattrs['disabled'] = 'disabled';
}
echo html_writer::tag('select', $semesterselect, $semesterattrs);
echo html_writer::end_div();
echo html_writer::start_div('local-deptdashboard-filter-field');
echo html_writer::label(get_string('cohort','local_deptdashboard'), 'cohortkey');
echo html_writer::select([''=>get_string('allcohorts','local_deptdashboard')]+$cohorts, 'cohortkey', $cohortkey, false, ['id'=>'cohortkey','disabled'=>!$yearid]);
echo html_writer::end_div();
echo html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary', 'value' => get_string('filter')]);
echo html_writer::end_tag('form');
if ($isevidenceadmin) {
    echo html_writer::div(html_writer::link(new moodle_url('/local/deptdashboard/records.php'),
        get_string('openevidencedashboard', 'local_deptdashboard'), ['class' => 'btn btn-outline-primary']), 'mt-3');
}
echo html_writer::end_tag('section');
echo html_writer::div($OUTPUT->notification(get_string('chooseyearsemester', 'local_deptdashboard'), 'info'), '', [
    'id' => 'deptdashboard-choose-prompt', 'hidden' => $yearid ? 'hidden' : null,
]);
echo html_writer::div(get_string('filterpending', 'local_deptdashboard'), 'alert alert-info', [
    'id' => 'deptdashboard-filter-pending', 'hidden' => true,
]);
require_once(__DIR__ . '/classes/local/filter_controls.php');
echo \local_deptdashboard\local\filter_controls::script('deptdashboard-report-filters', $filtercatalog, $categoryid);

if (!$yearid) {
    echo html_writer::end_div();
    echo $OUTPUT->footer();
    exit;
}
echo html_writer::start_tag('section', ['aria-labelledby' => 'deptdashboard-overview']);
echo html_writer::tag('h2', get_string('reportoverview', 'local_deptdashboard'), [
    'id' => 'deptdashboard-overview', 'class' => 'local-deptdashboard-section-heading',
]);
echo $OUTPUT->render_from_template('local_deptdashboard/dashboard_metrics', home_charts::content($report, $scope, $timezone));
echo html_writer::end_tag('section');

echo html_writer::start_tag('section', ['class' => 'local-deptdashboard-course-panel', 'aria-labelledby' => 'deptdashboard-courses']);
echo html_writer::tag('h2', get_string('courseclasslist', 'local_deptdashboard'), [
    'id' => 'deptdashboard-courses', 'class' => 'local-deptdashboard-section-heading',
]);

if (!$report['courses']) {
    echo $OUTPUT->notification(get_string('nocourses', 'local_deptdashboard'), 'info');
} else {
    $totalpages = (int)ceil($report['totalcourses'] / $report['perpage']);
    $fromcourse = ($page * $report['perpage']) + 1;
    $tocourse = min(($page + 1) * $report['perpage'], $report['totalcourses']);
    $range = (object)['from' => $fromcourse, 'to' => $tocourse, 'total' => $report['totalcourses']];
    echo html_writer::div(get_string('showingcourses', 'local_deptdashboard', $range), 'local-deptdashboard-date-range');
    $rows = [];
    $materialtypes = dashboard::material_types();
    foreach ($report['courses'] as $course) {
        $materials = [];
        foreach ($materialtypes as $type) {
            $linked = isset($course->materials[$type]);
            $materials[] = [
                'name' => get_string($type, 'local_deptdashboard'),
                'state' => get_string($linked ? 'linked' : 'notlinked', 'local_deptdashboard'),
                'linked' => $linked,
            ];
        }
        $teachers = [];
        foreach ($course->teachers as $teacherid => $teachername) {
            $activity = $course->teacher_activity[$teacherid] ?? ['count' => 0, 'summary' => ''];
            $eventcount = (int)$activity['count'];
            $teachers[] = ['name' => $teachername, 'active' => $eventcount > 0, 'summary' => $activity['summary'],
                'activitylabel' => $eventcount ? get_string('teachingeventcount', 'local_deptdashboard', $eventcount) :
                    get_string('noteachingevents', 'local_deptdashboard')];
        }
        $name = format_string($course->fullname);
        $shortname = format_string($course->shortname);
        $rows[] = [
            'name' => $name,
            'shortname' => $name !== $shortname ? $shortname : '',
            'teachers' => $teachers,
            'participation' => dashboard::ratio($course->active_students, $course->enrolled_students),
            'visits' => get_string('coursevisitcount', 'local_deptdashboard', $course->student_visits),
            'materialstatus' => get_string('coursematerialstatus', 'local_deptdashboard', [
                'linked' => $course->material_count, 'total' => count($materialtypes),
            ]),
            'filecount' => get_string('uploadedfiles', 'local_deptdashboard', $course->uploaded_file_count),
            'materials' => $materials,
            'courseurl' => (new moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
            'evidenceurl' => $isevidenceadmin ?
                (new moodle_url('/local/deptdashboard/records.php', ['courseid' => $course->id]))->out(false) : '',
        ];
    }
    echo $OUTPUT->render_from_template('local_deptdashboard/department_courses', ['rows' => $rows]);
    if ($totalpages > 1) {
        echo html_writer::start_div('local-deptdashboard-pagination');
        if ($page > 0) {
            echo html_writer::link(new moodle_url('/local/deptdashboard/index.php', [
                'categoryid' => $categoryid, 'yearid' => $yearid, 'semesterid' => $semesterid, 'cohortkey' => $cohortkey, 'page' => $page - 1] + $dateparams),
                get_string('previouspage', 'local_deptdashboard'), ['class' => 'btn btn-secondary']);
        }
        echo html_writer::tag('span', get_string('pageof', 'local_deptdashboard', (object)[
            'page' => $page + 1, 'total' => $totalpages]), ['class' => 'local-deptdashboard-pagecount']);
        if ($page + 1 < $totalpages) {
            echo html_writer::link(new moodle_url('/local/deptdashboard/index.php', [
                'categoryid' => $categoryid, 'yearid' => $yearid, 'semesterid' => $semesterid, 'cohortkey' => $cohortkey, 'page' => $page + 1] + $dateparams),
                get_string('nextpage', 'local_deptdashboard'), ['class' => 'btn btn-secondary']);
        }
        echo html_writer::end_div();
    }
}
echo html_writer::end_tag('section');
echo html_writer::start_tag('details', ['class' => 'local-deptdashboard-notes']);
echo html_writer::tag('summary', get_string('reportnotes', 'local_deptdashboard'));
echo html_writer::tag('p', get_string($categoryid === 0 ? 'institutionscopewarning' : 'scopewarning', 'local_deptdashboard'));
echo html_writer::tag('p', get_string('materialcountnote', 'local_deptdashboard'));
echo html_writer::end_tag('details');
echo html_writer::end_div();
echo $OUTPUT->footer();
