<?php
$mockMode=$argv[1]??'';
if(PHP_SAPI!=='cli'||!in_array($mockMode,['candidates','payload','receiver','csrf','external','student','method'],true)){exit(1);}
define('DQT_MOCK_TEST',true);require(__DIR__.'/mock_fixture.php');
try{
    $_SERVER['REQUEST_METHOD']='GET';$_SERVER['REMOTE_ADDR']='127.0.0.1';$_GET=['courseid'=>$mockCourseId];$_POST=[];
    if($mockMode!=='candidates'){
        $mockRun=\local_mytlu\mock_service::prepare($mockCourseId,[(int)$mockStudents[0]->id,(int)$mockStudents[1]->id],'success',1);
        $_GET['runid']=$mockRun->id;
    }
    $mockPage=in_array($mockMode,['candidates','payload'],true)?'mock':'mock_receive';
    if($mockPage==='mock_receive'){
        $_SERVER['REQUEST_METHOD']=$mockMode==='method'?'GET':'POST';$_POST=['runid'=>$mockRun->id,'sesskey'=>sesskey(),'payload'=>$mockRun->payload];
        if($mockMode==='csrf'){$_POST['sesskey']='invalid';}
        if($mockMode==='external'){$_SERVER['REMOTE_ADDR']='192.0.2.10';}
        if($mockMode==='student'){\core\session\manager::set_user($mockStudents[0]);$_POST['sesskey']=sesskey();}
    }
    $_REQUEST=$_POST+$_GET;$_SERVER['SCRIPT_NAME']='/local/mytlu/'.$mockPage.'.php';$_SERVER['PHP_SELF']=$_SERVER['SCRIPT_NAME'];$_SERVER['REQUEST_URI']=$_SERVER['SCRIPT_NAME'];
    ob_start();require($CFG->dirroot.'/local/mytlu/'.$mockPage.'.php');$mockHtml=ob_get_clean();
    if($mockPage==='mock_receive'){
        $mockData=json_decode($mockHtml,true,64,JSON_THROW_ON_ERROR);$mockCode=http_response_code();
        $mockExpected=['receiver'=>200,'csrf'=>403,'external'=>403,'student'=>403,'method'=>405][$mockMode];
        $fixtureCheck($mockCode===$mockExpected,'local POST controller status for '.$mockMode);
        if($mockMode==='receiver'){$fixtureCheck($mockData['response']['accepted']===2,'HTTP controller returns per-learner success response');}
        else{$fixtureCheck($DB->count_records('local_mytlu_mockmark')===$mockBefore['local_mytlu_mockmark'],'rejected HTTP request makes no receiver mark writes');}
    }else{
        $mockDom=new DOMDocument();@$mockDom->loadHTML('<?xml encoding="UTF-8">'.$mockHtml);$mockXpath=new DOMXPath($mockDom);
        if($mockMode==='candidates'){
            $fixtureCheck($mockXpath->query('//input[@name="students[]"]')->length===2,'only complete learners can be selected in UI');
            $fixtureCheck(str_contains($mockHtml,'Chưa đủ điểm'),'UI explains omitted learners');
        }else{
            $fixtureCheck($mockXpath->query('//form[@id="mock-send-form"]')->item(0)?->getAttribute('action')===\local_mytlu\mock_service::ENDPOINT,'send form has fixed loopback endpoint');
            $shownpacket=json_decode($mockXpath->query('//*[@id="mock-payload-preview"]')->item(0)?->textContent??'',true,64,JSON_THROW_ON_ERROR);
            $fixtureCheck($mockXpath->query('//input[@name="payload"]')->length===1&&($shownpacket['schema']??'')==='moodle-dqt-mock/v1','JSON packet is previewed before sending');
            $fixtureCheck(!$DB->record_exists('local_mytlu_mocktry',['runid'=>$mockRun->id]),'opening packet page does not send');
        }
    }
    $fixtureCheck($mockGradeSnapshot()===$mockOriginalGrades,'UI and controller leave Moodle grade values unchanged');
}catch(Throwable $e){while(ob_get_level()){ob_end_clean();}$fixtureFailure=$e;}
$mockFinish();if($fixtureFailure){throw $fixtureFailure;}echo 'Mock UI/controller rollback checks completed',PHP_EOL;
