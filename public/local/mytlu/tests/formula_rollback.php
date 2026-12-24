<?php
// Local-only integration fixtures. Reuses accounts; all fixture writes roll back.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--run-local-rollback') { exit(1); }
define('CLI_SCRIPT', true);
require('D:/LMS/Moodle3113Stage/moodle-5.3-release/config.php');
if ($CFG->wwwroot !== 'http://127.0.0.1:8082') { throw new RuntimeException('Local test only'); }
require_once($CFG->dirroot.'/course/lib.php');
require_once($CFG->libdir.'/gradelib.php');
require_once($CFG->dirroot.'/group/lib.php');
use local_mytlu\formula_service as service;
\core\session\manager::set_user(get_admin());
$check=static function(bool $ok,string $label):void{if(!$ok){throw new RuntimeException('FAIL '.$label);}echo 'PASS ',$label,PHP_EOL;};
$reject=static function(callable $call):bool{try{$call();}catch(InvalidArgumentException $e){return true;}return false;};
$tables=['user','course','enrol','user_enrolments','role_assignments','context','groups','groups_members',
    'grade_items','grade_grades','grade_items_history','grade_grades_history','grade_categories',
    'local_mytlu_formula','local_mytlu_formver','local_mytlu_course'];
$counts=static function()use($DB,$tables):array{$out=[];foreach($tables as $t){$out[$t]=$DB->count_records($t);}return $out;};
$before=$counts();$token=get_config('local_mytlu','encryptedtoken');
$tx=$DB->start_delegated_transaction();$failure=null;$stage='fixtures';
try {
    [$skip,$skipparams]=$DB->get_in_or_equal(array_unique(array_merge(array_keys(get_admins()),[(int)$CFG->siteguest])),SQL_PARAMS_NAMED,'skip',false);
    $students=array_values($DB->get_records_sql("SELECT TOP 2 u.* FROM {user} u WHERE u.deleted=0 AND u.suspended=0 AND u.confirmed=1 AND u.id $skip
        AND EXISTS(SELECT 1 FROM {role_assignments} ra JOIN {role} r ON r.id=ra.roleid WHERE ra.userid=u.id AND r.archetype='student') ORDER BY u.id",$skipparams));
    $teacher=$DB->get_record_sql("SELECT TOP 1 u.* FROM {user} u WHERE u.deleted=0 AND u.suspended=0 AND u.confirmed=1 AND u.id $skip
        AND u.id<>:s1 AND u.id<>:s2
        AND EXISTS(SELECT 1 FROM {role_assignments} ra JOIN {role} r ON r.id=ra.roleid WHERE ra.userid=u.id AND r.archetype='editingteacher') ORDER BY u.id",
        $skipparams+['s1'=>$students[0]->id,'s2'=>$students[1]->id]);
    if(count($students)!==2||!$teacher){throw new RuntimeException('Existing fixture accounts unavailable');}
    $course=create_course((object)['category'=>$DB->get_field_sql('SELECT MIN(id) FROM {course_categories}'),
        'fullname'=>'DQT rollback fixture','shortname'=>'DQT-'.bin2hex(random_bytes(4)), 'visible'=>0,'newsitems'=>0,'groupmode'=>SEPARATEGROUPS]);
    $ctx=context_course::instance($course->id);
    $manual=enrol_get_plugin('manual');$instance=$DB->get_record('enrol',['courseid'=>$course->id,'enrol'=>'manual']);
    if(!$instance){$id=$manual->add_instance($course,['status'=>ENROL_INSTANCE_ENABLED,'customint1'=>0]);$instance=$DB->get_record('enrol',['id'=>$id],'*',MUST_EXIST);}
    $instance->customint1=0;
    $studentrole=(int)$DB->get_field('role','id',['archetype'=>'student'],MUST_EXIST);
    $teacherrole=(int)$DB->get_field('role','id',['archetype'=>'editingteacher'],MUST_EXIST);
    foreach($students as $student){$manual->enrol_user($instance,$student->id,$studentrole);}
    $manual->enrol_user($instance,$teacher->id,$teacherrole);
    $a=new grade_item(['courseid'=>$course->id,'itemtype'=>'manual','itemname'=>'A','gradetype'=>GRADE_TYPE_VALUE,'grademin'=>0,'grademax'=>100],false);$a->insert();
    $b=new grade_item(['courseid'=>$course->id,'itemtype'=>'manual','itemname'=>'B','gradetype'=>GRADE_TYPE_VALUE,'grademin'=>0,'grademax'=>10],false);$b->insert();
    foreach($students as $index=>$student){
        foreach([[$a,$index?0:80],[$b,$index?null:6]] as [$item,$mark]){
            $DB->insert_record('grade_grades',(object)['itemid'=>$item->id,'userid'=>$student->id,'rawgrademax'=>$item->grademax,
                'rawgrademin'=>0,'finalgrade'=>$mark,'hidden'=>0,'excluded'=>0]);
        }
    }
    $DB->set_field('grade_items','needsupdate',0,['courseid'=>$course->id]);
    $input=['maxscore'=>10,'decimals'=>2,'missing'=>'block','rows'=>[
        ['itemid'=>(int)$a->id,'label'=>'Chuyên cần','weight'=>'30'],['itemid'=>(int)$b->id,'label'=>'Kiểm tra','weight'=>'70']]];
    $stage='save and preview';
    $snapshot=static function()use($DB,$course):string{return serialize([$DB->get_records('grade_items',['courseid'=>$course->id],'id'),
        $DB->get_records_sql('SELECT gg.* FROM {grade_grades} gg JOIN {grade_items} gi ON gi.id=gg.itemid WHERE gi.courseid=? ORDER BY gg.id',[$course->id]),
        $DB->count_records('grade_items_history'),$DB->count_records('grade_grades_history')]);};
    $gradesbefore=$snapshot();
    $saved=service::save($course->id,$input,0);$def=$saved->config;
    $preview=service::preview($course->id,$def);
    $results=[];foreach($preview['rows'] as $row){$results[$row['user']->id]=$row['result'];}
    $check($preview['total']===2 && count($preview['rows'])===2,'roster contains active student roles only');
    $check($results[$students[0]->id]['score']===6.6 && $results[$students[1]->id]['score']===null,'preview reads final grades and missing policy');
    $check((int)$saved->revision===1 && count(service::history($course->id))===1,'configuration and revision history saved');
    $check($reject(fn()=>service::save($course->id,$input,0)),'stale revision rejected');
    $saved=service::save($course->id,$input,1);$check((int)$saved->revision===2 && count(service::history($course->id))===2,'version increment audited');
    $check($snapshot()===$gradesbefore,'save and preview do not change gradebook or grade history');
    $bad=$input;$bad['rows'][1]['itemid']=$a->id;$check($reject(fn()=>service::compile($course->id,$bad)),'duplicate source rejected server-side');
    $outside=(int)$DB->get_field_sql('SELECT MIN(id) FROM {grade_items} WHERE courseid<>?',[$course->id]);
    $bad=$input;$bad['rows'][0]['itemid']=$outside;$check($reject(fn()=>service::compile($course->id,$bad)),'cross-course grade source rejected');
    $stage='changed source and flags';
    $DB->set_field('grade_items','grademax',200,['id'=>$a->id]);
    $check($reject(fn()=>service::preview($course->id,$def)),'changed scale invalidates stored formula');
    $DB->set_field('grade_items','grademax',100,['id'=>$a->id]);
    $DB->set_field('grade_items','needsupdate',1,['id'=>$a->id]);
    $check(service::preview($course->id,$def)['rows'][0]['result']['status']==='invalid','dirty grade item blocks calculation');
    $DB->set_field('grade_items','needsupdate',0,['id'=>$a->id]);
    $emptyitem=new grade_item(['courseid'=>$course->id,'itemtype'=>'manual','itemname'=>'Empty source fixture',
        'gradetype'=>GRADE_TYPE_VALUE,'grademin'=>0,'grademax'=>10],false);$emptyitem->insert();
    $emptydef=service::compile($course->id,['maxscore'=>10,'decimals'=>2,'missing'=>'block','rows'=>[
        ['itemid'=>(int)$emptyitem->id,'label'=>'Empty','weight'=>'100']]]);
    $emptyresult=service::preview($course->id,$emptydef);
    $check(count(array_filter($emptyresult['rows'],static fn($r)=>$r['result']['status']==='incomplete'))===2,
        'new empty manual source reports missing grades');
    $check((int)$DB->get_field('grade_items','needsupdate',['id'=>$emptyitem->id])===1&&
        !$DB->record_exists('grade_grades',['itemid'=>$emptyitem->id]),'empty preview neither clears flags nor creates grade records');
    $DB->set_field('grade_grades','excluded',1,['itemid'=>$a->id,'userid'=>$students[0]->id]);
    $r=service::preview($course->id,$def);$byid=[];foreach($r['rows'] as $row){$byid[$row['user']->id]=$row['result'];}
    $check($byid[$students[0]->id]['score']===null && $byid[$students[0]->id]['status']==='invalid','excluded source is not silently zero');
    $DB->set_field('grade_grades','excluded',0,['itemid'=>$a->id,'userid'=>$students[0]->id]);
    $category=new grade_category(['courseid'=>$course->id,'fullname'=>'Nested fixture'],false);$category->insert();
    $catitem=$category->get_grade_item();$DB->set_field('grade_items','categoryid',$category->id,['id'=>$a->id]);
    $bad=$input;$bad['rows'][1]['itemid']=$catitem->id;
    $check($reject(fn()=>service::compile($course->id,$bad)),'category total and descendant overlap rejected');
    $stage='permission and groups';
    $groupid=groups_create_group((object)['courseid'=>$course->id,'name'=>'Allowed fixture group']);
    $check(groups_add_member($groupid,$teacher->id)&&groups_add_member($groupid,$students[0]->id),'fixture group memberships established');
    assign_capability('moodle/site:accessallgroups',CAP_PROHIBIT,$teacherrole,$ctx->id,true);
    assign_capability('moodle/grade:viewhidden',CAP_PROHIBIT,$teacherrole,$ctx->id,true);
    accesslib_clear_all_caches(true);
    \core\session\manager::set_user($teacher);
    $check(has_capability('moodle/grade:viewall',$ctx)&&has_capability('moodle/grade:manage',$ctx),'editing teacher can configure own class');
    $DB->set_field('grade_items','needsupdate',0,['courseid'=>$course->id]);
    $grouped=service::preview($course->id,$def);
    if($grouped['total']!==1||!$grouped['grouped']){echo 'Group debug: ',json_encode(['total'=>$grouped['total'],'grouped'=>$grouped['grouped'],
        'groupmode'=>groups_get_course_groupmode(get_course($course->id)),'groupmode_type'=>gettype(groups_get_course_groupmode(get_course($course->id))),
        'accessall'=>has_capability('moodle/site:accessallgroups',$ctx),'admin'=>is_siteadmin(),
        'groupcount'=>count(groups_get_all_groups($course->id,$teacher->id,$course->groupingid)),
        'members'=>$DB->count_records('groups_members',['groupid'=>$groupid])]),PHP_EOL;}
    $check($grouped['total']===1 && $grouped['grouped'] && (int)$grouped['rows'][0]['user']->id===(int)$students[0]->id,'separate groups restrict preview roster');
    $DB->set_field('grade_grades','hidden',1,['itemid'=>$a->id,'userid'=>$students[0]->id]);
    $r=service::preview($course->id,$def);
    $check($r['rows'][0]['result']['score']===null&&$r['rows'][0]['result']['components'][0]['raw']===null,'hidden per-student grade is not exposed');
    $DB->set_field('grade_items','hidden',1,['id'=>$a->id]);
    $check(!isset(service::items($course->id)[$a->id])&&$reject(fn()=>service::preview($course->id,$def)),'hidden source unavailable without capability');
    $DB->set_field('grade_items','hidden',0,['id'=>$a->id]);
    assign_capability('moodle/grade:manage',CAP_PROHIBIT,$teacherrole,$ctx->id,true);accesslib_clear_all_caches(true);
    \core\session\manager::set_user($teacher);
    $blocked=false;try{service::save($course->id,$input,2);}catch(required_capability_exception $e){$blocked=true;}
    $check($blocked,'view-only grade role cannot save formula');
    \core\session\manager::set_user($students[0]);$blocked=false;
    try{service::preview($course->id,$def);}catch(required_capability_exception $e){$blocked=true;}
    $check($blocked,'student cannot access grade preview');
    \core\session\manager::set_user(get_admin());
    $DB->set_field('user_enrolments','status',ENROL_USER_SUSPENDED,['enrolid'=>$instance->id,'userid'=>$students[1]->id]);
    $check(service::preview($course->id,$def)['total']===1,'suspended enrolments excluded');
    $check($DB->count_records('user')===$before['user'],'no accounts created');
}catch(Throwable $e){$failure=$e;}
\core\session\manager::set_user(get_admin());
try{$tx->rollback(new RuntimeException('Expected DQT rollback'));}catch(RuntimeException $e){if($e->getMessage()!=='Expected DQT rollback'){throw $e;}}
accesslib_clear_all_caches(true);
if($failure){echo 'Failed at: ',$stage,PHP_EOL;throw $failure;}
$check($counts()===$before,'all fixture tables restored by rollback');
$check(get_config('local_mytlu','encryptedtoken')===$token,'API credential unchanged');
echo 'Formula integration checks completed',PHP_EOL;
