<?php
$aiMode=$argv[1]??'';
if(PHP_SAPI!=='cli'||!in_array($aiMode,['policies','form','student','teacher','report','csv','json','csrf','peer','blind'],true)){exit(1);}
define('AIUSAGE_LOCAL_TEST',true);require(__DIR__.'/fixture.php');
try{
    $aiGradeCount=$DB->count_records('grade_grades');$aiPage='';$aiExpectedException=false;
    $_SERVER['REQUEST_METHOD']='GET';$_GET=[];$_POST=[];
    if($aiMode==='form'){
        \core\session\manager::set_user($aiStudents[0]);$PAGE->set_context($aiAssign->get_context());$PAGE->set_cm(get_fast_modinfo($aiCourse)->get_cm($aiCmid),$aiCourse);$PAGE->set_url('/mod/assign/view.php',['id'=>$aiCmid]);
        require_once($CFG->dirroot.'/mod/assign/submission_form.php');
        $aiNoDecl=$DB->count_records('local_aiusage_decl');$aiForm=new mod_assign_submission_form(null,[$aiAssign,(object)['userid'=>$aiStudents[0]->id]]);
        ob_start();$aiForm->display();$aiHtml=ob_get_clean();
        $aiDom=new DOMDocument();@$aiDom->loadHTML('<?xml encoding="UTF-8">'.$aiHtml);$aiXp=new DOMXPath($aiDom);
        $aiCheck($aiXp->query('//select[@name="aiusage_used"]')->length===1,'native assignment form includes AI yes/no declaration');
        $aiCheck($aiXp->query('//input[@name="aiusage_policyid"]')->item(0)?->getAttribute('value')===(string)$aiPolicy->id,'native form pins exact policy identifier');
        $aiCheck($aiXp->query('//input[@name="aiusage_ack" and @type="checkbox"]')->length===1,'student acknowledges policy inside native form');
        $aiCheck($DB->count_records('local_aiusage_decl')===$aiNoDecl,'opening form does not fabricate declaration');
        $hook=new \core\hook\output\before_standard_top_of_body_html_generation($PAGE->get_renderer('core'));\local_aiusage\output_hook::before_body($hook);
        $aiCheck(str_contains($hook->get_output(),'activity.php')&&str_contains($hook->get_output(),'AI fixture policy'),'assignment notice publishes policy before submission');
    }else{
        if($aiMode==='policies'){$_GET=['id'=>$aiPolicy->id,'edit'=>1];$aiPage='policies';}
        else{
            $d=$aiSubmit($aiStudents[0],'yes',$aiMode==='csv'?'=1+1':null);
            if(in_array($aiMode,['student','teacher','csrf'],true)){
                \core\session\manager::set_user($aiTeacher);\local_aiusage\service::review((int)$d->id,(int)$d->revision,0,'needs_clarification','Fixture clarification request.');
            }
            if(in_array($aiMode,['student','teacher','csrf','peer'],true)){
                $_GET=['declid'=>$d->id];$aiPage='review';
                if($aiMode==='student'){\core\session\manager::set_user($aiStudents[0]);}
                else if($aiMode==='peer'){\core\session\manager::set_user($aiStudents[1]);$aiExpectedException=true;}
                else{\core\session\manager::set_user($aiTeacher);}
                if($aiMode==='csrf'){
                    $latest=\local_aiusage\service::latest_review((int)$d->id,(int)$d->revision);$_SERVER['REQUEST_METHOD']='POST';
                    $_POST=['sesskey'=>'invalid','action'=>'review','revision'=>$d->revision,'reviewid'=>$latest->id,'state'=>'reviewed','comment'=>'Forbidden CSRF update'];$aiExpectedException=true;
                }
            }else{
                \core\session\manager::set_user($aiTeacher);$_GET=['cmid'=>$aiCmid];$aiPage='report';
                if(in_array($aiMode,['csv','json'],true)){$_GET['download']=$aiMode;}
                if($aiMode==='blind'){$DB->set_field('assign','blindmarking',1,['id'=>$aiAid]);$aiExpectedException=true;}
            }
        }
        $_REQUEST=$_POST+$_GET;$_SERVER['SCRIPT_NAME']='/local/aiusage/'.$aiPage.'.php';$_SERVER['PHP_SELF']=$_SERVER['SCRIPT_NAME'];$_SERVER['REQUEST_URI']=$_SERVER['SCRIPT_NAME'];
        // Fixture native submit may initialise a renderer. These pages represent a new HTTP request.
        $PAGE=new moodle_page();$OUTPUT=new \core\output\bootstrap_renderer();
        $aiReviewBefore=$DB->count_records('local_aiusage_review');$aiCaught=null;
        try{ob_start();require($CFG->dirroot.'/local/aiusage/'.$aiPage.'.php');$aiHtml=ob_get_clean();}
        catch(moodle_exception $e){while(ob_get_level()){ob_end_clean();}$aiCaught=$e;$aiHtml='';}
        if($aiExpectedException){
            $aiCheck($aiCaught!==null&&$aiHtml==='','UI request blocked: '.$aiMode);
            $aiCheck($DB->count_records('local_aiusage_review')===$aiReviewBefore,'blocked request does not append review');
        }else{
            if($aiCaught){throw $aiCaught;}
            if($aiMode==='csv'){
                $fh=fopen('php://temp','w+');fwrite($fh,substr($aiHtml,3));rewind($fh);$rows=[];while(($r=fgetcsv($fh,0,',','"',''))!==false){$rows[]=$r;}fclose($fh);
                $aiCheck(count($rows)===2&&count($rows[0])===count($rows[1]),'CSV export contains header and permitted declaration');
                $aiCheck(in_array("'=1+1",$rows[1],true),'CSV export neutralizes spreadsheet formula cells');
            }else if($aiMode==='json'){
                $package=json_decode($aiHtml,true,64,JSON_THROW_ON_ERROR);
                $aiCheck(($package['schema']??'')==='moodle-aiusage-evidence/v1'&&count($package['rows'])===1,'JSON evidence exports one authorized record');
                $aiCheck(count($package['rows'][0]['versions'])>=2&&$package['coverage']['studentsInScope']===3,'JSON preserves versions and scoped coverage');
            }else{
                $aiDom=new DOMDocument();@$aiDom->loadHTML('<?xml encoding="UTF-8">'.$aiHtml);$aiXp=new DOMXPath($aiDom);
                if($aiMode==='student'){
                    $aiCheck($aiXp->query('//input[@name="action" and @value="reply"]')->length===1,'student sees clarification reply form');
                    $aiCheck($aiXp->query('//input[@name="action" and @value="review"]')->length===0,'student cannot access teacher review controls');
                }else if($aiMode==='teacher'){$aiCheck($aiXp->query('//input[@name="action" and @value="review"]')->length===1,'teacher sees review controls for submitted record');}
                else if($aiMode==='policies'){$aiCheck($aiXp->query('//textarea[@name="body"]')->length===1&&str_contains($aiHtml,'Lưu phiên bản quy định'),'admin policy editor renders');}
                else{$aiCheck(str_contains($aiHtml,'Rà soát')&&str_contains($aiHtml,'download=csv')&&str_contains($aiHtml,'Sinh viên chưa có bản khai'),'evidence report renders scoped pending learners and export controls');}
            }
        }
    }
    $aiCheck($DB->count_records('grade_grades')===$aiGradeCount,'AI UI and export do not create grade values');
}catch(Throwable $e){while(ob_get_level()){ob_end_clean();}$aiFailure=$e;}
$aiFinish();if($aiFailure){throw $aiFailure;}echo 'AI UI/export checks completed',PHP_EOL;
