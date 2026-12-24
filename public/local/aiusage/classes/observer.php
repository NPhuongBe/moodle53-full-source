<?php
namespace local_aiusage;
defined('MOODLE_INTERNAL') || die();
final class observer {
    public static function submitted(\mod_assign\event\assessable_submitted $event): void {
        service::finalize((int)$event->objectid);
    }
    public static function module_deleted(\core\event\course_module_deleted $event): void {
        global $DB;$other=$event->other;
        if(($other['modulename']??'')==='assign'&&!empty($other['instanceid'])){$DB->delete_records('local_aiusage_rule',['assignmentid'=>(int)$other['instanceid']]);}
    }
}
