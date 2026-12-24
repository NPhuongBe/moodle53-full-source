<?php
require_once(__DIR__.'/../../config.php');require_login();
require_capability('moodle/site:config',context_system::instance());
$url=new moodle_url('/local/aiusage/policies.php');$PAGE->set_context(context_system::instance());$PAGE->set_url($url);$PAGE->set_cacheable(false);
$PAGE->set_title('Quy định AI mẫu');$PAGE->set_heading('Quy định sử dụng AI mẫu');
$id=optional_param('id',0,PARAM_INT);$edit=optional_param('edit',0,PARAM_BOOL);$error='';
$record=$id?$DB->get_record('local_aiusage_policy',['id'=>$id],'*',MUST_EXIST):null;
$expectedrevision=optional_param('revision',$record->revision??0,PARAM_INT);
$name=$record->name??'';$mode=$record->mode??'limited';$body=$record->body??'';$active=$record->active??1;
if($_SERVER['REQUEST_METHOD']==='POST'){
    require_sesskey();$edit=true;
    try{
        $name=required_param('name',PARAM_TEXT);$mode=required_param('mode',PARAM_ALPHA);$body=required_param('body',PARAM_TEXT);$active=required_param('active',PARAM_INT);
        $saved=\local_aiusage\service::save_policy($id,required_param('revision',PARAM_INT),$name,$mode,$body,$active);
        redirect($url,'Đã lưu quy định phiên bản '.$saved->revision.'. Các bài tập đang dùng phiên bản trước được giữ nguyên.');
    }catch(moodle_exception $e){if($e->errorcode!=='workflowerror'){throw $e;}$error=$e->getMessage();}
}
echo $OUTPUT->header();echo $OUTPUT->heading('Quy định AI mẫu');
echo html_writer::tag('p',html_writer::link(new moodle_url('/local/aiusage/index.php'),'Bài tập và báo cáo AI'));
echo $OUTPUT->notification('Mẫu quy định được quản trị viên cấu hình, giảng viên áp dụng cho từng bài tập. Mỗi lần sửa tạo phiên bản mới; không sửa lại quy định gắn với bài đã nộp.','info');
if($error){echo $OUTPUT->notification(s($error),'error');}
if(!$edit){
    echo html_writer::link(new moodle_url($url,['edit'=>1]),'Tạo quy định mẫu',['class'=>'btn btn-primary mb-3']);
    $table=new html_table();$table->head=['Tên quy định','Phiên bản','Mức sử dụng AI','Trạng thái','Thao tác'];
    foreach($DB->get_records('local_aiusage_policy',[],'name,id') as $p){$table->data[]=[s($p->name),(int)$p->revision,\local_aiusage\service::MODES[$p->mode],$p->active?'Cho chọn mới':'Ngừng chọn mới',
        html_writer::link(new moodle_url($url,['id'=>$p->id,'edit'=>1]),'Xem / chỉnh mẫu')];}echo html_writer::table($table);
}else{
    echo html_writer::start_tag('form',['method'=>'post','action'=>$url->out(false)]);
    foreach(['sesskey'=>sesskey(),'id'=>$id,'edit'=>1,'revision'=>$expectedrevision] as $k=>$v){echo html_writer::empty_tag('input',['type'=>'hidden','name'=>$k,'value'=>$v]);}
    echo html_writer::tag('label','Tên quy định',['for'=>'ai-policy-name','class'=>'form-label']);
    echo html_writer::empty_tag('input',['id'=>'ai-policy-name','name'=>'name','value'=>$name,'maxlength'=>150,'required'=>'required','class'=>'form-control mb-3']);
    echo html_writer::tag('label','Mức sử dụng AI',['for'=>'ai-policy-mode','class'=>'form-label']);echo html_writer::select(\local_aiusage\service::MODES,'mode',$mode,false,['id'=>'ai-policy-mode','class'=>'form-select mb-3']);
    echo html_writer::tag('label','Nội dung công bố cho sinh viên',['for'=>'ai-policy-body','class'=>'form-label']);
    echo html_writer::tag('textarea',s($body),['id'=>'ai-policy-body','name'=>'body','rows'=>12,'maxlength'=>20000,'required'=>'required','class'=>'form-control mb-3']);
    echo html_writer::tag('label','Trạng thái',['for'=>'ai-policy-active','class'=>'form-label']);echo html_writer::select([1=>'Cho phép áp dụng mới',0=>'Ngừng chọn mới; giữ các phiên bản đang áp dụng'],'active',$active,false,['id'=>'ai-policy-active','class'=>'form-select mb-3']);
    echo html_writer::tag('button','Lưu phiên bản quy định',['type'=>'submit','class'=>'btn btn-primary']);echo html_writer::end_tag('form');
    if($id){$table=new html_table();$table->head=['Phiên bản','Tên','Mức AI','Người lưu','Thời điểm'];
        foreach($DB->get_records_sql('SELECT v.id,v.revision,v.name,v.mode,v.timecreated,u.firstname,u.lastname FROM {local_aiusage_polver} v LEFT JOIN {user} u ON u.id=v.userid WHERE v.policyid=? ORDER BY v.revision DESC',[$id],0,30) as $v){
            $table->data[]=[(int)$v->revision,s($v->name),\local_aiusage\service::MODES[$v->mode],s(fullname($v)),userdate($v->timecreated)];}
        echo $OUTPUT->heading('Lịch sử phiên bản',3);echo html_writer::table($table);
    }
}
echo $OUTPUT->footer();
