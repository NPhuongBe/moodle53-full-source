<?php
require_once(__DIR__.'/../../config.php');require_login();
$courseid=optional_param('courseid',0,PARAM_INT);
if($courseid){$course=get_course($courseid);require_login($course);$ctx=context_course::instance($courseid);}else{$ctx=context_system::instance();}
$url=new moodle_url('/local/aiusage/index.php',['courseid'=>$courseid]);$PAGE->set_context($ctx);$PAGE->set_url($url);$PAGE->set_cacheable(false);
$PAGE->set_title('Quy định và khai báo AI');$PAGE->set_heading('Quy định AI, khai báo và minh chứng');
echo $OUTPUT->header();echo $OUTPUT->heading('Bài tập có quy định sử dụng AI');
if(\local_aiusage\service::admin()){echo html_writer::tag('p',html_writer::link(new moodle_url('/local/aiusage/policies.php'),'Quản lý quy định AI mẫu',['class'=>'btn btn-outline-primary']));}
echo html_writer::tag('p','Sinh viên đọc quy định và khai báo ngay trong biểu mẫu nộp bài. Giảng viên rà soát bản khai, yêu cầu giải trình và xuất minh chứng theo quyền của bài tập.');
$params=[];$where='';if($courseid){$where='WHERE a.course=:cid';$params['cid']=$courseid;}
$rules=$DB->get_records_sql("SELECT r.id,r.assignmentid,r.policyid,r.policyrevision,a.course,a.name FROM {local_aiusage_rule} r JOIN {assign} a ON a.id=r.assignmentid $where ORDER BY r.id DESC",$params,0,200);
$table=new html_table();$table->head=['Bài tập','Lớp','Quy định','Thao tác'];
foreach($rules as $rule){
    $a=\local_aiusage\service::assignment((int)$rule->assignmentid);
    try{\local_aiusage\service::view_access($a);}catch(moodle_exception $e){continue;}
    if(!is_siteadmin()&&!is_enrolled($a->get_course_context())&&!has_capability('mod/assign:grade',$a->get_context())){continue;}
    $p=\local_aiusage\service::policy((int)$rule->policyid,(int)$rule->policyrevision);$cmid=$a->get_course_module()->id;
    $links=html_writer::link(new moodle_url('/local/aiusage/activity.php',['cmid'=>$cmid]),'Quy định / khai báo');
    if(has_capability('mod/assign:grade',$a->get_context())){$links.=' · '.html_writer::link(new moodle_url('/local/aiusage/report.php',['cmid'=>$cmid]),'Rà soát / báo cáo minh chứng');}
    $table->data[]=[format_string($rule->name),format_string($a->get_course()->fullname),s($p->name).' — phiên bản '.(int)$p->revision,$links];
}
echo html_writer::table($table);if(!$table->data){echo $OUTPUT->notification('Chưa có bài tập được áp dụng quy định AI trong phạm vi bạn được xem.','info');}echo $OUTPUT->footer();
