<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace auth_tlusso\privacy;
defined('MOODLE_INTERNAL') || die();

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/** Export and erase Microsoft identity links in the user's context. */
class provider implements \core_privacy\local\metadata\provider,
        \core_privacy\local\request\plugin\provider, \core_privacy\local\request\core_userlist_provider {
    public static function get_metadata(collection $collection): collection {
        $fields = [];
        foreach (['userid', 'tenantid', 'objectid', 'email', 'timecreated'] as $field) {
            $fields[$field] = 'privacy:metadata:' . $field;
        }
        $collection->add_database_table('auth_tlusso_link', $fields, 'privacy:metadata:link');
        $collection->add_external_location_link('microsoft', ['code' => 'privacy:metadata:code'],
            'privacy:metadata:microsoft');
        return $collection;
    }

    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $list->add_from_sql('SELECT ctx.id FROM {context} ctx JOIN {auth_tlusso_link} l ON l.userid=ctx.instanceid
            WHERE ctx.contextlevel=:level AND l.userid=:userid', ['level' => CONTEXT_USER, 'userid' => $userid]);
        return $list;
    }

    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if ($context instanceof \context_user) {
            $userlist->add_from_sql('userid', 'SELECT userid FROM {auth_tlusso_link} WHERE userid=?', [$context->instanceid]);
        }
    }

    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_user && (int)$context->instanceid === (int)$contextlist->get_user()->id) {
                $records = $DB->get_records('auth_tlusso_link', ['userid' => $context->instanceid], '',
                    'id,tenantid,objectid,email,timecreated');
                writer::with_context($context)->export_data([get_string('pluginname', 'auth_tlusso')],
                    (object)['links' => array_values($records)]);
            }
        }
    }

    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($context instanceof \context_user) {
            $DB->delete_records('auth_tlusso_link', ['userid' => $context->instanceid]);
        }
    }

    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_user && (int)$context->instanceid === (int)$contextlist->get_user()->id) {
                self::delete_data_for_all_users_in_context($context);
            }
        }
    }

    public static function delete_data_for_users(approved_userlist $userlist) {
        $context = $userlist->get_context();
        if ($context instanceof \context_user && in_array($context->instanceid, $userlist->get_userids())) {
            self::delete_data_for_all_users_in_context($context);
        }
    }
}
