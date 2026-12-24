<?php
if(PHP_SAPI!=='cli'||($argv[1]??'')!=='--run-local-rollback'){exit(1);}
define('DQT_MOCK_TEST',true);require(__DIR__.'/mock_fixture.php');
use local_mytlu\mock_service as mock;
try{
    $ids=[(int)$mockStudents[0]->id,(int)$mockStudents[1]->id];$source=mock::candidates($mockCourseId);
    $fixtureCheck(count(array_filter($source['rows'],static fn($r)=>$r['reason']===''))===2&&$source['total']===3,'only complete learners are eligible');
    $fixtureCheck($fixtureReject(fn()=>mock::prepare($mockCourseId,[(int)$mockStudents[2]->id],'success',1)),'missing grade cannot be sent');
    $fixtureCheck($fixtureReject(fn()=>mock::prepare($mockCourseId,[$ids[0],$ids[0]],'success',1)),'duplicate selected learner rejected');
    $fixtureCheck($fixtureReject(fn()=>mock::prepare($mockCourseId,$ids,'real',1)),'unknown receiver scenario rejected');
    $fixtureCheck($fixtureReject(fn()=>mock::prepare($mockCourseId,$ids,'success',0)),'stale formula version rejected at preview');
    $run=mock::prepare($mockCourseId,$ids,'success',1);$payload=json_decode($run->payload,true);
    $fixtureCheck($payload['environment']==='local-mock'&&count($payload['items'])===2&&$payload['items'][0]['mark']===7.3,'packet contains reviewed local DQT results');
    $fixtureCheck($DB->count_records('local_mytlu_mockmark')===$mockBefore['local_mytlu_mockmark']&&
        !$DB->record_exists('local_mytlu_mocktry',['runid'=>$run->id]),'packet preview has not delivered marks');
    $bad=$payload;$bad['environment']='production';$reply=mock::receive($run->id,json_encode($bad));
    $fixtureCheck($reply['httpcode']===400&&$DB->get_field('local_mytlu_mockrun','status',['id'=>$run->id])==='preview','modified packet is rejected without consuming request');
    $reply=mock::receive($run->id,$run->payload);
    $fixtureCheck($reply['httpcode']===200&&$reply['body']['response']['accepted']===2,'receiver accepts two complete marks');
    $ledger=serialize($DB->get_records('local_mytlu_mockmark',['courseid'=>$mockCourseId],'id'));
    $again=mock::receive($run->id,$run->payload);
    $fixtureCheck($again['body']['replayed']&&$again['body']['response']===$reply['body']['response']&&
        serialize($DB->get_records('local_mytlu_mockmark',['courseid'=>$mockCourseId],'id'))===$ledger,'same request replays exact response without duplicate ledger writes');
    $fixtureCheck(count(mock::attempts($run->id))===3,'tamper acceptance and replay are all audited');
    $locked=mock::prepare($mockCourseId,$ids,'locked',1);$r=mock::receive($locked->id,$locked->payload);
    $fixtureCheck($r['httpcode']===200&&$r['body']['response']['rejected']===2&&
        serialize($DB->get_records('local_mytlu_mockmark',['courseid'=>$mockCourseId],'id'))===$ledger,'simulated locked grades reject per learner without ledger changes');
    $mixed=mock::prepare($mockCourseId,$ids,'mixed',1);$r=mock::receive($mixed->id,$mixed->payload);
    $fixtureCheck($r['body']['response']['accepted']===1&&$r['body']['response']['rejected']===1,'partial acceptance returns individual outcomes');
    $ledger=serialize($DB->get_records('local_mytlu_mockmark',['courseid'=>$mockCourseId],'id'));
    $fail=mock::prepare($mockCourseId,$ids,'unavailable',1);$r=mock::receive($fail->id,$fail->payload);
    $fixtureCheck($r['httpcode']===503&&serialize($DB->get_records('local_mytlu_mockmark',['courseid'=>$mockCourseId],'id'))===$ledger,'simulated 503 does not write receiver marks');
    $fixtureCheck(mock::receive($fail->id,$fail->payload)['body']['replayed'],'repeated failed request is also idempotent');
    $changed=mock::prepare($mockCourseId,$ids,'success',1);
    $DB->set_field('grade_grades','finalgrade',9,['itemid'=>$fixtureItems[$mockCourseId][0],'userid'=>$ids[0]]);
    $r=mock::receive($changed->id,$changed->payload);
    $fixtureCheck($r['httpcode']===409&&serialize($DB->get_records('local_mytlu_mockmark',['courseid'=>$mockCourseId],'id'))===$ledger,'source grade change blocks stale packet');
    $DB->set_field('grade_grades','finalgrade',8,['itemid'=>$fixtureItems[$mockCourseId][0],'userid'=>$ids[0]]);
    $changed=mock::prepare($mockCourseId,$ids,'success',1);\local_mytlu\formula_service::save($mockCourseId,$mockInput,1);
    $fixtureCheck(mock::receive($changed->id,$changed->payload)['httpcode']===409,'formula revision change blocks stale packet');
    $oldroot=$CFG->wwwroot;$CFG->wwwroot='https://example.invalid';
    try{$fixtureCheck($fixtureReject(fn()=>mock::guard($mockCourseId)),'nonlocal site cannot enable mock delivery');}finally{$CFG->wwwroot=$oldroot;}
    accesslib_clear_all_caches(true);\core\session\manager::set_user($fixtureTeacher);
    $denied=false;try{mock::run($run->id);}catch(moodle_exception $e){$denied=true;}$fixtureCheck($denied,'teacher cannot open another sender packet');
    $own=mock::prepare($mockCourseId,$ids,'success',2);
    $fixtureCheck(count(mock::history($mockCourseId))===1,'teacher history contains own requests only');
    require_once($CFG->dirroot.'/group/lib.php');$group=groups_create_group((object)['courseid'=>$mockCourseId,'name'=>'Mock allowed group']);
    groups_add_member($group,$fixtureTeacher->id);groups_add_member($group,$ids[0]);
    $DB->set_field('course','groupmode',SEPARATEGROUPS,['id'=>$mockCourseId]);
    assign_capability('moodle/site:accessallgroups',CAP_PROHIBIT,$fixtureTeacherRole,$mockContext->id,true);
    accesslib_clear_all_caches(true);\core\session\manager::set_user($fixtureTeacher);
    $fixtureCheck(mock::candidates($mockCourseId)['total']===1,'separate groups limit eligible roster');
    $denied=false;try{mock::run($own->id);}catch(moodle_exception $e){$denied=true;}$fixtureCheck($denied,'history payload respects current group membership');
    $fixtureCheck($fixtureReject(fn()=>mock::prepare($mockCourseId,[$ids[1]],'success',2)),'out-of-group selection cannot be forged');
    $own=mock::prepare($mockCourseId,[$ids[0]],'success',2);
    assign_capability('moodle/grade:viewhidden',CAP_PROHIBIT,$fixtureTeacherRole,$mockContext->id,true);
    $DB->set_field('grade_grades','hidden',1,['itemid'=>$fixtureItems[$mockCourseId][0],'userid'=>$ids[0]]);
    accesslib_clear_all_caches(true);\core\session\manager::set_user($fixtureTeacher);
    $denied=false;try{mock::run($own->id);}catch(moodle_exception $e){$denied=true;}$fixtureCheck($denied,'newly hidden source blocks access to packet marks');
    $DB->set_field('grade_grades','hidden',0,['itemid'=>$fixtureItems[$mockCourseId][0],'userid'=>$ids[0]]);
    \core\session\manager::set_user($mockStudents[0]);$denied=false;
    try{mock::guard($mockCourseId);}catch(required_capability_exception $e){$denied=true;}$fixtureCheck($denied,'student cannot use mock receiver');
    \core\session\manager::set_user(get_admin());
    $fixtureCheck($mockGradeSnapshot()===$mockOriginalGrades,'mock preparation delivery and responses leave Moodle grades unchanged');
    $fixtureCheck($DB->count_records('user')===$fixtureBefore['user'],'no accounts created');
}catch(Throwable $e){$fixtureFailure=$e;}
$mockFinish();if($fixtureFailure){throw $fixtureFailure;}echo 'Mock receiver integration checks completed',PHP_EOL;
