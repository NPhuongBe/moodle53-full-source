<?php
namespace local_mytlu\privacy;

defined('MOODLE_INTERNAL') || die();

/** Declares external lookup parameters and user/enrolment data stored through Moodle APIs. */
class provider implements \core_privacy\local\metadata\provider {
    public static function get_metadata(\core_privacy\local\metadata\collection $collection):
            \core_privacy\local\metadata\collection {
        $collection->add_external_location_link('mytlu', [
            'studentcode' => 'privacy:metadata:mytlu:studentcode',
            'token' => 'privacy:metadata:mytlu:token',
        ], 'privacy:metadata:mytlu');
        $collection->add_subsystem_link('core_user', [], 'privacy:metadata:core_user');
        $collection->add_subsystem_link('core_enrol', [], 'privacy:metadata:core_enrol');
        foreach (['local_mytlu_formula', 'local_mytlu_formver', 'local_mytlu_tpl', 'local_mytlu_tplver'] as $table) {
            $collection->add_database_table($table, [
                'userid' => 'privacy:metadata:formula:userid',
                'definition' => 'privacy:metadata:formula:definition',
            ], 'privacy:metadata:formula');
        }
        foreach (['local_mytlu_tplcourse', 'local_mytlu_tplaudit'] as $table) {
            $collection->add_database_table($table, [
                'userid' => 'privacy:metadata:formula:userid',
                'timemodified' => 'privacy:metadata:formula:time',
            ], 'privacy:metadata:formula');
        }
        $collection->add_database_table('local_mytlu_mockrun',[
            'userid'=>'privacy:metadata:mock:actor','payload'=>'privacy:metadata:mock:payload',
            'response'=>'privacy:metadata:mock:response','timecreated'=>'privacy:metadata:formula:time',
        ],'privacy:metadata:mock');
        $collection->add_database_table('local_mytlu_mockmark',[
            'userid'=>'privacy:metadata:mock:student','mark'=>'privacy:metadata:mock:mark',
        ],'privacy:metadata:mock');
        $collection->add_database_table('local_mytlu_mocktry',[
            'userid'=>'privacy:metadata:mock:actor','httpcode'=>'privacy:metadata:mock:response',
        ],'privacy:metadata:mock');
        return $collection;
    }
}
