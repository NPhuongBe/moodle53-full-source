<?php
if(PHP_SAPI!=='cli'||!in_array($argv[1]??'',['mapping','editor','plan','picker'],true)){exit(1);}
define('DQT_TEMPLATE_TEST',true);require(__DIR__.'/template_fixture.php');
try{
    $fixtureMode=$argv[1];$fixtureCid=(int)$fixtureCourses[0]->id;$fixtureTid=(int)$fixtureTemplate->id;
    $_SERVER['REQUEST_METHOD']='GET';$_GET=[];$_POST=[];
    if($fixtureMode==='mapping'){
        // require_login(course) also requires enrolment, beyond the gradebook capability checks.
        $fixtureManual=enrol_get_plugin('manual');
        $fixtureEnrol=$DB->get_record('enrol',['courseid'=>$fixtureCid,'enrol'=>'manual']);
        if(!$fixtureEnrol){$fixtureEnrolId=$fixtureManual->add_instance($fixtureCourses[0],['status'=>ENROL_INSTANCE_ENABLED,'customint1'=>0]);
            $fixtureEnrol=$DB->get_record('enrol',['id'=>$fixtureEnrolId],'*',MUST_EXIST);}
        $fixtureEnrol->customint1=0;$fixtureManual->enrol_user($fixtureEnrol,$fixtureTeacher->id,$fixtureTeacherRole);
        $fixturePlan=\local_mytlu\formula_templates::plan($fixtureTid,1,[$fixtureCid]);
        \local_mytlu\formula_templates::apply($fixtureTid,1,array_map(static fn($r)=>$r['state'],$fixturePlan));
        accesslib_clear_all_caches(true);\core\session\manager::set_user($fixtureTeacher);
        $_SERVER['REQUEST_METHOD']='POST';$_GET=['courseid'=>$fixtureCid];
        $_POST=['courseid'=>$fixtureCid,'template'=>$fixtureTid.':1','sesskey'=>sesskey(),'action'=>'preview','itemid'=>$fixtureItems[$fixtureCid],
            'maxscore'=>100,'missing'=>'zero','partlabel'=>['Forged','B'],'weight'=>['99','1']];$fixtureFile='formula';
    }else if($fixtureMode==='editor'){$_GET=['edit'=>1,'id'=>$fixtureTid];$fixtureFile='templates';}
    else if($fixtureMode==='plan'){
        $_SERVER['REQUEST_METHOD']='POST';$_POST=['action'=>'plan','sesskey'=>sesskey(),'templateid'=>0,'templaterevision'=>999,'templatechoice'=>$fixtureTid.':1',
            'courseids'=>[$fixtureCourses[0]->id,$fixtureCourses[1]->id]];$fixtureFile='template_apply';
    }else{$_GET=['search'=>(string)$fixtureCid,'templateid'=>$fixtureTid];$fixtureFile='template_apply';}
    $_REQUEST=$_POST+$_GET;$_SERVER['SCRIPT_NAME']='/local/mytlu/'.$fixtureFile.'.php';$_SERVER['PHP_SELF']=$_SERVER['SCRIPT_NAME'];$_SERVER['REQUEST_URI']=$_SERVER['SCRIPT_NAME'];
    ob_start();require($CFG->dirroot.'/local/mytlu/'.$fixtureFile.'.php');$fixtureHtml=ob_get_clean();
    $fixtureDom=new DOMDocument();@$fixtureDom->loadHTML('<?xml encoding="UTF-8">'.$fixtureHtml);$fixtureXpath=new DOMXPath($fixtureDom);
    if($fixtureMode==='mapping'){
        $fixtureCheck($fixtureXpath->query('//input[@name="weight[]" and @disabled]')->length===2,'teacher weight fields locked');
        $fixtureCheck($fixtureXpath->query('//input[@name="partlabel[]" and @disabled]')->length===2,'teacher component labels locked');
        $fixtureCheck($fixtureXpath->query('//select[@name="itemid[]" and not(@disabled)]')->length===2,'teacher can select source columns');
        $fixtureCheck($fixtureXpath->query('//*[@id="dqt-add"]')->length===0,'teacher cannot add components');
        $fixtureCheck(str_contains($fixtureHtml,'Kết quả xem trước')&&$definition['components'][0]['weight']===3000&&$definition['maxscore']===10,'teacher POST preview ignores forged rules');
        $fixtureCheck($DB->count_records('local_mytlu_formula')===$fixtureBefore['local_mytlu_formula'],'draft mapping preview does not save configuration');
    }else if($fixtureMode==='editor'){
        $fixtureCheck($fixtureXpath->query('//form[@id="dqt-form" and @data-template-only="1"]')->length===1,'admin template editor renders');
        $fixtureCheck($fixtureXpath->query('//input[@name="weight[]" and not(@disabled) and not(ancestor::template)]')->length===2,'admin can edit template weights');
        $fixtureCheck($fixtureXpath->query('//select[@name="itemid[]"]')->length===0,'template is independent of class grade item IDs');
    }else if($fixtureMode==='plan'){
        $fixtureCheck(str_contains($fixtureHtml,'Xác nhận áp dụng mẫu cho 2 lớp'),'bulk plan displays explicit confirmation');
        $fixtureCheck($fixtureXpath->query('//input[starts-with(@name,"expected[")]')->length===2,'bulk confirmation preserves both class states');
        $fixtureCheck($DB->count_records('local_mytlu_tplcourse')===$fixtureBefore['local_mytlu_tplcourse']&&
            $DB->count_records('local_mytlu_tplaudit')===$fixtureBefore['local_mytlu_tplaudit'],'bulk plan makes no assignment or audit writes');
    }else{
        $fixtureCheck($fixtureXpath->query('//select[@name="templatechoice"]/option')->length>=1,'batch picker offers active template in the submission form');
        $fixtureCheck($fixtureXpath->query('//form[@id="tpl-apply-form"]//button[@type="submit" and not(@disabled)]')->length===1,'batch preview button is usable with an active template');
        $fixtureCheck($fixtureXpath->query('//input[@name="courseids[]" and @value="'.$fixtureCid.'"]')->length===1,'batch search finds the requested class');
    }
}catch(Throwable $e){while(ob_get_level()){ob_end_clean();}$fixtureFailure=$e;}
$fixtureFinish();if($fixtureFailure){throw $fixtureFailure;}
echo 'Template UI rollback checks completed',PHP_EOL;
