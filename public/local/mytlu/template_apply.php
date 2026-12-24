<?php
require_once(__DIR__.'/../../config.php');
require_login();\local_mytlu\formula_templates::require_admin();
$PAGE->set_cacheable(false);$PAGE->set_context(context_system::instance());
$url=new moodle_url('/local/mytlu/template_apply.php');$PAGE->set_url($url);$PAGE->set_pagelayout('standard');
$PAGE->set_title('Áp dụng công thức mẫu');$PAGE->set_heading('Áp dụng công thức mẫu cho nhiều lớp');
$PAGE->requires->js(new moodle_url('/local/mytlu/template_apply.js',['rev'=>2026122302]));
$templateid=optional_param('templateid',0,PARAM_INT);$categoryid=optional_param('categoryid',0,PARAM_INT);
$search=trim(optional_param('search','',PARAM_TEXT));$page=max(0,optional_param('page',0,PARAM_INT));$plan=null;$error='';
$templates=\local_mytlu\formula_templates::active();
if($_SERVER['REQUEST_METHOD']==='POST'){
    require_sesskey();
    try{
        $revision=required_param('templaterevision',PARAM_INT);$action=required_param('action',PARAM_ALPHA);
        if($action==='plan'){
            $choice=optional_param('templatechoice',$templateid.':'.$revision,PARAM_RAW_TRIMMED);
            if(!preg_match('/\A([1-9][0-9]*):([1-9][0-9]*)\z/D',$choice,$parts)){throw new InvalidArgumentException('Chọn công thức mẫu đang hoạt động.');}
            $templateid=(int)$parts[1];$revision=(int)$parts[2];
            $plan=\local_mytlu\formula_templates::plan($templateid,$revision,optional_param_array('courseids',[],PARAM_INT));
        }
        else if($action==='apply'){
            $n=\local_mytlu\formula_templates::apply($templateid,$revision,optional_param_array('expected',[],PARAM_RAW_TRIMMED));
            redirect(new moodle_url($url,['templateid'=>$templateid,'categoryid'=>$categoryid,'search'=>$search]),'Đã áp dụng mới cho '.$n.' lớp. Giảng viên cần ghép cột điểm theo mẫu; chưa ghi hay gửi điểm.');
        }else{throw new InvalidArgumentException('Thao tác không hợp lệ.');}
    }catch(InvalidArgumentException $e){$error=$e->getMessage();}
}
echo $OUTPUT->header();echo $OUTPUT->heading('Áp dụng công thức mẫu cho nhiều lớp');
echo html_writer::tag('p',html_writer::link(new moodle_url('/local/mytlu/templates.php'),'Quản lý công thức mẫu').' · '.html_writer::link(new moodle_url('/local/mytlu/formula.php'),'Ghép cột và xem trước theo lớp'));
echo $OUTPUT->notification('Chọn lớp, xem trước danh sách rồi xác nhận áp dụng. Chỉ lưu mẫu và phiên bản cho lớp; giảng viên ghép cột điểm sau. Khi đổi mẫu, cấu hình ghép cũ được giữ trong lịch sử nhưng cần ghép lại trước khi xem trước điểm.','info');
if($error){echo $OUTPUT->notification(s($error),'error');}
if($plan!==null){
    $version=\local_mytlu\formula_templates::version($templateid,$revision);
    echo $OUTPUT->heading('Xem trước áp dụng: '.$version->name.' — phiên bản '.$revision,3);
    echo html_writer::start_tag('form',['method'=>'post','action'=>$url->out(false)]);
    foreach(['sesskey'=>sesskey(),'templateid'=>$templateid,'templaterevision'=>$revision,'categoryid'=>$categoryid,'search'=>$search,'action'=>'apply'] as $k=>$v){echo html_writer::empty_tag('input',['type'=>'hidden','name'=>$k,'value'=>$v]);}
    $table=new html_table();$table->head=['Lớp','ID','Kết quả dự kiến'];
    foreach($plan as $cid=>$row){
        echo html_writer::empty_tag('input',['type'=>'hidden','name'=>'expected['.$cid.']','value'=>$row['state']]);
        $table->data[]=[format_string($row['course']->fullname),$cid,$row['same']?'Đã áp dụng đúng phiên bản — giữ nguyên':'Áp dụng mẫu — cần giảng viên ghép cột điểm'.($row['hasmapping']?' (đã có cấu hình cũ)':'')];
    }
    echo html_writer::table($table);echo html_writer::tag('button','Xác nhận áp dụng mẫu cho '.count($plan).' lớp',['type'=>'submit','class'=>'btn btn-primary']);echo html_writer::end_tag('form');
    echo html_writer::tag('p',html_writer::link($url,'Quay lại chọn lớp'));
}else{
    $options=[];foreach($templates as $tpl){$options[$tpl->id]=$tpl->name.' — phiên bản '.$tpl->revision;}
    if(!$templates){echo $OUTPUT->notification('Chưa có mẫu đang hoạt động. Admin tạo công thức mẫu trước.','info');}
    if(!$templateid||!isset($templates[$templateid])){$templateid=(int)(array_key_first($templates)??0);}
    echo html_writer::start_tag('form',['method'=>'get','class'=>'mb-3']);
    echo html_writer::empty_tag('input',['type'=>'hidden','name'=>'templateid','value'=>$templateid]);
    echo html_writer::tag('label','Danh mục lớp (gồm các danh mục con)',['for'=>'apply-category']);
    echo html_writer::select([0=>'Tất cả danh mục']+core_course_category::make_categories_list(),'categoryid',$categoryid,false,['id'=>'apply-category','class'=>'form-select mb-2']);
    echo html_writer::empty_tag('input',['type'=>'search','name'=>'search','value'=>$search,'class'=>'form-control mb-2','placeholder'=>'Tên lớp, mã khóa học hoặc ID Moodle','aria-label'=>'Tìm lớp']);
    echo html_writer::tag('button','Lọc danh sách lớp',['type'=>'submit','class'=>'btn btn-outline-primary']);echo html_writer::end_tag('form');
    $where='c.id<>:site';$params=['site'=>SITEID];
    if($categoryid){$where.=' AND (cc.id=:category OR '.$DB->sql_like('cc.path',':categorypath').')';$params+=['category'=>$categoryid,'categorypath'=>'%/'.$categoryid.'/%'];}
    if($search!==''){
        $where.=' AND ('.$DB->sql_like('c.fullname',':name',false).' OR '.$DB->sql_like('c.shortname',':short',false).' OR c.id=:cid)';
        $params+=['name'=>'%'.$DB->sql_like_escape($search).'%','short'=>'%'.$DB->sql_like_escape($search).'%','cid'=>ctype_digit($search)?(int)$search:0];
    }
    $from="FROM {course} c JOIN {course_categories} cc ON cc.id=c.category WHERE $where";
    $total=$DB->count_records_sql("SELECT COUNT(c.id) $from",$params);$page=min($page,max(0,(int)ceil($total/100)-1));
    $courses=$DB->get_records_sql("SELECT c.id,c.fullname,c.shortname $from ORDER BY c.fullname,c.id",$params,$page*100,100);
    echo html_writer::start_tag('form',['method'=>'post','action'=>$url->out(false),'id'=>'tpl-apply-form']);
    foreach(['sesskey'=>sesskey(),'templateid'=>$templateid,'templaterevision'=>$templates[$templateid]->revision??0,'categoryid'=>$categoryid,'search'=>$search,'action'=>'plan'] as $k=>$v){echo html_writer::empty_tag('input',['type'=>'hidden','name'=>$k,'value'=>$v]);}
    $choices=[];foreach($templates as $tpl){$choices[$tpl->id.':'.$tpl->revision]=$tpl->name.' — phiên bản '.$tpl->revision;}
    echo html_writer::tag('label','Công thức mẫu sẽ áp dụng cho các lớp được chọn',['for'=>'apply-template','class'=>'form-label']);
    echo html_writer::select($choices,'templatechoice',$templateid.':'.($templates[$templateid]->revision??0),false,['id'=>'apply-template','class'=>'form-select mb-3']);
    echo '<label><input type="checkbox" id="tpl-select-all"> Chọn tất cả lớp trên trang này</label><p id="tpl-selected-count" aria-live="polite">Đã chọn 0 lớp.</p>';
    $table=new html_table();$table->head=['Chọn','Lớp Moodle','ID','Mẫu đang áp dụng'];
    foreach($courses as $course){
        $ctx=context_course::instance($course->id);
        if(!has_capability('moodle/grade:manage',$ctx)||!has_capability('moodle/grade:viewall',$ctx)){continue;}
        $a=\local_mytlu\formula_templates::assignment($course->id);$label='Chưa áp dụng';
        if($a){$v=\local_mytlu\formula_templates::version($a->templateid,$a->templaterevision);$label=$v->name.' — phiên bản '.$a->templaterevision;}
        $table->data[]=[html_writer::empty_tag('input',['type'=>'checkbox','name'=>'courseids[]','value'=>$course->id,'class'=>'tpl-course','aria-label'=>'Chọn lớp ID '.$course->id]),
            html_writer::link(new moodle_url('/local/mytlu/formula.php',['courseid'=>$course->id]),format_string($course->fullname)),(int)$course->id,s($label)];
    }
    echo html_writer::start_div('table-responsive');echo html_writer::table($table);echo html_writer::end_div();
    echo html_writer::tag('button','Xem trước danh sách áp dụng',['type'=>'submit','class'=>'btn btn-primary','disabled'=>$templateid?null:'disabled']);echo html_writer::end_tag('form');
    echo $OUTPUT->paging_bar($total,$page,100,new moodle_url($url,['templateid'=>$templateid,'categoryid'=>$categoryid,'search'=>$search]));
    echo html_writer::tag('p','Mỗi trang tối đa 100 lớp. Lọc theo danh mục/học kỳ để chia lượt áp dụng phù hợp.');
}
echo $OUTPUT->heading('Nhật ký áp dụng gần đây',3);$table=new html_table();$table->head=['Lớp','Mẫu / phiên bản','Người áp dụng','Thời điểm'];
foreach($DB->get_records_sql('SELECT a.id,a.courseid,a.templaterevision,a.timemodified,c.fullname,v.name,u.firstname,u.lastname
    FROM {local_mytlu_tplaudit} a JOIN {course} c ON c.id=a.courseid
    JOIN {local_mytlu_tplver} v ON v.templateid=a.templateid AND v.revision=a.templaterevision
    LEFT JOIN {user} u ON u.id=a.userid ORDER BY a.id DESC',[],0,20) as $entry){
    $table->data[]=[format_string($entry->fullname),s($entry->name).' / '.(int)$entry->templaterevision,s(fullname($entry)),userdate($entry->timemodified)];
}echo html_writer::table($table);echo $OUTPUT->footer();
