<?php
defined('MOODLE_INTERNAL') || die();

/** Add the dashboard link for users with an assigned department or institution-wide scope. */
function local_deptdashboard_extend_navigation(global_navigation $navigation): void {
    if (!isloggedin() || isguestuser() || !\local_deptdashboard\local\dashboard::can_access_dashboard()) {
        return;
    }
    $navigation->add(get_string('dashboard', 'local_deptdashboard'),
        new moodle_url('/local/deptdashboard/index.php'), navigation_node::TYPE_CUSTOM,
        null, 'local_deptdashboard');
    if (has_capability('moodle/site:config', context_system::instance())) {
        $navigation->add('Rà soát và hồ sơ minh chứng TT83', new moodle_url('/local/deptdashboard/tt83.php'),
            navigation_node::TYPE_CUSTOM, null, 'local_deptdashboard_tt83');
    }
}

/**
 * Enforce LMS membership after Moodle has checked its normal course access rules.
 *
 * @param int|object|null $courseorid Requested course.
 * @param bool $autologinguest Whether Moodle can log in as guest.
 * @param object|null $cm Requested activity, if any.
 */
function local_deptdashboard_after_require_login($courseorid, $autologinguest, $cm): void {
    $courseid = (int) ($cm->course ?? (is_object($courseorid) ? $courseorid->id : $courseorid));
    if (!$courseid || $courseid === SITEID || !isloggedin() || isguestuser() ||
            !\local_deptdashboard\local\course_scope::is_personal()) {
        return;
    }

    $context = context_course::instance($courseid);
    if (is_enrolled($context, null, '', true) || has_capability('moodle/category:manage', $context)) {
        return;
    }
    if (isset(\local_deptdashboard\local\course_scope::personal_courses()[$courseid])) {
        return;
    }

    throw new moodle_exception('courseoutsideyourscope', 'local_deptdashboard');
}
