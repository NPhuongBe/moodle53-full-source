<?php
defined('MOODLE_INTERNAL') || die();

/** Use existing gradebook permissions; do not grant management roles new grade access. */
function local_mytlu_extend_settings_navigation(settings_navigation $navigation, context $context): void {
    global $COURSE;
    if ($COURSE->id <= SITEID) { return; }
    $coursecontext = context_course::instance($COURSE->id);
    if (!has_capability('moodle/grade:viewall', $coursecontext)) { return; }
    $node = $navigation->find('courseadmin', navigation_node::TYPE_COURSE);
    if ($node) {
        $node->add('Điểm quá trình — xem trước', new moodle_url('/local/mytlu/formula.php', ['courseid'=>$COURSE->id]),
            navigation_node::TYPE_SETTING, null, 'local_mytlu_formula');
    }
}
