<?php
require_once(__DIR__.'/../../config.php');require_login();
$cmid=required_param('cmid',PARAM_INT);$a=\local_aiusage\service::from_cmid($cmid);require_login($a->get_course());\local_aiusage\service::view_access($a);
$ctx=$a->get_context();$canapply=has_capability('mod/assign:grade',$ctx)&&has_capability('moodle/course:manageactivities',$ctx);$canreview=has_capability('mod/assign:grade',$ctx);
$url=new moodle_url('/local/aiusage/activity.php',['cmid'=>$cmid]);$PAGE->set_context($ctx);$PAGE->set_url($url);$PAGE->set_cacheable(false);
$PAGE->set_title('Quy định AI của bài tập');$PAGE->set_heading(format_string($a->get_instance()->name));$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    require_sesskey();
    try{
        $choice=required_param('policy',PARAM_RAW_TRIMMED);if(!preg_match('/\A([1-9][0-9]*):([1-9][0-9]*)\z/D',$choice,$m)){\local_aiusage\service::fail('Chọn quy định mẫu.');}
        \local_aiusage\service::apply((int)$a->get_instance()->id,(int)$m[1],(int)$m[2],required_param('rulestate',PARAM_RAW_TRIMMED));
        redirect($url,'Đã áp dụng quy định cho bài tập. Bản khai đã nộp vẫn giữ phiên bản trước.');
    }catch(moodle_exception $e){if($e->errorcode!=='workflowerror'){throw $e;}$error=$e->getMessage();}
}
$rule=\local_aiusage\service::rule((int)$a->get_instance()->id);
echo $OUTPUT->header();echo $OUTPUT->heading('Quy định sử dụng AI của bài tập');
echo html_writer::tag('p',html_writer::link(new moodle_url('/mod/assign/view.php',['id'=>$cmid]),'Mở bài tập').' · '.html_writer::link(new moodle_url('/local/aiusage/index.php',['courseid'=>$a->get_course()->id]),'Các bài tập có quy định AI'));
if($error){echo $OUTPUT->notification(s($error),'error');}
if($rule){
    $policy=\local_aiusage\service::policy((int)$rule->policyid,(int)$rule->policyrevision);
    echo $OUTPUT->heading(s($policy->name).' — phiên bản '.$policy->revision,3);
    echo html_writer::tag('p',\local_aiusage\service::MODES[$policy->mode]);echo html_writer::div(\local_aiusage\service::plain($policy->body),'border rounded p-3 mb-3');
    echo html_writer::tag('p','Công bố/áp dụng lúc: '.userdate($rule->timemodified).'. Bài đã nộp giữ quy định tại lần xác nhận; phiên bản mới áp dụng cho lần nộp tiếp theo.');
    if(!$canreview){echo html_writer::link(new moodle_url('/mod/assign/view.php',['id'=>$cmid,'action'=>'editsubmission']),'Mở bài nộp và khai báo AI',['class'=>'btn btn-primary mb-3']);}
}else{echo $OUTPUT->notification('Bài tập chưa được áp dụng quy định AI.','info');}
if($canreview){echo html_writer::tag('p',html_writer::link(new moodle_url('/local/aiusage/report.php',['cmid'=>$cmid]),'Rà soát và báo cáo minh chứng',['class'=>'btn btn-primary']));}
if($canapply){
    $options=[];foreach(\local_aiusage\service::policies() as $p){$options[$p->id.':'.$p->revision]=$p->name.' — phiên bản '.$p->revision;}
    echo $OUTPUT->heading('Áp dụng quy định mẫu',3);
    if($options){echo html_writer::start_tag('form',['method'=>'post','action'=>$url->out(false)]);
        foreach(['sesskey'=>sesskey(),'rulestate'=>\local_aiusage\service::rule_state($rule)] as $k=>$v){echo html_writer::empty_tag('input',['type'=>'hidden','name'=>$k,'value'=>$v]);}
        echo html_writer::tag('label','Quy định đang cho phép chọn mới',['for'=>'ai-rule-policy','class'=>'form-label']);
        echo html_writer::select($options,'policy',$rule?$rule->policyid.':'.$rule->policyrevision:'',false,['id'=>'ai-rule-policy','class'=>'form-select mb-3']);
        echo html_writer::tag('button','Áp dụng cho bài tập này',['type'=>'submit','class'=>'btn btn-outline-primary']);echo html_writer::end_tag('form');
    }else{echo $OUTPUT->notification('Admin cần tạo quy định mẫu đang hoạt động.','info');}
    if(\local_aiusage\service::admin()){echo html_writer::tag('p',html_writer::link(new moodle_url('/local/aiusage/policies.php'),'Quản lý quy định mẫu'));}
}
$own=$DB->get_records('local_aiusage_decl',['assignmentid'=>$a->get_instance()->id,'userid'=>$USER->id],'attemptnumber DESC,id DESC','*',0,20);
if($own){echo $OUTPUT->heading('Các bản khai của tôi',3);foreach($own as $d){echo html_writer::tag('p',html_writer::link(new moodle_url('/local/aiusage/review.php',['declid'=>$d->id]),'Lần nộp '.((int)$d->attemptnumber+1).' — '.($d->status==='submitted'?'Đã nộp':'Bản nháp')));}}
echo $OUTPUT->footer();
