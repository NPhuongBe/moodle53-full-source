<?php
require('../../../config.php');

use local_deptdashboard\local\dashboard;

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
$page = max(0, optional_param('page', 0, PARAM_INT));
[$dateparams, $datebounds] = dashboard::date_filter();
$report = dashboard::report($categoryid, $yearid, $semesterid, $page, dashboard::COURSES_PER_PAGE, $datebounds);
$context = $categoryid ? context_coursecat::instance($categoryid) : context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/deptdashboard/index.php', [
    'categoryid' => $categoryid, 'yearid' => $yearid, 'semesterid' => $semesterid, 'page' => $page,
] + $dateparams));
$PAGE->set_title(get_string('dashboard', 'local_deptdashboard'));
$PAGE->set_heading(get_string('dashboard', 'local_deptdashboard'));
$PAGE->set_pagelayout('standard');
$PAGE->requires->css(new moodle_url('/local/deptdashboard/styles.css'));

echo $OUTPUT->header();
echo html_writer::start_div('local-deptdashboard-page');
echo html_writer::start_tag('section', ['class' => 'local-deptdashboard-filter-panel', 'aria-labelledby' => 'deptdashboard-scope']);
echo html_writer::start_div('local-deptdashboard-filter-heading');
echo html_writer::tag('h2', format_string($report['category']->name), [
    'id' => 'deptdashboard-scope', 'class' => 'local-deptdashboard-scope',
]);
echo html_writer::empty_tag('img', [
    'src' => $OUTPUT->image_url('tlu-logo', 'local_deptdashboard'),
    'alt' => get_string('universitylogo', 'local_deptdashboard'),
    'class' => 'local-deptdashboard-university-logo',
    'width' => 1234,
    'height' => 685,
]);
echo html_writer::end_div();

echo html_writer::start_tag('form', ['method' => 'get', 'action' => new moodle_url('/local/deptdashboard/index.php'), 'class' => 'local-deptdashboard-filters']);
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
    'onchange' => 'this.form.submit()']);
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
echo html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary', 'value' => get_string('filter')]);
echo html_writer::end_tag('form');
if (\local_deptdashboard\local\activity_log::is_admin()) {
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
echo html_writer::script("(function(){const f=document.querySelector('.local-deptdashboard-filters'),y=document.getElementById('yearid'),s=document.getElementById('semesterid');if(!f||!y||!s)return;function update(){s.disabled=!y.value;for(const o of s.options){if(o.value!=='0'){o.disabled=o.dataset.yearid!==y.value;o.hidden=o.disabled;}}if(s.selectedOptions[0]&&s.selectedOptions[0].disabled)s.value='0';}y.addEventListener('change',function(){update();if(y.value)f.submit();});update();})();");

if (!$yearid) {
    echo html_writer::end_div();
    echo $OUTPUT->footer();
    exit;
}
echo html_writer::start_tag('section', ['aria-labelledby' => 'deptdashboard-overview']);
echo html_writer::tag('h2', get_string('reportoverview', 'local_deptdashboard'), [
    'id' => 'deptdashboard-overview', 'class' => 'local-deptdashboard-section-heading',
]);
echo html_writer::div(get_string('reportdaterange', 'local_deptdashboard', $report['daterange']),
    'local-deptdashboard-date-range');

$totals = $report['totals'];
echo dashboard::render_ratio_chart($OUTPUT, $totals);
$cards = dashboard::summary_cards($totals,
    ['categoryid' => $categoryid, 'yearid' => $yearid, 'semesterid' => $semesterid] + $dateparams);
echo html_writer::start_div('local-deptdashboard-cards');
foreach ($cards as $card) {
    $cardcontent = html_writer::tag('div', $card['value'], ['class' => 'local-deptdashboard-value']) .
        html_writer::tag('div', $card['label'], ['class' => 'local-deptdashboard-label']);
    if ($card['url']) {
        echo html_writer::link($card['url'], $cardcontent, ['class' => 'local-deptdashboard-card local-deptdashboard-card-link']);
    } else {
        echo html_writer::div($cardcontent, 'local-deptdashboard-card');
    }
}
echo html_writer::end_div();
echo html_writer::end_tag('section');

echo html_writer::start_tag('section', ['class' => 'local-deptdashboard-course-panel', 'aria-labelledby' => 'deptdashboard-courses']);
echo html_writer::tag('h2', get_string('courses', 'local_deptdashboard'), [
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
    echo html_writer::start_div('local-deptdashboard-table-wrap', [
        'role' => 'region', 'aria-labelledby' => 'deptdashboard-courses', 'tabindex' => 0,
    ]);
    echo html_writer::table($table);
    echo html_writer::end_div();
    if ($totalpages > 1) {
        echo html_writer::start_div('local-deptdashboard-pagination');
        if ($page > 0) {
            echo html_writer::link(new moodle_url('/local/deptdashboard/index.php', [
                'categoryid' => $categoryid, 'yearid' => $yearid, 'semesterid' => $semesterid, 'page' => $page - 1] + $dateparams),
                get_string('previouspage', 'local_deptdashboard'), ['class' => 'btn btn-secondary']);
        }
        echo html_writer::tag('span', get_string('pageof', 'local_deptdashboard', (object)[
            'page' => $page + 1, 'total' => $totalpages]), ['class' => 'local-deptdashboard-pagecount']);
        if ($page + 1 < $totalpages) {
            echo html_writer::link(new moodle_url('/local/deptdashboard/index.php', [
                'categoryid' => $categoryid, 'yearid' => $yearid, 'semesterid' => $semesterid, 'page' => $page + 1] + $dateparams),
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
