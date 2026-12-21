<?php
// Read-only course information for an authorised department dashboard user.
require('../../../config.php');

use local_deptdashboard\local\dashboard;

require_login();
$courseid = required_param('courseid', PARAM_INT);
$categoryid = required_param('categoryid', PARAM_INT);
$yearid = required_param('yearid', PARAM_INT);
$semesterid = optional_param('semesterid', 0, PARAM_INT);
$cohortkey = optional_param('cohortkey', '', PARAM_ALPHANUMEXT);
if (!dashboard::can_access_dashboard()) {
    throw new moodle_exception('nopermissions', 'error', '', 'view department dashboard');
}
[$department, $course, $detail] = dashboard::department_course_detail($courseid, $categoryid, $yearid,
    $semesterid, $cohortkey);

$PAGE->set_url('/local/deptdashboard/course.php', compact('courseid', 'categoryid', 'yearid', 'semesterid', 'cohortkey'));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('report');
$PAGE->set_title(format_string($course->fullname));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->requires->css(new moodle_url('/local/deptdashboard/styles.css'));

echo $OUTPUT->header();
echo html_writer::div(format_string($department->name));
echo html_writer::div(format_string($course->shortname));
if ($detail) {
    echo html_writer::tag('h3', get_string('teachers', 'local_deptdashboard'));
    if (!$detail->teachers) {
        echo html_writer::div(get_string('teacherunassigned', 'local_deptdashboard'), 'local-deptdashboard-missing');
    }
    foreach ($detail->teachers as $userid => $name) {
        $activity = $detail->teacher_activity[$userid] ?? ['count' => 0, 'summary' => ''];
        $label = $activity['count'] ? get_string('teachingeventcount', 'local_deptdashboard', $activity['count']) :
            get_string('noteachingevents', 'local_deptdashboard');
        echo html_writer::div(s($name) . ' — ' . $label);
        if (!empty($activity['summary'])) {
            echo html_writer::div(s($activity['summary']), 'local-deptdashboard-activity-summary');
        }
    }
    echo html_writer::div(get_string('learningstudents', 'local_deptdashboard') . ' — ' .
        dashboard::ratio($detail->active_students, $detail->enrolled_students));
    echo html_writer::div(get_string('studentcourseviews', 'local_deptdashboard') . ' — ' . $detail->student_visits);
    echo html_writer::div(get_string('uploadedfiles', 'local_deptdashboard', $detail->uploaded_file_count));
}
if (can_access_course($course)) {
    echo html_writer::link(new moodle_url('/course/view.php', ['id' => $courseid]), get_string('course'),
        ['class' => 'btn btn-secondary mt-3']);
}
echo html_writer::link(new moodle_url('/my/index.php', ['deptdashboard_categoryid' => $categoryid,
    'deptdashboard_yearid' => $yearid, 'deptdashboard_semesterid' => $semesterid,
    'deptdashboard_cohortkey' => $cohortkey]), get_string('back', 'moodle'), ['class' => 'btn btn-secondary mt-3']);
echo $OUTPUT->footer();
