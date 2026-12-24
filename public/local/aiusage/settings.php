<?php
defined('MOODLE_INTERNAL') || die();
if($hassiteconfig){
    $ADMIN->add('localplugins',new admin_externalpage('local_aiusage_policies','Quy định AI mẫu',new moodle_url('/local/aiusage/policies.php'),'moodle/site:config'));
    $ADMIN->add('localplugins',new admin_externalpage('local_aiusage_reports','Khai báo AI và báo cáo minh chứng',new moodle_url('/local/aiusage/index.php'),'moodle/site:config'));
}
