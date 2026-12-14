<?php
require('../../../config.php');

use local_deptdashboard\local\dashboard;

require_login();
if (!is_siteadmin()) {
    throw new moodle_exception('nopermissions', 'error', '', 'site administrator');
}
$courseid = required_param('courseid', PARAM_INT);
$course = get_course($courseid);
$categorycontext = context_coursecat::instance((int)$course->category);
require_capability('local/deptdashboard:manage', $categorycontext);
$url = new moodle_url('/local/deptdashboard/materials.php', ['courseid' => $courseid]);
$types = dashboard::material_types();

if (data_submitted() && confirm_sesskey()) {
    foreach ($types as $type) {
        $cmid = optional_param($type, 0, PARAM_INT);
        $existing = $DB->get_record('local_deptdash_mat', ['courseid' => $courseid, 'materialtype' => $type]);
        if (!$cmid) {
            if ($existing) {
                $DB->delete_records('local_deptdash_mat', ['id' => $existing->id]);
            }
            continue;
        }
        $cm = $DB->get_record('course_modules', ['id' => $cmid, 'course' => $courseid], '*', MUST_EXIST);
        $now = time();
        if ($existing) {
            $existing->cmid = $cm->id;
            $existing->timemodified = $now;
            $DB->update_record('local_deptdash_mat', $existing);
        } else {
            $record = (object)[
                'courseid' => $courseid,
                'materialtype' => $type,
                'cmid' => $cm->id,
                'timecreated' => $now,
                'timemodified' => $now,
            ];
            $DB->insert_record('local_deptdash_mat', $record);
        }
    }
    redirect(new moodle_url('/local/deptdashboard/index.php', ['categoryid' => $course->category]),
        get_string('changessaved'), 2);
}

$PAGE->set_context($categorycontext);
$PAGE->set_url($url);
$PAGE->set_title(get_string('materialssetup', 'local_deptdashboard'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_pagelayout('standard');
$PAGE->requires->css(new moodle_url('/local/deptdashboard/styles.css'));
$modinfo = get_fast_modinfo($course);
$activityoptions = [0 => get_string('notlinked', 'local_deptdashboard')];
foreach ($modinfo->get_cms() as $cm) {
    if ($cm->uservisible) {
        $activityoptions[$cm->id] = get_string('modulename', $cm->modname) . ': ' . format_string($cm->name);
    }
}
$saved = $DB->get_records_menu('local_deptdash_mat', ['courseid' => $courseid], '', 'materialtype, cmid');

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('materialssetup', 'local_deptdashboard'));
echo $OUTPUT->notification(get_string('materialinstructions', 'local_deptdashboard'), 'info');
echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
$table = new html_table();
$table->head = [get_string('materialchecklist', 'local_deptdashboard'), get_string('activity')];
foreach ($types as $type) {
    $table->data[] = [get_string($type, 'local_deptdashboard'),
        html_writer::select($activityoptions, $type, (int)($saved[$type] ?? 0), false, ['aria-label' => get_string($type, 'local_deptdashboard')])];
}
echo html_writer::table($table);
echo html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary',
    'value' => get_string('savechanges', 'local_deptdashboard')]);
echo html_writer::end_tag('form');
echo html_writer::div(html_writer::link(new moodle_url('/local/deptdashboard/index.php', ['categoryid' => $course->category]),
    get_string('backtodashboard', 'local_deptdashboard')), 'mt-3');
echo $OUTPUT->footer();
