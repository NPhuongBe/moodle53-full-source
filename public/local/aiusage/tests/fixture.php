<?php
if(PHP_SAPI!=='cli'||!defined('AIUSAGE_LOCAL_TEST')){exit(1);}
define('CLI_SCRIPT',true);require('D:/LMS/Moodle3113Stage/moodle-5.3-release/config.php');
if($CFG->wwwroot!=='http://127.0.0.1:8082'){throw new RuntimeException('Local fixture only');}
require_once($CFG->dirroot.'/course/lib.php');require_once($CFG->dirroot.'/group/lib.php');
\core\session\manager::set_user(get_admin());
$aiTables=['user','course','course_categories','course_modules','course_sections','context','enrol','user_enrolments','role_assignments',
    'grade_items','grade_grades','grade_grades_history','groups','groups_members','assign','assign_submission','assign_user_flags','assignsubmission_onlinetext',
    'local_aiusage_policy','local_aiusage_polver','local_aiusage_rule','local_aiusage_decl','local_aiusage_declver','local_aiusage_review','local_aiusage_reply','local_aiusage_audit'];
$aiCounts=static function()use($DB,$aiTables):array{$r=[];foreach($aiTables as $t){$r[$t]=$DB->count_records($t);}return $r;};
$aiBefore=$aiCounts();$aiToken=get_config('local_mytlu','encryptedtoken');$aiTx=$DB->start_delegated_transaction();$aiFailure=null;
$aiCheck=static function(bool $ok,string $label):void{if(!$ok){throw new RuntimeException('FAIL '.$label);}echo 'PASS ',$label,PHP_EOL;};
$aiReject=static function(callable $f):bool{try{$f();}catch(moodle_exception $e){return true;}return false;};
$aiFinish=static function()use($aiTx,$aiCheck,$aiCounts,$aiBefore,$aiToken):void{
    \core\session\manager::set_user(get_admin());
    try{$aiTx->rollback(new RuntimeException('Expected AI usage rollback'));}catch(RuntimeException $e){if($e->getMessage()!=='Expected AI usage rollback'){throw $e;}}
    accesslib_clear_all_caches(true);$aiCheck($aiCounts()===$aiBefore,'all AI workflow fixtures rolled back');$aiCheck(get_config('local_mytlu','encryptedtoken')===$aiToken,'API credential unchanged');
};
register_shutdown_function(static function()use($aiTx):void{if(!$aiTx->is_disposed()){
    try{$aiTx->rollback(new RuntimeException('Unexpected AI test exit'));}catch(RuntimeException $e){}
    echo 'FAIL fixture exited before completing checks',PHP_EOL;exit(2);
}});
try{
    $aiCandidates=$DB->get_records_sql("SELECT TOP 30 u.* FROM {user} u WHERE u.deleted=0 AND u.suspended=0 AND u.confirmed=1
        AND EXISTS(SELECT 1 FROM {role_assignments} ra JOIN {role} r ON r.id=ra.roleid WHERE ra.userid=u.id AND r.archetype='editingteacher') ORDER BY u.id");
    $aiTeacher=null;foreach($aiCandidates as $u){if(!is_siteadmin($u)&&(int)$u->id!==(int)$CFG->siteguest&&!has_capability('moodle/site:config',context_system::instance(),$u)){$aiTeacher=$u;break;}}
    if(!$aiTeacher){throw new RuntimeException('Existing teacher unavailable');}
    [$skip,$params]=$DB->get_in_or_equal(array_unique(array_merge(array_keys(get_admins()),[(int)$CFG->siteguest,(int)$aiTeacher->id])),SQL_PARAMS_NAMED,'aiskip',false);
    $aiStudents=array_values($DB->get_records_sql("SELECT TOP 3 u.* FROM {user} u WHERE u.deleted=0 AND u.suspended=0 AND u.confirmed=1 AND u.id $skip
        AND EXISTS(SELECT 1 FROM {role_assignments} ra JOIN {role} r ON r.id=ra.roleid WHERE ra.userid=u.id AND r.archetype='student') ORDER BY u.id",$params));
    if(count($aiStudents)!==3){throw new RuntimeException('Existing student fixtures unavailable');}
    $aiCourse=create_course((object)['category'=>$DB->get_field_sql('SELECT MIN(id) FROM {course_categories}'),'fullname'=>'AI workflow rollback fixture','shortname'=>'AI-FIX-'.bin2hex(random_bytes(4)),'visible'=>1,'newsitems'=>0]);
    $aiTeacherRole=(int)$DB->get_field('role','id',['archetype'=>'editingteacher'],MUST_EXIST);$aiStudentRole=(int)$DB->get_field('role','id',['archetype'=>'student'],MUST_EXIST);
    $aiManual=enrol_get_plugin('manual');$aiEnrol=$DB->get_record('enrol',['courseid'=>$aiCourse->id,'enrol'=>'manual']);
    if(!$aiEnrol){$eid=$aiManual->add_instance($aiCourse,['status'=>ENROL_INSTANCE_ENABLED,'customint1'=>0]);$aiEnrol=$DB->get_record('enrol',['id'=>$eid],'*',MUST_EXIST);}
    $aiEnrol->customint1=0;$aiManual->enrol_user($aiEnrol,$aiTeacher->id,$aiTeacherRole);
    foreach($aiStudents as $s){$aiManual->enrol_user($aiEnrol,$s->id,$aiStudentRole);}
    $aiAssign=\local_aiusage\pilot::create($aiCourse,'AI workflow fixture');$aiAid=(int)$aiAssign->get_instance()->id;$aiCmid=(int)$aiAssign->get_course_module()->id;
    $aiPolicy=\local_aiusage\service::save_policy(0,0,'AI fixture policy','limited','Quy định thử: được AI gợi ý, phải tự kiểm chứng và khai báo.',1);
    \local_aiusage\service::apply($aiAid,(int)$aiPolicy->id,1,'0');
    $aiAssign=\local_aiusage\service::assignment($aiAid);
    $aiData=static function(int $uid,string $used='yes',bool $ack=true)use($aiAid,$aiPolicy):stdClass{
        $assign=\local_aiusage\service::assignment($aiAid);$s=$assign->get_user_submission($uid,true);$d=\local_aiusage\service::declaration((int)$s->id);$rule=\local_aiusage\service::rule($aiAid);
        return (object)['userid'=>$uid,'onlinetext_editor'=>['text'=>'Synthetic local fixture content; not a real learner submission.','format'=>FORMAT_PLAIN,'itemid'=>0],
            'aiusage_used'=>$used,'aiusage_ack'=>$ack?1:0,'aiusage_policyid'=>$rule->policyid,'aiusage_policyrevision'=>$rule->policyrevision,'aiusage_declrevision'=>$d->revision??0,
            'aiusage_tool'=>'Công cụ thử','aiusage_purpose'=>'Gợi ý dàn ý','aiusage_scope'=>'Đoạn mở đầu','aiusage_verification'=>'Tự đối chiếu tài liệu','aiusage_evidence'=>'Minh chứng mô phỏng'];
    };
    $aiSubmit=static function(stdClass $student,string $used='yes',?string $tool=null)use($aiData,$aiAid):stdClass{
        \core\session\manager::set_user($student);$assign=\local_aiusage\service::assignment($aiAid);$notices=[];
        $input=$aiData((int)$student->id,$used);if($tool!==null){$input->aiusage_tool=$tool;}
        if(!$assign->save_submission($input,$notices)){throw new RuntimeException('Fixture draft save failed: '.implode(' / ',$notices));}
        if(!$assign->submit_for_grading((object)[],[])){throw new RuntimeException('Fixture submission failed');}
        $s=$assign->get_user_submission($student->id,false);
        // The outer test transaction buffers real events. Invoke the registered observer explicitly.
        \local_aiusage\observer::submitted(\mod_assign\event\assessable_submitted::create_from_submission($assign,$s,false));
        return \local_aiusage\service::declaration((int)$s->id);
    };
}catch(Throwable $e){$aiFinish();throw $e;}
