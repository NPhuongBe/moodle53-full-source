<?php
// Moodle is free software: https://moodle.org/

defined('MOODLE_INTERNAL') || die();

/** Install the dashboard block on the LMS front page for the updated release. */
function xmldb_block_deptdashboard_upgrade(int $oldversion): bool {
    global $DB;

    if ($oldversion < 2026121300) {
        $systemcontext = context_system::instance();
        $exists = $DB->record_exists('block_instances', [
            'parentcontextid' => $systemcontext->id,
            'blockname' => 'deptdashboard',
            'pagetypepattern' => 'site-index',
        ]);
        if (!$exists) {
            $page = new moodle_page();
            $page->set_context($systemcontext);
            $page->blocks->add_region(BLOCK_POS_RIGHT);
            $page->blocks->add_block('deptdashboard', BLOCK_POS_RIGHT, 0, false, 'site-index', null);
        }
        upgrade_block_savepoint(true, 2026121300, 'deptdashboard');
    }

    // The local site had a newer build number for the previous dashboard block.
    // Keep the Git implementation while advancing its installed component version.
    if ($oldversion < 2026122200) {
        upgrade_block_savepoint(true, 2026122200, 'deptdashboard');
    }

    if ($oldversion < 2026122300) {
        upgrade_block_savepoint(true, 2026122300, 'deptdashboard');
    }
    return true;
}
