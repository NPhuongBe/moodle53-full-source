<?php
if(PHP_SAPI!=='cli'||($argv[1]??'')!=='--run-local-rollback'){exit(1);}
define('DQT_TEMPLATE_TEST',true);require(__DIR__.'/template_fixture.php');
use local_mytlu\formula_templates as templates;
use local_mytlu\formula_service as service;
try{
    $id=(int)$fixtureTemplate->id;$cid=(int)$fixtureCourses[0]->id;$cid2=(int)$fixtureCourses[1]->id;$cid3=(int)$fixtureCourses[2]->id;
    $bad=$fixtureRule;$bad['rows'][1]['weight']='69';$fixtureCheck($fixtureReject(fn()=>templates::definition($bad)),'invalid template sum rejected');
    $bad=$fixtureRule;$bad['rows'][1]['label']='chuyên cần';$fixtureCheck($fixtureReject(fn()=>templates::definition($bad)),'duplicate component label rejected');
    $fixtureCheck($fixtureReject(fn()=>templates::save($id,0,'Stale edit',1,$fixtureRule)),'stale template edit rejected');
    $initial=(string)templates::version($id,1)->definition;
    $counts=$fixtureCounts();$plan=templates::plan($id,1,[$cid,$cid2,$cid]);
    $fixtureCheck(count($plan)===2&&$fixtureCounts()===$counts,'bulk preview is read only and deduplicates classes');
    $expected=array_map(static fn($r)=>$r['state'],$plan);
    $fixtureCheck(templates::apply($id,1,$expected)===2,'one template applied to two classes');
    $fixtureCheck($DB->count_records('local_mytlu_formula')===$fixtureBefore['local_mytlu_formula'],'application does not invent source mappings');
    $audit=$DB->count_records('local_mytlu_tplaudit');
    $expected=array_map(static fn($r)=>$r['state'],templates::plan($id,1,[$cid,$cid2]));
    $fixtureCheck(templates::apply($id,1,$expected)===0&&$DB->count_records('local_mytlu_tplaudit')===$audit,'reapplication is idempotent');
    $input=['templateid'=>$id,'templaterevision'=>1,'maxscore'=>100,'missing'=>'zero','rows'=>[
        ['itemid'=>$fixtureItems[$cid][0],'label'=>'Forged','weight'=>'99'],['itemid'=>$fixtureItems[$cid][1],'label'=>'Forged B','weight'=>'1']]];
    $gradeState=serialize([$DB->get_records('grade_items',['courseid'=>$cid],'id'),$DB->count_records('grade_grades'),$DB->count_records('grade_grades_history')]);
    accesslib_clear_all_caches(true);\core\session\manager::set_user($fixtureTeacher);
    $blocked=false;try{templates::save(0,0,'Forbidden',1,$fixtureRule);}catch(required_capability_exception $e){$blocked=true;}
    $fixtureCheck($blocked,'teacher cannot edit library');
    $blocked=false;try{templates::apply($id,1,$expected);}catch(required_capability_exception $e){$blocked=true;}
    $fixtureCheck($blocked,'teacher cannot bulk apply templates');
    $fixtureCheck($fixtureReject(fn()=>templates::resolve($cid,$id,2)),'assigned version cannot be bypassed');
    $prepared=service::prepare($cid,$input);
    $fixtureCheck($prepared['maxscore']===10&&$prepared['missing']==='block'&&$prepared['components'][0]['weight']===3000&&
        $prepared['components'][0]['label']==='Chuyên cần','posted rule tampering cannot override admin template');
    $saved=service::save($cid,$input,0);
    $fixtureCheck((int)$saved->config['templateid']===$id&&$saved->config['templaterevision']===1,'teacher saves column mappings and pinned template');
    $custom=['maxscore'=>10,'decimals'=>2,'missing'=>'block','rows'=>[['itemid'=>$fixtureItems[$cid3][0],'label'=>'A','weight'=>'100']]];
    $fixtureCheck($fixtureReject(fn()=>service::save($cid3,$custom,0)),'teacher cannot save arbitrary formula in unassigned class');
    $chosen=$input;foreach($chosen['rows'] as $i=>&$row){$row['itemid']=$fixtureItems[$cid3][$i];}unset($row);
    $selected=service::save($cid3,$chosen,0);
    $fixtureCheck((int)$selected->config['templateid']===$id&&!templates::assignment($cid3),'teacher can choose active template in unassigned class');
    $bad=$input;array_pop($bad['rows']);$fixtureCheck($fixtureReject(fn()=>service::prepare($cid,$bad)),'missing source mapping rejected');
    $bad=$input;$bad['rows'][1]['itemid']=$fixtureItems[$cid][0];$fixtureCheck($fixtureReject(fn()=>service::prepare($cid,$bad)),'duplicate source mapping rejected');
    $bad=$input;$bad['rows'][0]['itemid']=$fixtureItems[$cid2][0];$fixtureCheck($fixtureReject(fn()=>service::prepare($cid,$bad)),'source from another class rejected');
    $bad=$saved->config;$bad['components'][0]['weight']=4000;$bad['components'][1]['weight']=6000;
    $fixtureCheck($fixtureReject(fn()=>service::preview($cid,$bad)),'preview rejects modified template weights');
    \core\session\manager::set_user(get_admin());$rule2=$fixtureRule;$rule2['rows'][0]['weight']='40';$rule2['rows'][1]['weight']='60';
    $v2=templates::save($id,1,'Updated fixture',1,$rule2);
    $fixtureCheck((int)$v2->revision===2&&templates::version($id,1)->definition===$initial,'template edit creates immutable new version');
    $fixtureCheck((int)templates::assignment($cid)->templaterevision===1,'editing library does not silently update classes');
    service::preview($cid,$saved->config);$fixtureCheck(true,'old pinned mapping still previews after library edit');
    $expected=array_map(static fn($r)=>$r['state'],templates::plan($id,2,[$cid,$cid2]));
    \core\session\manager::set_user($fixtureTeacher);$saved=service::save($cid,$input,1);
    \core\session\manager::set_user(get_admin());
    $fixtureCheck($fixtureReject(fn()=>templates::apply($id,2,$expected))&&(int)templates::assignment($cid2)->templaterevision===1,'changed mapping aborts entire batch before writes');
    $expected=array_map(static fn($r)=>$r['state'],templates::plan($id,2,[$cid,$cid2]));
    $fixtureCheck(templates::apply($id,2,$expected)===2,'admin explicitly upgrades both class versions');
    $fixtureCheck($fixtureReject(fn()=>service::preview($cid,$saved->config)),'old mapping cannot preview after assigned version changes');
    $fixtureCheck((int)service::load($cid)->revision===2,'applying new version preserves prior mapping and history');
    $input['templaterevision']=2;\core\session\manager::set_user($fixtureTeacher);$saved=service::save($cid,$input,2);
    $fixtureCheck($saved->config['components'][0]['weight']===4000,'remapping uses newly applied admin weights');
    \core\session\manager::set_user(get_admin());templates::save($id,2,'Archived fixture',0,$rule2);
    $fixtureCheck($fixtureReject(fn()=>templates::plan($id,3,[$cid3])),'archived template cannot be newly applied');
    $fixtureCheck($fixtureReject(fn()=>templates::resolve($cid3,$id,3)),'unassigned class cannot newly select archived template');
    \core\session\manager::set_user($fixtureTeacher);$saved=service::save($cid,$input,3);service::preview($cid,$saved->config);
    $fixtureCheck(true,'existing pinned version remains usable after archive');
    $fixtureCheck(serialize([$DB->get_records('grade_items',['courseid'=>$cid],'id'),$DB->count_records('grade_grades'),$DB->count_records('grade_grades_history')])===$gradeState,'template application mapping and preview leave gradebook unchanged');
    $fixtureCheck($DB->count_records('user')===$fixtureBefore['user']&&$DB->count_records('user_enrolments')===$fixtureBefore['user_enrolments'],'no accounts or enrolments created');
}catch(Throwable $e){$fixtureFailure=$e;}
$fixtureFinish();if($fixtureFailure){throw $fixtureFailure;}
echo 'Template integration checks completed',PHP_EOL;
