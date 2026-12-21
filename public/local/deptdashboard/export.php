<?php
require('../../../config.php');

use local_deptdashboard\local\dashboard;

require_login();
if (!dashboard::can_access_dashboard()) {
    throw new moodle_exception('nopermissions', 'error', '', 'export department activity');
}
$categoryid = required_param('categoryid', PARAM_INT);
$yearid = required_param('yearid', PARAM_INT);
$semesterid = optional_param('semesterid', 0, PARAM_INT);
$cohortkey = optional_param('cohortkey', '', PARAM_ALPHANUMEXT);
$type = optional_param('type', '', PARAM_ALPHA);
if (!in_array($type, ['teacher', 'student'], true)) {
    throw new moodle_exception('invalidparameter');
}

$categories = dashboard::department_categories();
if ($categoryid === 0 && dashboard::can_view_all()) {
    $category = (object)['id' => 0, 'name' => get_string('allinstitution', 'local_deptdashboard')];
} else if (isset($categories[$categoryid])) {
    $category = $categories[$categoryid];
} else {
    throw new moodle_exception('nopermissions', 'error', '', 'export department activity');
}
$catalog = dashboard::filter_catalog();
$cohorts = $catalog[$categoryid]['cohorts'][$yearid] ?? [];
if ($cohortkey !== '' && !isset($cohorts[$cohortkey])) {
    throw new moodle_exception('invalidparameter');
}
$rows = dashboard::activity_export_rows($categoryid, $yearid, $semesterid, $type, $cohortkey);
require_once($CFG->libdir . '/csvlib.class.php');
$writer = new csv_export_writer('semicolon', '"', 'text/csv; charset=utf-8', true);
$activitylabel = get_string($type === 'teacher' ? 'teacheractivity' : 'studentactivity', 'local_deptdashboard');
$years = dashboard::academic_years($categoryid);
if (!isset($years[$yearid])) {
    throw new moodle_exception('invalidparameter');
}
$semesters = dashboard::semesters($categoryid, $yearid);
if ($semesterid && !isset($semesters[$semesterid])) {
    throw new moodle_exception('invalidparameter');
}
$periodname = $semesterid ? $semesters[$semesterid]->name : $years[$yearid]->name;
if ($cohortkey !== '') {
    $periodname .= '_' . ($cohorts[$cohortkey] ?? $cohortkey);
}
$writer->set_filename('hoat_dong_' . $type . '_' . $category->name . '_' . $periodname);
$writer->add_data([
    get_string('fullname_label', 'local_deptdashboard'),
    get_string('username_label', 'local_deptdashboard'),
    get_string('email_label', 'local_deptdashboard'),
    get_string('department_label', 'local_deptdashboard'),
    get_string('activitytype', 'local_deptdashboard'),
    get_string('activitycount', 'local_deptdashboard'),
    get_string('activitycourses', 'local_deptdashboard'),
    get_string('activitycourselist', 'local_deptdashboard'),
    get_string('firstactivity', 'local_deptdashboard'),
    get_string('lastactivity', 'local_deptdashboard'),
]);
$dateformat = get_string('strftimedatetime', 'langconfig');
foreach ($rows as $row) {
    $writer->add_data([
        $row['fullname'],
        $row['username'],
        $row['email'],
        $row['department'],
        $activitylabel,
        $row['activitycount'],
        $row['coursecount'],
        $row['courses'],
        userdate($row['firstactivity'], $dateformat),
        userdate($row['lastactivity'], $dateformat),
    ]);
}
$writer->download_file();
