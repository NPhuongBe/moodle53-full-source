<?php
// Shared CLI-only rollback fixture. Never creates accounts or calls external services.
if(PHP_SAPI!=='cli'||!defined('DQT_TEMPLATE_TEST')){exit(1);}
define('CLI_SCRIPT',true);
require('D:/LMS/Moodle3113Stage/moodle-5.3-release/config.php');
if($CFG->wwwroot!=='http://127.0.0.1:8082'){throw new RuntimeException('Local test only');}
require_once($CFG->dirroot.'/course/lib.php');require_once($CFG->libdir.'/gradelib.php');
\core\session\manager::set_user(get_admin());
$fixtureTables=['user','course','enrol','user_enrolments','role_assignments','context','grade_items','grade_grades',
    'grade_items_history','grade_grades_history','local_mytlu_formula','local_mytlu_formver','local_mytlu_tpl',
    'local_mytlu_tplver','local_mytlu_tplcourse','local_mytlu_tplaudit','local_mytlu_course'];
$fixtureCounts=static function()use($DB,$fixtureTables):array{$out=[];foreach($fixtureTables as $t){$out[$t]=$DB->count_records($t);}return $out;};
$fixtureBefore=$fixtureCounts();$fixtureToken=get_config('local_mytlu','encryptedtoken');
$fixtureTx=$DB->start_delegated_transaction();$fixtureFailure=null;
register_shutdown_function(static function()use($fixtureTx):void{
    if(!$fixtureTx->is_disposed()){
        try{$fixtureTx->rollback(new RuntimeException('Unexpected fixture exit'));}catch(RuntimeException $e){ /* Rollback always throws. */ }
        echo 'FAIL unexpected exit before fixture checks completed',PHP_EOL;exit(2);
    }
});
$fixtureCheck=static function(bool $ok,string $label):void{if(!$ok){throw new RuntimeException('FAIL '.$label);}echo 'PASS ',$label,PHP_EOL;};
$fixtureReject=static function(callable $call):bool{try{$call();}catch(InvalidArgumentException $e){return true;}return false;};
$fixtureFinish=static function()use($fixtureTx,$fixtureCheck,$fixtureCounts,$fixtureBefore,$fixtureToken):void{
    \core\session\manager::set_user(get_admin());
    try{$fixtureTx->rollback(new RuntimeException('Expected template rollback'));}catch(RuntimeException $e){if($e->getMessage()!=='Expected template rollback'){throw $e;}}
    accesslib_clear_all_caches(true);
    $fixtureCheck($fixtureCounts()===$fixtureBefore,'all template fixtures rolled back');
    $fixtureCheck(get_config('local_mytlu','encryptedtoken')===$fixtureToken,'API credential unchanged');
};
try{
    $fixtureCandidates=$DB->get_records_sql("SELECT TOP 30 u.* FROM {user} u WHERE u.deleted=0 AND u.suspended=0 AND u.confirmed=1
        AND EXISTS(SELECT 1 FROM {role_assignments} ra JOIN {role} r ON r.id=ra.roleid WHERE ra.userid=u.id AND r.archetype='editingteacher') ORDER BY u.id");
    $fixtureTeacher=null;
    foreach($fixtureCandidates as $candidate){if((int)$candidate->id!==(int)$CFG->siteguest&&!is_siteadmin($candidate)&&
        !has_capability('moodle/site:config',context_system::instance(),$candidate)){$fixtureTeacher=$candidate;break;}}
    if(!$fixtureTeacher){throw new RuntimeException('Existing editing teacher unavailable');}
    $fixtureCourses=[];$fixtureItems=[];
    $fixtureTeacherRole=(int)$DB->get_field('role','id',['archetype'=>'editingteacher'],MUST_EXIST);
    for($i=0;$i<3;$i++){
        $c=create_course((object)['category'=>$DB->get_field_sql('SELECT MIN(id) FROM {course_categories}'),'fullname'=>'Template rollback fixture '.$i,
            'shortname'=>'DQT-TPL-'.bin2hex(random_bytes(4)),'visible'=>1,'newsitems'=>0]);
        $fixtureCourses[]=$c;role_assign($fixtureTeacherRole,$fixtureTeacher->id,context_course::instance($c->id)->id);
        $fixtureItems[$c->id]=[];
        foreach(['A','B'] as $name){$item=new grade_item(['courseid'=>$c->id,'itemtype'=>'manual','itemname'=>$name,'gradetype'=>GRADE_TYPE_VALUE,'grademax'=>10,'grademin'=>0],false);$item->insert();$fixtureItems[$c->id][]=(int)$item->id;}
    }
    $fixtureRule=['maxscore'=>10,'decimals'=>2,'missing'=>'block','rows'=>[['label'=>'Chuyên cần','weight'=>'30'],['label'=>'Kiểm tra','weight'=>'70']]];
    $fixtureTemplate=\local_mytlu\formula_templates::save(0,0,'Template fixture',1,$fixtureRule);
}catch(Throwable $e){$fixtureFinish();throw $e;}
