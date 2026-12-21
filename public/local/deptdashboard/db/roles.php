<?php
defined('MOODLE_INTERNAL') || die();

/** Maintain named dashboard roles without granting site-wide management capabilities. */
function local_deptdashboard_ensure_roles(): int {
    global $DB, $CFG;
    require_once($CFG->libdir . '/accesslib.php');
    $context = context_system::instance();
    $head = $DB->get_record('role', ['shortname' => 'deptdashboardhead'], '*', MUST_EXIST);
    $description = 'View reports for assigned departments only. No course editing or site administration rights.';
    if ($head->name !== 'Head of Department' || $head->description !== $description) {
        $head->name = 'Head of Department';
        $head->description = $description;
        $DB->update_record('role', $head);
        $levels = array_map('intval', $DB->get_fieldset_select('role_context_levels', 'contextlevel',
            'roleid = :id', ['id' => $head->id]));
        \core\event\role_updated::create([
            'objectid' => $head->id, 'context' => $context,
            'other' => ['name' => $head->name, 'shortname' => $head->shortname,
                'description' => $head->description, 'archetype' => $head->archetype, 'contextlevels' => $levels],
        ])->trigger();
        accesslib_clear_role_cache($head->id);
        core_course_category::role_assignment_changed($head->id, $context);
    }
    $dean = $DB->get_record('role', ['shortname' => 'deptdashboarddean']);
    if (!$dean) {
        $id = create_role('Dean', 'deptdashboarddean',
            'View dashboard reports for explicitly assigned faculties only. No site administration or course editing rights.', '');
        set_role_contextlevels($id, [CONTEXT_SYSTEM]);
        return (int)$id;
    }
    if ($DB->record_exists('role_capabilities', ['roleid' => $dean->id]) || $dean->archetype !== '') {
        throw new moodle_exception('invalidrole', 'error');
    }
    return (int)$dean->id;
}

/** Synchronise only the plugin-owned Moodle role assignments. */
function local_deptdashboard_sync_deans(array $deans): void {
    global $DB;
    $roleid = $DB->get_field('role', 'id', ['shortname' => 'deptdashboarddean'], MUST_EXIST);
    if ($DB->record_exists('role_capabilities', ['roleid' => $roleid])) {
        throw new moodle_exception('invalidrole', 'error');
    }
    $wanted = [];
    foreach ($deans as $ids) {
        foreach ((array)$ids as $id) {
            if ((int)$id > 0) {
                $wanted[(int)$id] = true;
            }
        }
    }
    $contextid = context_system::instance()->id;
    $existing = $DB->get_records('role_assignments', [
        'roleid' => $roleid, 'contextid' => $contextid, 'component' => 'local_deptdashboard', 'itemid' => 0,
    ]);
    foreach ($existing as $assignment) {
        if (!isset($wanted[(int)$assignment->userid])) {
            role_unassign($roleid, $assignment->userid, $contextid, 'local_deptdashboard', 0);
        } else {
            unset($wanted[(int)$assignment->userid]);
        }
    }
    foreach (array_keys($wanted) as $userid) {
        if (!$DB->record_exists('user', ['id' => $userid, 'deleted' => 0, 'suspended' => 0])) {
            throw new moodle_exception('invaliduser');
        }
        role_assign($roleid, $userid, $contextid, 'local_deptdashboard', 0);
    }
}
