<?php
require_once(__DIR__.'/../../config.php');
require_login();
\local_mytlu\formula_templates::require_admin();
$PAGE->set_cacheable(false);$PAGE->set_context(context_system::instance());
$url=new moodle_url('/local/mytlu/templates.php');$PAGE->set_url($url);$PAGE->set_pagelayout('standard');
$PAGE->set_title('Công thức mẫu điểm quá trình');$PAGE->set_heading('Quản lý công thức mẫu điểm quá trình');
$PAGE->requires->js(new moodle_url('/local/mytlu/formula.js',['rev'=>2026122302]));
$id=optional_param('id',0,PARAM_INT);$edit=optional_param('edit',0,PARAM_BOOL);$error='';
$record=$id?$DB->get_record('local_mytlu_tpl',['id'=>$id],'*',MUST_EXIST):null;
$config=$record?json_decode($record->definition,true,64,JSON_THROW_ON_ERROR):['maxscore'=>10,'decimals'=>2,'missing'=>'block','components'=>[]];
$input=$config+['rows'=>[]];
foreach($config['components'] as $part){$input['rows'][]=['label'=>$part['label'],'weight'=>number_format($part['weight']/100,2,'.','')];}
if(!$record){foreach(['Chuyên cần','Bài tập','Kiểm tra'] as $label){$input['rows'][]=['label'=>$label,'weight'=>''];}}
$name=$record->name??'';$active=$record->active??1;
if($_SERVER['REQUEST_METHOD']==='POST'){
    require_sesskey();$edit=true;
    try{
        $labels=optional_param_array('partlabel',[],PARAM_TEXT);$weights=optional_param_array('weight',[],PARAM_RAW_TRIMMED);
        if(array_keys($labels)!==array_keys($weights)||count($labels)>20){throw new InvalidArgumentException('Danh sách thành phần không hợp lệ.');}
        $name=required_param('name',PARAM_TEXT);$active=required_param('active',PARAM_INT);
        $input=['maxscore'=>required_param('maxscore',PARAM_INT),'decimals'=>required_param('decimals',PARAM_INT),'missing'=>required_param('missing',PARAM_ALPHA),'rows'=>[]];
        foreach($labels as $i=>$label){$input['rows'][]=['label'=>$label,'weight'=>$weights[$i]];}
        $saved=\local_mytlu\formula_templates::save($id,required_param('revision',PARAM_INT),$name,$active,$input);
        redirect($url,'Đã lưu mẫu phiên bản '.$saved->revision.'. Các lớp đang dùng phiên bản cũ được giữ nguyên.');
    }catch(InvalidArgumentException $e){$error=$e->getMessage();}
}
echo $OUTPUT->header();echo $OUTPUT->heading('Công thức mẫu điểm quá trình');
echo html_writer::tag('p',html_writer::link(new moodle_url('/local/mytlu/formula.php'),'Chọn lớp và xem trước').' · '.html_writer::link(new moodle_url('/local/mytlu/template_apply.php'),'Áp dụng mẫu cho nhiều lớp'));
echo $OUTPUT->notification('Admin quy định thành phần, trọng số và cách tính. Giảng viên chọn mẫu và ghép cột điểm của lớp. Chỉ lưu cấu hình trên local, chưa ghi hoặc gửi điểm.','info');
if($error){echo $OUTPUT->notification(s($error),'error');}
if(!$edit){
    echo html_writer::link(new moodle_url($url,['edit'=>1]),'Tạo công thức mẫu',['class'=>'btn btn-primary mb-3']);
    $table=new html_table();$table->head=['Tên mẫu','Phiên bản','Trạng thái','Thao tác'];
    foreach($DB->get_records('local_mytlu_tpl',[],'name,id') as $tpl){
        $links=html_writer::link(new moodle_url($url,['edit'=>1,'id'=>$tpl->id]),'Xem / chỉnh mẫu');
        if($tpl->active){$links.=' · '.html_writer::link(new moodle_url('/local/mytlu/template_apply.php',['templateid'=>$tpl->id]),'Áp dụng cho nhiều lớp');}
        $table->data[]=[s($tpl->name),(int)$tpl->revision,$tpl->active?'Cho phép chọn mới':'Ngừng chọn mới',$links];
    }
    echo html_writer::table($table);if(!$table->data){echo $OUTPUT->notification('Chưa có công thức mẫu. Admin tạo mẫu theo quy định của đơn vị đào tạo.','info');}
}else{
    echo $OUTPUT->heading($id?'Chỉnh mẫu — tạo phiên bản mới':'Tạo công thức mẫu',3);
    echo html_writer::start_tag('form',['method'=>'post','action'=>$url->out(false),'id'=>'dqt-form','data-template-only'=>'1']);
    foreach(['sesskey'=>sesskey(),'id'=>$id,'edit'=>1,'revision'=>$record->revision??0] as $key=>$value){echo html_writer::empty_tag('input',['type'=>'hidden','name'=>$key,'value'=>$value]);}
    echo html_writer::tag('label','Tên công thức mẫu',['for'=>'tpl-name','class'=>'form-label']);
    echo html_writer::empty_tag('input',['id'=>'tpl-name','name'=>'name','value'=>$name,'maxlength'=>120,'required'=>'required','class'=>'form-control mb-3']);
    $select=static function($key,$label,$options,$value):void{
        echo html_writer::tag('label',s($label),['for'=>'tpl-'.$key,'class'=>'form-label']);
        echo html_writer::select($options,$key,$value,false,['id'=>'tpl-'.$key,'class'=>'form-select mb-3']);
    };
    $select('active','Trạng thái',[1=>'Cho phép giảng viên chọn và admin áp dụng',0=>'Ngừng chọn mới (lớp đã áp dụng vẫn giữ phiên bản cũ)'],$active);
    $select('maxscore','Thang điểm kết quả',[10=>'0–10',100=>'0–100'],$input['maxscore']);
    $select('decimals','Chữ số thập phân',[0=>'0',1=>'1',2=>'2',3=>'3',4=>'4'],$input['decimals']);
    $select('missing','Khi có điểm trống',['block'=>'Chưa trả kết quả','zero'=>'Tạm tính điểm trống bằng 0','omit'=>'Tạm bỏ phần trống, phân bổ lại trọng số'],$input['missing']);
    $row=static function($part):string{return '<tr class="dqt-part"><td>'.html_writer::empty_tag('input',['name'=>'partlabel[]','value'=>$part['label'],'maxlength'=>120,'class'=>'form-control','aria-label'=>'Tên thành phần']).'</td><td>'.
        html_writer::empty_tag('input',['name'=>'weight[]','value'=>$part['weight'],'inputmode'=>'decimal','maxlength'=>6,'class'=>'form-control','aria-label'=>'Trọng số phần trăm']).'</td><td><button type="button" class="btn btn-outline-danger dqt-remove">Xóa</button></td></tr>';};
    echo '<div class="table-responsive"><table class="table"><thead><tr><th>Thành phần</th><th>Trọng số (%)</th><th></th></tr></thead><tbody id="dqt-parts">';
    foreach($input['rows'] as $part){echo $row($part);}echo '</tbody></table></div>';
    echo '<template id="dqt-template">'.$row(['label'=>'','weight'=>'']).'</template><button type="button" id="dqt-add" class="btn btn-outline-primary mb-3">Thêm thành phần</button>';
    echo '<div id="dqt-total" aria-live="polite"></div><p id="dqt-expression"></p>';
    echo html_writer::tag('button','Lưu phiên bản mẫu',['type'=>'submit','class'=>'btn btn-primary dqt-submit']);echo html_writer::end_tag('form');
    if($id){
        echo $OUTPUT->heading('Lịch sử phiên bản mẫu',3);$history=new html_table();$history->head=['Phiên bản','Tên mẫu','Người lưu','Thời điểm'];
        foreach($DB->get_records_sql('SELECT v.id,v.revision,v.name,v.timecreated,u.firstname,u.lastname FROM {local_mytlu_tplver} v
            LEFT JOIN {user} u ON u.id=v.userid WHERE v.templateid=? ORDER BY v.revision DESC',[$id],0,20) as $version){
            $history->data[]=[(int)$version->revision,s($version->name),s(fullname($version)),userdate($version->timecreated)];
        }echo html_writer::table($history);
    }
}
echo $OUTPUT->footer();
