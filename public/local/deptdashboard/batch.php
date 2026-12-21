<?php
// Process one permitted cohort per request for the all-cohorts dashboard.
require('../../../config.php');

use local_deptdashboard\local\dashboard;

require_login();
require_sesskey();
if (!dashboard::can_access_dashboard()) {
    throw new moodle_exception('nopermissions', 'error', '', 'view department dashboard');
}
$categoryid = required_param('categoryid', PARAM_INT);
$yearid = required_param('yearid', PARAM_INT);
$semesterid = optional_param('semesterid', 0, PARAM_INT);
$page = max(0, optional_param('page', 0, PARAM_INT));
$catalog = dashboard::filter_catalog();
if (!isset($catalog[$categoryid]['years'][$yearid]) ||
        ($semesterid && !isset($catalog[$categoryid]['semesters'][$yearid][$semesterid]))) {
    throw new moodle_exception('invalidparameter');
}
$cohortkeys = array_keys($catalog[$categoryid]['cohorts'][$yearid] ?? []);
$result = dashboard::batch_step($categoryid, $yearid, $semesterid, $page, dashboard::COURSES_PER_PAGE, $cohortkeys);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode($result);
