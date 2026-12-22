<?php
// This file is part of Moodle - https://moodle.org/

defined('MOODLE_INTERNAL') || die();

/** Install the log annotations table and restricted department role on existing sites. */
function xmldb_local_deptdashboard_upgrade(int $oldversion): bool {
    global $DB;
    if ($oldversion < 2026122200) {
        $manager = $DB->get_manager();
        $table = new xmldb_table('local_deptdash_lognote');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('logid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('editorid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('body', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('editor_fk', XMLDB_KEY_FOREIGN, ['editorid'], 'user', ['id']);
        $table->add_index('log_uix', XMLDB_INDEX_UNIQUE, ['logid']);
        if (!$manager->table_exists($table)) {
            $manager->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026122200, 'local', 'deptdashboard');
    }
    if ($oldversion < 2026122201) {
        require_once(__DIR__ . '/install.php');
        xmldb_local_deptdashboard_install();
        upgrade_plugin_savepoint(true, 2026122201, 'local', 'deptdashboard');
    }
    return true;
}
