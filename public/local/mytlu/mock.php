<?php
require_once(__DIR__.'/../../config.php');
require_login();
$courseid=required_param('courseid',PARAM_INT);$context=\local_mytlu\mock_service::guard($courseid);
$course=get_course($courseid);require_login($course);$runid=optional_param('runid',0,PARAM_INT);
$url=new moodle_url('/local/mytlu/mock.php',['courseid'=>$courseid]);
$PAGE->set_context($context);$PAGE->set_url($url);$PAGE->set_cacheable(false);$PAGE->set_pagelayout('standard');
$PAGE->set_title('Gửi thử điểm quá trình — local');$PAGE->set_heading(format_string($course->fullname));
$PAGE->requires->js(new moodle_url('/local/mytlu/mock.js',['rev'=>2026122303]));
$error='';$run=null;$source=null;
try{
    if($_SERVER['REQUEST_METHOD']==='POST'){
        require_sesskey();
        if(required_param('action',PARAM_ALPHA)!=='prepare'){throw new InvalidArgumentException('Thao tác không hợp lệ.');}
        $run=\local_mytlu\mock_service::prepare($courseid,optional_param_array('students',[],PARAM_INT),
            required_param('scenario',PARAM_ALPHA),required_param('formularevision',PARAM_INT));
        redirect(new moodle_url($url,['runid'=>$run->id]));
    }
    if($runid){$run=\local_mytlu\mock_service::run($runid);if((int)$run->courseid!==$courseid){$run=null;throw new InvalidArgumentException('Gói không thuộc lớp này.');}}
    else{$source=\local_mytlu\mock_service::candidates($courseid);}
}catch(InvalidArgumentException $e){$error=$e->getMessage();}
if(!$run&&!$source&&$error){try{$source=\local_mytlu\mock_service::candidates($courseid);}catch(InvalidArgumentException $e){ /* Keep the original actionable error. */ }}
echo $OUTPUT->header();echo $OUTPUT->heading('Gửi thử điểm quá trình tới bộ nhận local');
echo html_writer::tag('p',html_writer::link(new moodle_url('/local/mytlu/formula.php',['courseid'=>$courseid]),'Công thức và xem trước DQT').' · '.
    html_writer::link(new moodle_url('/grade/report/grader/index.php',['id'=>$courseid]),'Bảng điểm Moodle'));
