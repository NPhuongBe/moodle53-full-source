<?php
defined('MOODLE_INTERNAL') || die();

function xmldb_local_deptdashboard_upgrade(int $oldversion): bool {
    global $DB, $CFG;

    if ($oldversion < 2026121400) {
        require_once($CFG->libdir . '/accesslib.php');
        $shortname = 'deptdashboardhead';
        if (!$DB->record_exists('role', ['shortname' => $shortname])) {
            $roleid = create_role(
                get_string('departmentheadrole', 'local_deptdashboard'),
                $shortname,
                get_string('departmentheadroledescription', 'local_deptdashboard'),
                ''
            );
            set_role_contextlevels($roleid, [CONTEXT_COURSECAT]);
            assign_capability('local/deptdashboard:view', CAP_ALLOW, $roleid,
                context_system::instance()->id, true);
        }
        upgrade_plugin_savepoint(true, 2026121400, 'local', 'deptdashboard');
    }

    return true;
}
