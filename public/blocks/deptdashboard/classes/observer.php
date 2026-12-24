<?php
namespace block_deptdashboard;

defined('MOODLE_INTERNAL') || die();

/** Keep the department dashboard block available when a department head role is assigned. */
class observer {
    /** Add the block to the user's personalised default dashboard when needed. */
    public static function role_assigned(\core\event\role_assigned $event): void {
        global $DB;

        if ($event->contextlevel !== CONTEXT_COURSECAT) {
            return;
        }
        $role = $DB->get_record('role', ['id' => $event->objectid], 'id,shortname');
        if (!$role || $role->shortname !== 'deptdashboardhead') {
            return;
        }

        $userid = (int)$event->relateduserid;
        $page = $DB->get_record('my_pages', [
            'userid' => $userid,
            'name' => '__default',
            'private' => 1,
        ]);
        // Users without a personalised page inherit the system dashboard block.
        if (!$page) {
            return;
        }

        $usercontext = \context_user::instance($userid);
        $conditions = [
            'parentcontextid' => $usercontext->id,
            'blockname' => 'deptdashboard',
            'pagetypepattern' => 'my-index',
            'subpagepattern' => (string)$page->id,
        ];
        if ($DB->record_exists('block_instances', $conditions)) {
            return;
        }

        $now = time();
        $DB->insert_record('block_instances', (object)[
            'blockname' => 'deptdashboard',
            'parentcontextid' => $usercontext->id,
            'showinsubcontexts' => 0,
            'pagetypepattern' => 'my-index',
            'subpagepattern' => (string)$page->id,
            'defaultregion' => 'content',
            'defaultweight' => -10,
            'configdata' => '',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
    }
}
