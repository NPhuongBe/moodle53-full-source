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
}
