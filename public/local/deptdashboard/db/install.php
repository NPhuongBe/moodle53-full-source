<?php
defined('MOODLE_INTERNAL') || die();

/** Create a restricted role that can be assigned only in course-category contexts. */
function xmldb_local_deptdashboard_install(): void {
    global $DB;

    require_once($GLOBALS['CFG']->libdir . '/accesslib.php');
    $shortname = 'deptdashboardhead';
    if (!$DB->record_exists('role', ['shortname' => $shortname])) {
        $roleid = create_role(
        get_string('departmentheadrole', 'local_deptdashboard'),
        $shortname,
        get_string('departmentheadroledescription', 'local_deptdashboard'),
        ''
        );
        set_role_contextlevels($roleid, [CONTEXT_COURSECAT]);
        assign_capability('local/deptdashboard:view', CAP_ALLOW, $roleid, context_system::instance()->id, true);
    }
    require_once(__DIR__ . '/roles.php');
    local_deptdashboard_ensure_roles();
}
