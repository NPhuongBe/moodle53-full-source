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

    if ($oldversion < 2026121601) {
        // Department dashboard visibility now follows direct department-head assignments.
        upgrade_plugin_savepoint(true, 2026121601, 'local', 'deptdashboard');
    }

    if ($oldversion < 2026121602) {
        // The permission scope query is cached per request for large category trees.
        upgrade_plugin_savepoint(true, 2026121602, 'local', 'deptdashboard');
    }

    if ($oldversion < 2026121800) {
        require_once(__DIR__ . '/roles.php');
        local_deptdashboard_ensure_roles();
        $saved = get_config('local_deptdashboard', 'group_scope');
        $scope = $saved ? json_decode($saved, true) : [];
        local_deptdashboard_sync_deans((array)($scope['deans'] ?? []));
        upgrade_plugin_savepoint(true, 2026121800, 'local', 'deptdashboard');
    }
    return true;
}
