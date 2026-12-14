<?php
defined('MOODLE_INTERNAL') || die();

/** Add the department dashboard quick-access block to Moodle dashboards. */
function xmldb_block_deptdashboard_install(): void {
    global $DB;

    if ($DB->count_records('block_instances') < 1) {
        return;
    }

    if ($defaultmypage = $DB->get_record('my_pages', ['userid' => null, 'name' => '__default', 'private' => 1])) {
        $subpagepattern = $defaultmypage->id;
    } else {
        $subpagepattern = null;
    }

    $page = new moodle_page();
    $systemcontext = context_system::instance();
    $page->set_context($systemcontext);
    $page->blocks->add_region(BLOCK_POS_RIGHT);
    $page->blocks->add_block('deptdashboard', BLOCK_POS_RIGHT, 0, false, 'my-index', $subpagepattern);

    // Add it to dashboards already personalised by users, as core dashboard blocks do.
    $sql = "SELECT parentcontextid, subpagepattern
              FROM {block_instances}
             WHERE pagetypepattern = :pagetype
               AND blockname = :existingblock
               AND parentcontextid <> :systemcontext";
    $records = $DB->get_recordset_sql($sql, [
        'pagetype' => 'my-index',
        'existingblock' => 'myoverview',
        'systemcontext' => $systemcontext->id,
    ]);
    $now = time();
    $seencontexts = [];
    $instances = [];
    foreach ($records as $record) {
        if (isset($seencontexts[$record->parentcontextid])) {
            continue;
        }
        $seencontexts[$record->parentcontextid] = true;
        $instances[] = [
            'blockname' => 'deptdashboard',
            'parentcontextid' => $record->parentcontextid,
            'showinsubcontexts' => false,
            'pagetypepattern' => 'my-index',
            'subpagepattern' => $record->subpagepattern,
            'defaultregion' => BLOCK_POS_RIGHT,
            'defaultweight' => 0,
            'configdata' => '',
            'timecreated' => $now,
            'timemodified' => $now,
        ];
    }
    $records->close();
    if ($instances) {
        $DB->insert_records('block_instances', $instances);
    }
}
