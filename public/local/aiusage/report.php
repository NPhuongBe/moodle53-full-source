<?php
require_once(__DIR__.'/../../config.php');require_login();
$cmid=required_param('cmid',PARAM_INT);$a=\local_aiusage\service::from_cmid($cmid);require_login($a->get_course());\local_aiusage\service::view_access($a);
require_capability('mod/assign:grade',$a->get_context());
if($a->is_blind_marking()){\local_aiusage\service::fail('Bản thử nghiệm chưa xuất báo cáo định danh khi bài đang chấm ẩn danh.');}
$used=optional_param('used','',PARAM_ALPHA);if(!in_array($used,['','yes','no'],true)){$used='';}
$state=optional_param('state','',PARAM_ALPHAEXT);if(!in_array($state,array_merge(['','unreviewed'],array_keys(\local_aiusage\service::REVIEWS)),true)){$state='';}
$e=\local_aiusage\evidence::build((int)$a->get_instance()->id,$used,$state);$download=optional_param('download','',PARAM_ALPHA);
if(in_array($download,['csv','json'],true)){
    \local_aiusage\service::audit($cmid,'evidence_exported',(int)$a->get_instance()->id,['format'=>$download,'rows'=>count($e['rows']),'used'=>$used,'state'=>$state]);
    header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');header('Content-Disposition: attachment; filename="ai-evidence-'.$cmid.'-'.date('Ymd-His').'.'.$download.'"');
    if($download==='json'){header('Content-Type: application/json; charset=utf-8');echo json_encode($e,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);}
    else{header('Content-Type: text/csv; charset=utf-8');echo "\xEF\xBB\xBF";$stream=fopen('php://output','w');foreach(\local_aiusage\evidence::csv_rows($e) as $row){fputcsv($stream,$row,',','"','');}fclose($stream);}return;
}
$url=new moodle_url('/local/aiusage/report.php',['cmid'=>$cmid]);$PAGE->set_context($a->get_context());$PAGE->set_url($url);$PAGE->set_cacheable(false);
$PAGE->set_title('Báo cáo minh chứng sử dụng AI');$PAGE->set_heading(format_string($a->get_instance()->name));$PAGE->requires->js(new moodle_url('/local/aiusage/report.js',['rev'=>2026122300]));
echo $OUTPUT->header();echo $OUTPUT->heading('Báo cáo khai báo, rà soát và minh chứng AI');
echo html_writer::tag('p',s($e['courseName']).' · '.s($e['assignmentName']).' · Tạo báo cáo: '.userdate(time()));
echo html_writer::tag('p',html_writer::link(new moodle_url('/local/aiusage/activity.php',['cmid'=>$cmid]),'Quy định áp dụng').' · '.html_writer::link(new moodle_url('/mod/assign/view.php',['id'=>$cmid,'action'=>'grading']),'Màn hình chấm bài Moodle'));
echo $OUTPUT->notification('Số liệu “có dùng AI” lấy từ sinh viên tự khai. Cảnh báo chỉ hỗ trợ rà soát, không phải kết luận gian lận và không tự thay đổi điểm.','info');
echo '<div class="aiusage-no-print">';echo html_writer::start_tag('form',['method'=>'get','class'=>'mb-3']);
echo html_writer::empty_tag('input',['type'=>'hidden','name'=>'cmid','value'=>$cmid]);
echo html_writer::tag('label','Sinh viên tự khai',['for'=>'ai-filter-used']);echo html_writer::select([''=>'Tất cả','yes'=>'Có dùng AI','no'=>'Không dùng AI'],'used',$used,false,['id'=>'ai-filter-used','class'=>'form-select mb-2']);
echo html_writer::tag('label','Trạng thái rà soát',['for'=>'ai-filter-state']);echo html_writer::select([''=>'Tất cả','unreviewed'=>'Chưa rà soát']+\local_aiusage\service::REVIEWS,'state',$state,false,['id'=>'ai-filter-state','class'=>'form-select mb-2']);
echo html_writer::tag('button','Lọc báo cáo',['type'=>'submit','class'=>'btn btn-outline-primary']);echo html_writer::end_tag('form');
foreach(['csv'=>'Xuất CSV','json'=>'Xuất gói minh chứng JSON'] as $format=>$label){echo html_writer::link(new moodle_url($url,['used'=>$used,'state'=>$state,'download'=>$format]),$label,['class'=>'btn btn-outline-primary me-2 mb-2']);}
echo html_writer::tag('button','In / Lưu PDF',['type'=>'button','id'=>'aiusage-print','class'=>'btn btn-outline-primary mb-2']);echo '</div>';
$submitted=count(array_filter($e['rows'],static fn($r)=>$r['declarationStatus']==='submitted'));
$yes=count(array_filter($e['rows'],static fn($r)=>$r['usedAI']==='yes'));$reviewed=count(array_filter($e['rows'],static fn($r)=>$r['reviewState']==='reviewed'));
echo html_writer::tag('p','Phạm vi lớp: '.$e['coverage']['studentsInScope'].' sinh viên · Có bản khai chính thức ở lần nộp hiện tại: '.$e['coverage']['studentsSealed'].' · Còn chờ: '.count($e['coverage']['pendingStudents']).'. Các số này theo phạm vi quyền xem, không đổi theo bộ lọc bản khai.');
echo html_writer::tag('p','Bản khai trong bộ lọc: '.count($e['rows']).' · Đã chốt: '.$submitted.' · Tự khai có dùng AI: '.$yes.' · Đã rà soát: '.$reviewed);
foreach($e['policies'] as $p){echo '<details class="border rounded p-2 mb-2"><summary>'.s($p['name'].' — phiên bản '.$p['revision']).'</summary>'.\local_aiusage\service::plain($p['body']).'</details>';}
$table=new html_table();$table->head=['Sinh viên','Lần nộp','Bản khai / quy định','Tự khai AI','Rà soát','Cảnh báo','Chi tiết'];
foreach($e['rows'] as $r){$table->data[]=[s($r['studentCode']).'<br>'.s($r['fullName']),$r['attempt'].($r['latestAttempt']?' (mới nhất)':''),
    ($r['declarationStatus']==='submitted'?'Đã chốt':($r['declarationStatus']==='removed'?'Đã gỡ bài nộp':'Bản nháp')).' v'.$r['declarationRevision'].' / quy định v'.$r['policyRevision'],
    $r['usedAI']==='yes'?'Có':($r['usedAI']==='no'?'Không':'Chưa đủ'),\local_aiusage\service::REVIEWS[$r['reviewState']]??'Chưa rà soát',
    s($r['warning']).($r['contentChanged']?'<br>Nội dung thay đổi sau khi chốt':''),html_writer::link(new moodle_url('/local/aiusage/review.php',['declid'=>$r['declid']]),'Xem / rà soát')];}
echo html_writer::start_div('table-responsive');echo html_writer::table($table);echo html_writer::end_div();
if(!$e['rows']){echo $OUTPUT->notification('Chưa có bản khai trong phạm vi/bộ lọc này. Sinh viên cần mở Sửa bài nộp và lưu khai báo trước.','info');}
if($e['coverage']['pendingStudents']){echo '<details class="border rounded p-2 mb-3"><summary>Sinh viên chưa có bản khai đã chốt ở lần nộp hiện tại ('.count($e['coverage']['pendingStudents']).')</summary>';
    $table=new html_table();$table->head=['Mã sinh viên','Họ tên'];foreach($e['coverage']['pendingStudents'] as $u){$table->data[]=[s($u['studentCode']),s($u['fullName'])];}echo html_writer::table($table);echo '</details>';}
echo html_writer::tag('p','Đường dẫn bài tập: '.s($e['activityUrl']));
echo '<style>@media print{.aiusage-no-print,header,nav,#page-footer,.drawer,.btn{display:none!important}details>*{display:block!important}table{font-size:10pt}pre{white-space:pre-wrap}}</style>';
echo $OUTPUT->footer();