echo $OUTPUT->notification('Đây là mô phỏng trên local. Gói điểm được gửi bằng POST tới bộ nhận 127.0.0.1:8082; kết quả chỉ lưu ở bảng giả lập riêng. Bảng điểm Moodle và hệ thống đào tạo thật được giữ nguyên.','info');
echo html_writer::tag('p','Địa chỉ nhận cố định: '.html_writer::tag('code',s(\local_mytlu\mock_service::ENDPOINT)));
if($error){echo $OUTPUT->notification(s($error),'error');}
$states=['preview'=>'Đã xem gói — chưa gửi','done'=>'Đã nhận phản hồi','failed'=>'Lỗi giả lập','stale'=>'Dữ liệu đã thay đổi'];
if($run){
    $payload=json_decode($run->payload,true,64,JSON_THROW_ON_ERROR);
    echo $OUTPUT->heading('Gói điểm đã chốt để xem trước',3);
    echo html_writer::tag('p','Mã yêu cầu: '.s($run->requestid).' · '.$run->itemcount.' sinh viên · Công thức đã lưu phiên bản '.$run->formularevision);
    echo html_writer::tag('p','Phản hồi giả lập: '.s(\local_mytlu\mock_service::SCENARIOS[$run->scenario]));
    echo $OUTPUT->notification('JSON dưới đây là định dạng thử nghiệm local, chưa phải hợp đồng API chính thức của phần mềm đào tạo. Các mã đào tạo chưa có sẽ để null. Nếu điểm hoặc công thức đổi trước khi gửi, cần tạo lại gói.','info');
    echo html_writer::tag('pre',s(json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_PRESERVE_ZERO_FRACTION)),['class'=>'border rounded p-3','style'=>'max-height:32rem;overflow:auto','id'=>'mock-payload-preview']);
    echo html_writer::start_tag('form',['method'=>'post','action'=>\local_mytlu\mock_service::ENDPOINT,'id'=>'mock-send-form']);
    foreach(['runid'=>$run->id,'sesskey'=>sesskey(),'payload'=>$run->payload] as $k=>$v){echo html_writer::empty_tag('input',['type'=>'hidden','name'=>$k,'value'=>$v]);}
    echo html_writer::tag('button',$run->status==='preview'?'Gửi thử tới bộ nhận local':'Gửi lại cùng gói để kiểm tra chống trùng',
        ['type'=>'submit','class'=>'btn btn-primary','id'=>'mock-send-button']);echo html_writer::end_tag('form');
    echo html_writer::tag('p',$states[$run->status]??$run->status,['id'=>'mock-send-status','role'=>'status','aria-live'=>'polite','class'=>'mt-3']);
    echo html_writer::tag('p',html_writer::link($url,'Chọn sinh viên / tạo gói mới').' · '.html_writer::link(new moodle_url($url,['runid'=>$run->id]),'Tải lại nhật ký gói này'));
    echo $OUTPUT->heading('Phản hồi từ bộ nhận giả lập',3);
    $response=$run->response?json_encode(['httpCode'=>(int)$run->httpcode,'response'=>json_decode($run->response,true)],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE):'Chưa gửi gói điểm.';
    echo html_writer::tag('pre',s($response),['id'=>'mock-response','class'=>'border rounded p-3','style'=>'max-height:32rem;overflow:auto']);
    if($run->response){
        $received=json_decode($run->response,true,64,JSON_THROW_ON_ERROR);
        if(isset($received['accepted'])){
            echo html_writer::tag('p','Đã nhận giả lập: '.(int)$received['accepted'].' · Từ chối: '.(int)$received['rejected']);
            $table=new html_table();$table->head=['Mã sinh viên','Kết quả của bộ nhận local'];
            foreach($received['items'] as $item){$table->data[]=[s($item['studentCode']),$item['status']==='accepted'?'Đã nhận vào dữ liệu giả lập':'Từ chối — điểm đã khóa (giả lập)'];}
            echo html_writer::table($table);
        }
    }
    $attempts=\local_mytlu\mock_service::attempts((int)$run->id);
    echo $OUTPUT->heading('Nhật ký gọi bộ nhận của gói này',3);$table=new html_table();$table->head=['Thời điểm','HTTP','Kết quả'];
    $outcomes=['done'=>'Đã xử lý','failed'=>'Lỗi máy chủ giả lập','stale'=>'Điểm/công thức thay đổi','replayed'=>'Trả lại phản hồi cũ — không ghi trùng','payload_changed'=>'Từ chối gói bị thay đổi'];
    foreach($attempts as $a){$table->data[]=[userdate($a->timecreated),(int)$a->httpcode,$outcomes[$a->outcome]??s($a->outcome)];}echo html_writer::table($table);
}else if($source){
    $reasons=['incomplete'=>'Chưa đủ điểm','provisional'=>'Điểm tạm tính','invalid'=>'Cần rà soát nguồn điểm','invalidcode'=>'Mã sinh viên không hợp lệ','duplicatecode'=>'Mã sinh viên bị trùng'];
    $eligible=array_filter($source['rows'],static fn($r)=>$r['reason']==='');
    $excluded=array_filter($source['rows'],static fn($r)=>$r['reason']!=='');
    echo html_writer::tag('p','Sử dụng công thức đã lưu phiên bản '.$source['formula']->revision.'. Đủ điều kiện gửi thử: '.count($eligible).' / '.$source['total'].' sinh viên.');
    echo html_writer::tag('p','Chỉ đưa sinh viên đủ điểm vào gói. Sinh viên thiếu điểm, đang tạm tính hoặc cần rà soát được bỏ qua. Mỗi gói tối đa 200 sinh viên.');
    $search=trim(optional_param('search','',PARAM_TEXT));
    echo html_writer::start_tag('form',['method'=>'get','action'=>$url->out(false),'class'=>'mb-3']);
    echo html_writer::empty_tag('input',['type'=>'hidden','name'=>'courseid','value'=>$courseid]);
    echo html_writer::empty_tag('input',['type'=>'search','name'=>'search','value'=>$search,'placeholder'=>'Tìm mã sinh viên hoặc họ tên','aria-label'=>'Tìm sinh viên','class'=>'form-control mb-2']);
    echo html_writer::tag('button','Lọc sinh viên',['type'=>'submit','class'=>'btn btn-outline-primary']);echo html_writer::end_tag('form');
    if($search!==''){$eligible=array_filter($eligible,static fn($r)=>\core_text::strpos(\core_text::strtolower($r['code'].' '.fullname($r['user'])),\core_text::strtolower($search))!==false);}
    $shown=array_slice($eligible,0,200,true);
    echo html_writer::start_tag('form',['method'=>'post','action'=>$url->out(false),'id'=>'mock-prepare-form']);
    foreach(['courseid'=>$courseid,'sesskey'=>sesskey(),'action'=>'prepare','formularevision'=>$source['formula']->revision] as $k=>$v){echo html_writer::empty_tag('input',['type'=>'hidden','name'=>$k,'value'=>$v]);}
    echo html_writer::tag('label','Chế độ phản hồi của bộ nhận giả lập',['for'=>'mock-scenario','class'=>'form-label']);
    echo html_writer::select(\local_mytlu\mock_service::SCENARIOS,'scenario','success',false,['id'=>'mock-scenario','class'=>'form-select mb-3']);
    echo '<label><input type="checkbox" id="mock-select-all"> Chọn tất cả sinh viên đủ điểm đang hiển thị</label><p id="mock-selected-count" aria-live="polite">Đã chọn 0 sinh viên.</p>';
    $table=new html_table();$table->head=['Chọn','Mã sinh viên','Họ tên','DQT / '.$source['formula']->config['maxscore']];
    foreach($shown as $uid=>$row){$table->data[]=[html_writer::empty_tag('input',['type'=>'checkbox','name'=>'students[]','value'=>$uid,'class'=>'mock-student','aria-label'=>'Chọn '.$row['code']]),
        s($row['code']),s(fullname($row['user'])),format_float($row['result']['score'],$source['formula']->config['decimals'])];}
    echo html_writer::start_div('table-responsive');echo html_writer::table($table);echo html_writer::end_div();
    echo html_writer::tag('button','Xem trước gói điểm gửi thử',['type'=>'submit','class'=>'btn btn-primary','id'=>'mock-prepare-button','disabled'=>$shown?null:'disabled']);echo html_writer::end_tag('form');
    if(count($eligible)>200){echo $OUTPUT->notification('Đang hiển thị 200 sinh viên đủ điểm đầu tiên. Lọc theo mã hoặc họ tên để chọn nhóm khác.','info');}
    if(!$shown){echo $OUTPUT->notification('Chưa có sinh viên đủ điều kiện trong danh sách này. Kiểm tra ba cột điểm và kết quả xem trước của lớp.','warning');}
    if($excluded){
        echo $OUTPUT->heading('Các trường hợp chưa đưa vào gói',3);$table=new html_table();$table->head=['Lý do','Số sinh viên'];
        foreach(array_count_values(array_column($excluded,'reason')) as $reason=>$n){$table->data[]=[$reasons[$reason]??s($reason),$n];}echo html_writer::table($table);
    }
}
echo $OUTPUT->heading('Nhật ký gửi thử gần đây của lớp',3);
$history=\local_mytlu\mock_service::history($courseid);$table=new html_table();$table->head=['Gói / mã yêu cầu','Tạo lúc','Sinh viên','Giả lập','Trạng thái','HTTP'];
foreach($history as $entry){$table->data[]=[html_writer::link(new moodle_url($url,['runid'=>$entry->id]),s($entry->requestid)),
    userdate($entry->timecreated),(int)$entry->itemcount,s(\local_mytlu\mock_service::SCENARIOS[$entry->scenario]),$states[$entry->status]??s($entry->status),$entry->httpcode?(int)$entry->httpcode:'—'];}
echo html_writer::start_div('table-responsive');echo html_writer::table($table);echo html_writer::end_div();echo $OUTPUT->footer();
