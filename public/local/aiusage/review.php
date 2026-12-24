<?php
require_once(__DIR__.'/../../config.php');require_login();
$id=required_param('declid',PARAM_INT);$d=\local_aiusage\service::read($id);$a=\local_aiusage\service::assignment((int)$d->assignmentid);require_login($a->get_course());
$ctx=$a->get_context();$canreview=has_capability('mod/assign:grade',$ctx);$own=(int)$d->userid===(int)$USER->id;
$url=new moodle_url('/local/aiusage/review.php',['declid'=>$id]);$PAGE->set_context($ctx);$PAGE->set_url($url);$PAGE->set_cacheable(false);
$PAGE->set_title('Bản khai và rà soát AI');$PAGE->set_heading(format_string($a->get_instance()->name));$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    require_sesskey();
    try{
        $action=required_param('action',PARAM_ALPHA);
        if($action==='review'){\local_aiusage\service::review($id,required_param('revision',PARAM_INT),required_param('reviewid',PARAM_INT),required_param('state',PARAM_ALPHAEXT),required_param('comment',PARAM_TEXT));}
        else if($action==='reply'){\local_aiusage\service::reply($id,required_param('revision',PARAM_INT),required_param('reviewid',PARAM_INT),required_param('body',PARAM_TEXT));}
        else{\local_aiusage\service::fail('Thao tác không hợp lệ.');}
        redirect($url,'Đã lưu vào lịch sử. Không thay đổi điểm của sinh viên.');
    }catch(moodle_exception $e){if($e->errorcode!=='workflowerror'){throw $e;}$error=$e->getMessage();}
}
$d=\local_aiusage\service::read($id);$p=\local_aiusage\service::policy((int)$d->policyid,(int)$d->policyrevision);
$latest=\local_aiusage\service::latest_review($id,(int)$d->revision);$student=$DB->get_record('user',['id'=>$d->userid],'id,username,idnumber,firstname,lastname',MUST_EXIST);
echo $OUTPUT->header();echo $OUTPUT->heading('Bản khai AI và lịch sử rà soát');
echo html_writer::tag('p',html_writer::link(new moodle_url('/mod/assign/view.php',['id'=>$a->get_course_module()->id]),'Bài tập').($canreview?' · '.html_writer::link(new moodle_url('/local/aiusage/report.php',['cmid'=>$a->get_course_module()->id]),'Báo cáo minh chứng'):''));
if($error){echo $OUTPUT->notification(s($error),'error');}
echo html_writer::tag('p',s(fullname($student)).' · '.s($student->idnumber?:$student->username).' · Lần nộp '.((int)$d->attemptnumber+1).' · Bản khai phiên bản '.$d->revision);
echo html_writer::tag('p','Quy định đã xác nhận: '.s($p->name).' — phiên bản '.$p->revision);
echo html_writer::div(\local_aiusage\service::plain($p->body),'border rounded p-3 mb-3');
$table=new html_table();$table->head=['Nội dung','Khai báo của sinh viên'];
$table->data[]=['Sử dụng AI',$d->used==='yes'?'Tự khai có sử dụng AI':($d->used==='no'?'Tự khai không sử dụng AI':'Chưa khai đủ')];
$labels=['tool'=>'Công cụ','purpose'=>'Mục đích','scope'=>'Phần nội dung được hỗ trợ','verification'=>'Cách tự kiểm chứng','evidence'=>'Minh chứng/mô tả bổ sung'];
foreach($labels as $f=>$label){$table->data[]=[$label,\local_aiusage\service::plain($d->$f)];}
$table->data[]=['Xác nhận quy định',$d->ack?'Đã xác nhận':'Chưa xác nhận'];$table->data[]=['Trạng thái',$d->status==='submitted'?'Đã chốt khi nộp chính thức':($d->status==='removed'?'Đã gỡ bài nộp — giữ lịch sử':'Bản nháp')];
$table->data[]=['Chốt lúc',$d->submittedat?userdate($d->submittedat):'—'];echo html_writer::table($table);
if($warning=\local_aiusage\service::warning($d)){echo $OUTPUT->notification(s($warning).' Đây là cảnh báo đối chiếu khai báo, chưa phải kết luận vi phạm.','warning');}
$changed=$d->status==='submitted'&&$d->contenthash!==\local_aiusage\service::content_hash((int)$d->submissionid);
if($changed){echo $OUTPUT->notification('Nội dung bài nộp đã thay đổi so với thời điểm chốt bản khai. Cần kiểm tra trước khi rà soát.','warning');}
echo $OUTPUT->heading('Rà soát và giải trình',3);
if($latest){echo html_writer::tag('p','Kết quả hiện tại: '.\local_aiusage\service::REVIEWS[$latest->state].' · '.userdate($latest->timecreated));}
else{echo html_writer::tag('p','Chưa có kết quả rà soát cho phiên bản bản khai này.');}
$orders=[];foreach(\local_aiusage\service::audit_for_decl($d) as $entry){$details=json_decode($entry->details,true);if($entry->action==='review_saved'){$orders['review:'.$details['reviewid']]=(int)$entry->id;}if($entry->action==='clarification_added'){$orders['reply:'.$details['replyid']]=(int)$entry->id;}}
$actors=[];$actorname=static function($uid)use(&$actors,$DB):string{if(!isset($actors[$uid])){$user=$DB->get_record('user',['id'=>$uid],'firstname,lastname');$actors[$uid]=$user?fullname($user):'Tài khoản #'.$uid;}return $actors[$uid];};
$thread=[];foreach($DB->get_records('local_aiusage_review',['declid'=>$id],'id') as $r){$thread[]=['time'=>(int)$r->timecreated,'order'=>$orders['review:'.$r->id]??0,'kind'=>'Giảng viên '.$actorname($r->userid).' — '.\local_aiusage\service::REVIEWS[$r->state], 'revision'=>$r->declrevision,'body'=>$r->comment];}
foreach($DB->get_records('local_aiusage_reply',['declid'=>$id],'id') as $r){$thread[]=['time'=>(int)$r->timecreated,'order'=>$orders['reply:'.$r->id]??0,'kind'=>'Sinh viên '.$actorname($r->userid).' giải trình','revision'=>$r->declrevision,'body'=>$r->body];}
usort($thread,static fn($x,$y)=>($x['time']<=>$y['time'])?:($x['order']<=>$y['order']));
foreach($thread as $item){echo html_writer::div(html_writer::tag('strong',s($item['kind'])).' · bản khai '.$item['revision'].' · '.userdate($item['time']).\local_aiusage\service::plain($item['body']),'border rounded p-3 mb-2');}
if($canreview&&$d->status==='submitted'&&!$changed){
    echo html_writer::start_tag('form',['method'=>'post','action'=>$url->out(false),'class'=>'mt-3']);
    foreach(['sesskey'=>sesskey(),'action'=>'review','revision'=>$d->revision,'reviewid'=>$latest->id??0] as $k=>$v){echo html_writer::empty_tag('input',['type'=>'hidden','name'=>$k,'value'=>$v]);}
    echo html_writer::tag('label','Kết quả rà soát',['for'=>'ai-review-state','class'=>'form-label']);echo html_writer::select(\local_aiusage\service::REVIEWS,'state',$latest->state??'reviewed',false,['id'=>'ai-review-state','class'=>'form-select mb-3']);
    echo html_writer::tag('label','Nhận xét / yêu cầu giải trình',['for'=>'ai-review-comment','class'=>'form-label']);echo html_writer::tag('textarea','',['id'=>'ai-review-comment','name'=>'comment','rows'=>4,'maxlength'=>5000,'class'=>'form-control mb-3']);
    echo html_writer::tag('button','Lưu kết quả rà soát',['type'=>'submit','class'=>'btn btn-primary']);echo html_writer::end_tag('form');
    echo html_writer::tag('p','Kết quả này là nhận xét của giảng viên, không tự trừ điểm hoặc kết luận gian lận.',['class'=>'small text-muted']);
}
if($own&&$d->status==='submitted'&&$latest&&$latest->state==='needs_clarification'){
    echo html_writer::start_tag('form',['method'=>'post','action'=>$url->out(false),'class'=>'mt-3']);
    foreach(['sesskey'=>sesskey(),'action'=>'reply','revision'=>$d->revision,'reviewid'=>$latest->id] as $k=>$v){echo html_writer::empty_tag('input',['type'=>'hidden','name'=>$k,'value'=>$v]);}
    echo html_writer::tag('label','Bổ sung giải trình (không sửa bản khai đã chốt)',['for'=>'ai-reply-body','class'=>'form-label']);echo html_writer::tag('textarea','',['id'=>'ai-reply-body','name'=>'body','rows'=>4,'maxlength'=>5000,'required'=>'required','class'=>'form-control mb-3']);
    echo html_writer::tag('button','Gửi giải trình cho giảng viên trong LMS',['type'=>'submit','class'=>'btn btn-outline-primary']);echo html_writer::end_tag('form');
}
echo $OUTPUT->heading('Lịch sử các phiên bản bản khai',3);
foreach($DB->get_records('local_aiusage_declver',['declid'=>$id],'revision DESC','*',0,30) as $v){
    echo '<details class="border rounded p-2 mb-2"><summary>'.s('Phiên bản '.$v->revision.' · '.$v->action.' · '.userdate($v->timecreated)).'</summary>'.
        html_writer::tag('pre',s(json_encode(json_decode($v->snapshot,true),JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)),['style'=>'white-space:pre-wrap']).'</details>';
}
echo $OUTPUT->footer();
