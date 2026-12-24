<?php
// This file is part of Moodle - https://moodle.org/
namespace local_deptdashboard\privacy;
defined('MOODLE_INTERNAL') || die();

/** Personal data of annotation authors and evidence authors/reviewers. */
class provider implements \core_privacy\local\metadata\provider,
        \core_privacy\local\request\plugin\provider, \core_privacy\local\request\core_userlist_provider {
    public static function get_metadata(\core_privacy\local\metadata\collection $collection): \core_privacy\local\metadata\collection {
        foreach (['local_deptdash_lognote','local_deptdash_notever'] as $table) {
            $collection->add_database_table($table, ['editorid' => 'privacy:actor', 'body' => 'privacy:actor',
                'timecreated' => 'privacy:actor'], 'privacy:tt83');
        }
        $collection->add_database_table('local_deptdash_tt83', ['userid' => 'privacy:actor',
            'reviewerid' => 'privacy:actor', 'title' => 'privacy:actor', 'reviewnote' => 'privacy:actor'], 'privacy:tt83');
        return $collection;
    }

    public static function get_contexts_for_userid(int $userid): \core_privacy\local\request\contextlist {
        global $DB;
        $list = new \core_privacy\local\request\contextlist();
        if ($DB->record_exists('local_deptdash_lognote', ['editorid' => $userid]) ||
                $DB->record_exists('local_deptdash_notever', ['editorid' => $userid]) ||
                $DB->record_exists_select('local_deptdash_tt83', 'userid = :author OR reviewerid = :reviewer',
                    ['author' => $userid, 'reviewer' => $userid])) {
            $list->add_system_context();
        }
        return $list;
    }

    public static function get_users_in_context(\core_privacy\local\request\userlist $userlist): void {
        if ($userlist->get_context()->contextlevel !== CONTEXT_SYSTEM) { return; }
        foreach (['local_deptdash_lognote' => ['editorid'], 'local_deptdash_notever' => ['editorid'],
                'local_deptdash_tt83' => ['userid','reviewerid']] as $table => $fields) {
            foreach ($fields as $field) {
                $userlist->add_from_sql($field, "SELECT $field FROM {{$table}} WHERE $field > 0", []);
            }
        }
    }

    public static function export_user_data(\core_privacy\local\request\approved_contextlist $contextlist): void {
        global $DB;
        if (!in_array(\context_system::instance()->id, $contextlist->get_contextids())) { return; }
        $userid = (int)$contextlist->get_user()->id;
        $writer = \core_privacy\local\request\writer::with_context(\context_system::instance());
        foreach (['local_deptdash_lognote','local_deptdash_notever'] as $table) {
            $writer->export_data(['TT83', $table], (object)['records' => array_values($DB->get_records($table, ['editorid' => $userid]))]);
        }
        $writer->export_data(['TT83', 'evidence'], (object)['records' => array_values($DB->get_records_select(
            'local_deptdash_tt83', 'userid = :author OR reviewerid = :reviewer', ['author' => $userid, 'reviewer' => $userid]))]);
    }

    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context->contextlevel !== CONTEXT_SYSTEM) { return; }
        foreach (['local_deptdash_lognote','local_deptdash_notever','local_deptdash_tt83'] as $table) {
            $DB->delete_records($table);
        }
    }

    public static function delete_data_for_user(\core_privacy\local\request\approved_contextlist $contextlist): void {
        if (in_array(\context_system::instance()->id, $contextlist->get_contextids())) {
            self::anonymise((int)$contextlist->get_user()->id);
        }
    }

    public static function delete_data_for_users(\core_privacy\local\request\approved_userlist $userlist): void {
        if ($userlist->get_context()->contextlevel !== CONTEXT_SYSTEM) { return; }
        foreach ($userlist->get_userids() as $userid) { self::anonymise((int)$userid); }
    }

    private static function anonymise(int $userid): void {
        global $DB;
        if ($userid <= 0) { return; }
        $tx = $DB->start_delegated_transaction();
        foreach (['local_deptdash_lognote','local_deptdash_notever'] as $table) {
            $DB->set_field($table, 'body', '', ['editorid' => $userid]);
            $DB->set_field($table, 'editorid', 0, ['editorid' => $userid]);
        }
        // Evidence payloads contain only aggregate metrics/config booleans, no actor identity.
        $DB->set_field_select('local_deptdash_tt83', 'reviewnote', '', 'userid = :author OR reviewerid = :reviewer',
            ['author' => $userid, 'reviewer' => $userid]);
        $DB->set_field('local_deptdash_tt83', 'title', 'Hồ sơ đã ẩn danh người lập', ['userid' => $userid]);
        $DB->set_field('local_deptdash_tt83', 'userid', 0, ['userid' => $userid]);
        $DB->set_field('local_deptdash_tt83', 'reviewerid', 0, ['reviewerid' => $userid]);
        $tx->allow_commit();
    }
}
