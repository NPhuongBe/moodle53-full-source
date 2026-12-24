<?php
namespace local_aiusage\privacy;
defined('MOODLE_INTERNAL') || die();
class provider implements \core_privacy\local\metadata\provider {
    public static function get_metadata(\core_privacy\local\metadata\collection $collection): \core_privacy\local\metadata\collection {
        foreach(['local_aiusage_policy','local_aiusage_polver','local_aiusage_rule','local_aiusage_audit'] as $t){
            $collection->add_database_table($t,['userid'=>'privacy:actor'],'privacy:metadata');
        }
        $collection->add_database_table('local_aiusage_decl',['userid'=>'privacy:student','tool'=>'privacy:declaration','purpose'=>'privacy:declaration','scope'=>'privacy:declaration','verification'=>'privacy:declaration','evidence'=>'privacy:declaration'],'privacy:metadata');
        $collection->add_database_table('local_aiusage_declver',['userid'=>'privacy:actor','snapshot'=>'privacy:declaration'],'privacy:metadata');
        $collection->add_database_table('local_aiusage_review',['userid'=>'privacy:actor','comment'=>'privacy:comment'],'privacy:metadata');
        $collection->add_database_table('local_aiusage_reply',['userid'=>'privacy:student','body'=>'privacy:comment'],'privacy:metadata');
        return $collection;
    }
}
