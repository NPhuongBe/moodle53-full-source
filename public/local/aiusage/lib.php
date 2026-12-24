<?php
defined('MOODLE_INTERNAL') || die();
function local_aiusage_extend_settings_navigation(settings_navigation $navigation,context $context): void {
    global $COURSE;
    if($COURSE->id<=SITEID||!isloggedin()||isguestuser()){return;}
    $ctx=context_course::instance($COURSE->id);
    if(!is_enrolled($ctx)||(!has_capability('mod/assign:grade',$ctx)&&!has_capability('mod/assign:submit',$ctx))){if(!is_siteadmin()){return;}}
    $node=$navigation->find('courseadmin',navigation_node::TYPE_COURSE);
    if($node){$node->add('Quy định AI và khai báo',new moodle_url('/local/aiusage/index.php',['courseid'=>$COURSE->id]),navigation_node::TYPE_SETTING,null,'local_aiusage');}
}
