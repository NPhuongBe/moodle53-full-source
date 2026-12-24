<?php
defined('MOODLE_INTERNAL') || die();

function xmldb_local_mytlu_upgrade(int $oldversion): bool {
    global $DB;
    if ($oldversion < 2026122201) {
        $manager = $DB->get_manager();
        $table = new xmldb_table('local_mytlu_course');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('classuuid', XMLDB_TYPE_CHAR, '128', null, XMLDB_NOTNULL, null, '');
        $table->add_field('semester', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, '');
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('course_fk', XMLDB_KEY_FOREIGN_UNIQUE, ['courseid'], 'course', ['id']);
        $table->add_index('class_uuid_uix', XMLDB_INDEX_UNIQUE, ['classuuid']);
        if (!$manager->table_exists($table)) {
            $manager->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026122201, 'local', 'mytlu');
    }
    if ($oldversion < 2026122202) {
        upgrade_plugin_savepoint(true, 2026122202, 'local', 'mytlu');
    }
    if ($oldversion < 2026122203) {
        $file = new xmldb_file(__DIR__ . '/install.xml');
        if (!$file->loadXMLStructure()) {
            throw new coding_exception('Unable to load myTLU audit schema');
        }
        $manager = $DB->get_manager();
        foreach (['local_mytlu_run', 'local_mytlu_entry'] as $name) {
            $table = $file->getStructure()->getTable($name);
            if (!$manager->table_exists($table)) {
                $manager->create_table($table);
            }
        }
        if (get_config('local_mytlu', 'syncsemester') === false) {
            set_config('syncsemester', '1_2026_2027', 'local_mytlu');
            set_config('syncscope', 'linked', 'local_mytlu');
            set_config('syncenabled', 0, 'local_mytlu');
            set_config('logretention', 30, 'local_mytlu');
            $roots = $DB->get_records('course_categories', ['name' => 'Học kỳ I (2026-2027)']);
            if (count($roots) === 1) {
                set_config('synccategory', (int)reset($roots)->id, 'local_mytlu');
            }
        }
        upgrade_plugin_savepoint(true, 2026122203, 'local', 'mytlu');
    }
    if ($oldversion < 2026122301) {
        $file = new xmldb_file(__DIR__.'/install.xml');
        if (!$file->loadXMLStructure()) { throw new coding_exception('Unable to load formula schema'); }
        $manager = $DB->get_manager();
        foreach (['local_mytlu_formula','local_mytlu_formver'] as $name) {
            $table = $file->getStructure()->getTable($name);
            if (!$manager->table_exists($table)) { $manager->create_table($table); }
        }
        upgrade_plugin_savepoint(true, 2026122301, 'local', 'mytlu');
    }
    if ($oldversion < 2026122302) {
        $file = new xmldb_file(__DIR__.'/install.xml');
        if (!$file->loadXMLStructure()) { throw new coding_exception('Unable to load template schema'); }
        $manager = $DB->get_manager();
        foreach (['local_mytlu_tpl','local_mytlu_tplver','local_mytlu_tplcourse','local_mytlu_tplaudit'] as $name) {
            $table = $file->getStructure()->getTable($name);
            if (!$manager->table_exists($table)) { $manager->create_table($table); }
        }
        upgrade_plugin_savepoint(true, 2026122302, 'local', 'mytlu');
    }
    if ($oldversion < 2026122303) {
        $file = new xmldb_file(__DIR__.'/install.xml');
        if (!$file->loadXMLStructure()) { throw new coding_exception('Unable to load local mock schema'); }
        $manager = $DB->get_manager();
        foreach (['local_mytlu_mockrun','local_mytlu_mockmark','local_mytlu_mocktry'] as $name) {
            $table = $file->getStructure()->getTable($name);
            if (!$manager->table_exists($table)) { $manager->create_table($table); }
        }
        upgrade_plugin_savepoint(true, 2026122303, 'local', 'mytlu');
    }
    return true;
}
