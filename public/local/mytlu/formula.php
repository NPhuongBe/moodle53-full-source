<?php
require_once(__DIR__.'/../../config.php');
require_once($CFG->libdir.'/gradelib.php');
require_login();
$PAGE->set_cacheable(false);
$courseid = optional_param('courseid', 0, PARAM_INT);
$base = new moodle_url('/local/mytlu/formula.php');
if (!$courseid) {
    $PAGE->set_context(context_system::instance()); $PAGE->set_url($base);
    $PAGE->set_title('Công thức điểm quá trình'); $PAGE->set_heading('Công thức và xem trước điểm quá trình');
    $term = trim(optional_param('search', '', PARAM_TEXT));
    $courses = [];
    if (is_siteadmin() || has_capability('moodle/grade:viewall', context_system::instance())) {
        $params = ['site'=>SITEID]; $where = 'c.id<>:site';
        if ($term !== '') {
            $params += ['name'=>'%'.$DB->sql_like_escape($term).'%','short'=>'%'.$DB->sql_like_escape($term).'%',
                'matchid'=>ctype_digit($term) ? (int)$term : 0];
            $where .= ' AND ('.$DB->sql_like('c.fullname', ':name', false).' OR '.$DB->sql_like('c.shortname', ':short', false).' OR c.id=:matchid)';
        } else {
            $where .= ' AND (EXISTS(SELECT 1 FROM {local_mytlu_course} m WHERE m.courseid=c.id) OR EXISTS(SELECT 1 FROM {local_mytlu_formula} f WHERE f.courseid=c.id) OR EXISTS(SELECT 1 FROM {local_mytlu_tplcourse} a WHERE a.courseid=c.id))';
        }
        $courses = $DB->get_records_sql("SELECT c.id,c.fullname,c.shortname FROM {course} c WHERE $where ORDER BY c.fullname,c.id",$params,0,51);
    } else {
        $allowed = get_user_capability_course('moodle/grade:viewall', null, true, 'fullname,shortname', 'c.fullname');
        foreach ($allowed ?: [] as $course) {
            if ((int)$course->id === SITEID) { continue; }
            if ($term === '' || (string)$course->id === $term || core_text::strpos(core_text::strtolower($course->fullname.' '.$course->shortname),core_text::strtolower($term)) !== false) {
                $courses[$course->id] = $course;
            }
            if (count($courses) >= 51) { break; }
        }
    }
    echo $OUTPUT->header(); echo $OUTPUT->heading('Thiết lập theo từng lớp');
    if(\local_mytlu\formula_templates::admin()){echo html_writer::tag('p',html_writer::link(new moodle_url('/local/mytlu/templates.php'),'Quản lý công thức mẫu').' · '.html_writer::link(new moodle_url('/local/mytlu/template_apply.php'),'Áp dụng mẫu cho nhiều lớp'));}
    echo html_writer::tag('p','Chọn lớp Moodle để cấu hình các thành phần, trọng số và xem trước. Kết quả chỉ tính trên trang này.');
    echo html_writer::start_tag('form',['method'=>'get','class'=>'d-flex gap-2 mb-3']);
    echo html_writer::empty_tag('input',['type'=>'search','name'=>'search','value'=>$term,'placeholder'=>'Tên lớp, mã khóa học hoặc ID Moodle','class'=>'form-control','aria-label'=>'Tìm lớp']);
    echo html_writer::tag('button','Tìm lớp',['type'=>'submit','class'=>'btn btn-primary']); echo html_writer::end_tag('form');
    if (!$courses) { echo $OUTPUT->notification('Chưa có lớp phù hợp. Tìm theo tên/mã lớp hoặc mở chức năng này từ menu của lớp có quyền xem bảng điểm.','info'); }
    $table=new html_table();$table->head=['Lớp Moodle','ID','Công thức'];
    foreach (array_slice($courses,0,50,true) as $course) {
        $context=context_course::instance($course->id);
        if (!has_capability('moodle/grade:viewall',$context)) { continue; }
        $formula=$DB->get_record('local_mytlu_formula',['courseid'=>$course->id],'id,revision,definition');
        $applied=\local_mytlu\formula_templates::assignment($course->id);
        $savedconfig=$formula?json_decode($formula->definition,true,64,JSON_THROW_ON_ERROR):[];
        $pending=$applied&&((int)($savedconfig['templateid']??0)!==(int)$applied->templateid||
            (int)($savedconfig['templaterevision']??0)!==(int)$applied->templaterevision);
        $status=$pending?'Mẫu phiên bản '.(int)$applied->templaterevision.' — chờ ghép cột':($formula?'Cấu hình phiên bản '.(int)$formula->revision:'Chưa thiết lập');
        $table->data[]=[html_writer::link(new moodle_url($base,['courseid'=>$course->id]),format_string($course->fullname)),
            (int)$course->id,$status];
    }
    echo html_writer::table($table);
    if(count($courses)>50){echo html_writer::tag('p','Đang hiển thị 50 lớp đầu. Thu hẹp từ khóa để tìm lớp khác.');}
    echo $OUTPUT->footer(); exit;
}
$course=get_course($courseid); require_login($course);
$context=\local_mytlu\formula_service::context($courseid);
$canmanage=has_capability('moodle/grade:manage',$context);
$isadmin=\local_mytlu\formula_templates::admin();
$url=new moodle_url($base,['courseid'=>$courseid]);
$PAGE->set_context($context);$PAGE->set_url($url);$PAGE->set_pagelayout('standard');
$PAGE->set_title('Điểm quá trình — xem trước');$PAGE->set_heading(format_string($course->fullname));
$PAGE->requires->js(new moodle_url('/local/mytlu/formula.js',['rev'=>2026122302]));
$stored=\local_mytlu\formula_service::load($courseid);
$items=\local_mytlu\formula_service::items($courseid);
$assignment=\local_mytlu\formula_templates::assignment($courseid);
$defaulttemplate=$assignment?($assignment->templateid.':'.$assignment->templaterevision):
    (!empty($stored->config['templateid'])?($stored->config['templateid'].':'.$stored->config['templaterevision']):'0');
$selection=optional_param('template',$defaulttemplate,PARAM_RAW_TRIMMED);
$template=null;$error='';$preview=null;$draft=false;
try{
    if($selection!=='0'){
        if(!preg_match('/\A([1-9][0-9]*):([1-9][0-9]*)\z/D',$selection,$match)){throw new InvalidArgumentException('Lựa chọn mẫu không hợp lệ.');}
        $template=\local_mytlu\formula_templates::resolve($courseid,(int)$match[1],(int)$match[2]);
    }else if($assignment){throw new InvalidArgumentException('Lớp đã được admin áp dụng mẫu. Hãy tải lại trang để ghép cột.');}
}catch(InvalidArgumentException $e){$error=$e->getMessage();}
$custom=$isadmin&&!$assignment&&$selection==='0';
$canmap=$canmanage&&($template||$custom);
$caneditrule=$canmanage&&$custom;
$definition=$stored->config??null;
if($template&&(!$stored||(int)($stored->config['templateid']??0)!==(int)$template->templateid||
    (int)($stored->config['templaterevision']??0)!==(int)$template->revision)){$definition=null;}
if($error){$definition=null;}
$config=$template->config??($stored->config??['maxscore'=>10,'decimals'=>2,'missing'=>'block','components'=>[]]);
$input=['maxscore'=>$config['maxscore'],'decimals'=>$config['decimals'],'missing'=>$config['missing'],'rows'=>[]];
foreach($config['components'] as $i=>$part){
    $input['rows'][]=['itemid'=>$definition?($definition['components'][$i]['itemid']??0):0,'label'=>$part['label'],'weight'=>number_format($part['weight']/100,2,'.','')];
}
if(!$input['rows']){foreach(['Chuyên cần','Bài tập','Kiểm tra'] as $label){$input['rows'][]=['itemid'=>0,'label'=>$label,'weight'=>''];}}
$previewpage=max(0,optional_param('previewpage',optional_param('page',0,PARAM_INT),PARAM_INT));
try {
    if($_SERVER['REQUEST_METHOD']==='POST'){
        require_sesskey();$action=optional_param('action','preview',PARAM_ALPHA);
        if(!in_array($action,['save','preview'],true)){throw new InvalidArgumentException('Thao tác không hợp lệ.');}
        if($error){throw new InvalidArgumentException($error);}
        if($canmap){
            $ids=optional_param_array('itemid',[],PARAM_INT);
            if(count($ids)>20){throw new InvalidArgumentException('Danh sách thành phần không hợp lệ.');}
            if($template){
                if(count($ids)!==count($input['rows'])){throw new InvalidArgumentException('Cần ghép đủ các thành phần của mẫu.');}
                foreach(array_values($ids) as $i=>$id){$input['rows'][$i]['itemid']=$id;}
                $input['templateid']=(int)$template->templateid;$input['templaterevision']=(int)$template->revision;
            }else{
                $labels=optional_param_array('partlabel',[],PARAM_TEXT);$weights=optional_param_array('weight',[],PARAM_RAW_TRIMMED);
                if(array_keys($ids)!==array_keys($labels)||array_keys($ids)!==array_keys($weights)){throw new InvalidArgumentException('Danh sách thành phần không hợp lệ.');}
                $input=['maxscore'=>required_param('maxscore',PARAM_INT),'decimals'=>required_param('decimals',PARAM_INT),'missing'=>required_param('missing',PARAM_ALPHA),'rows'=>[]];
                foreach($ids as $i=>$id){$input['rows'][]=['itemid'=>$id,'label'=>$labels[$i],'weight'=>$weights[$i]];}
            }
            $definition=\local_mytlu\formula_service::prepare($courseid,$input);
            $draft=!$stored||$definition!==$stored->config;
        }else if($action==='save'){
            if(!$canmanage){require_capability('moodle/grade:manage',$context);}
            throw new InvalidArgumentException('Hãy chọn công thức mẫu trước khi ghép và lưu cột điểm.');
        }
        if($action==='save'){
            $saved=\local_mytlu\formula_service::save($courseid,$input,required_param('revision',PARAM_INT));
            redirect($url,'Đã lưu ghép cột theo công thức phiên bản '.$saved->revision.'. Điểm trong bảng điểm Moodle được giữ nguyên.');
        }
    }
    if($definition){$preview=\local_mytlu\formula_service::preview($courseid,$definition,$previewpage);}
}catch(InvalidArgumentException $e){$error=$e->getMessage();}
echo $OUTPUT->header();echo $OUTPUT->heading('Công thức điểm quá trình — xem trước');
echo html_writer::tag('p',html_writer::link($base,'Chọn lớp khác').' · '.html_writer::link(new moodle_url('/grade/report/grader/index.php',['id'=>$courseid]),'Bảng điểm Moodle'));
echo $OUTPUT->notification('Cấu hình trọng số riêng cho lớp. Điểm nguồn được quy đổi về cùng thang điểm rồi cộng theo trọng số. Kết quả chỉ để xem trước, chưa ghi vào bảng điểm và chưa gửi về hệ thống đào tạo.','info');
echo html_writer::tag('p','Tổng trọng số các thành phần phải bằng 100%. Quy đổi mỗi nguồn: (điểm − điểm tối thiểu) / (điểm tối đa − điểm tối thiểu) × thang kết quả. Tỷ lệ điểm quá trình trong điểm học phần được quy định riêng bởi đơn vị đào tạo.');
if($error){echo $OUTPUT->notification(s($error),'error');}
if(!$items){echo $OUTPUT->notification('Lớp chưa có cột điểm số phù hợp. Hãy chuẩn bị cột chuyên cần/bài tập/kiểm tra trong '.html_writer::link(new moodle_url('/grade/edit/tree/index.php',['id'=>$courseid]),'cấu trúc bảng điểm Moodle').', sau đó chọn nguồn tại đây.','warning');}
echo html_writer::tag('p',$stored?'Công thức đang lưu: phiên bản '.(int)$stored->revision.' · '.userdate($stored->timemodified):'Lớp chưa lưu công thức.');
if(!$canmanage){echo $OUTPUT->notification('Bạn được xem công thức đã lưu. Việc thay đổi cấu hình cần quyền quản lý bảng điểm của lớp.','info');}
if($isadmin){echo html_writer::tag('p',html_writer::link(new moodle_url('/local/mytlu/templates.php'),'Quản lý công thức mẫu').' · '.html_writer::link(new moodle_url('/local/mytlu/template_apply.php'),'Áp dụng mẫu cho nhiều lớp'));}
if($canmanage){
    $options=['0'=>$isadmin?'Cấu hình riêng bởi admin':'Chọn công thức mẫu'];
    if($assignment){
        $v=\local_mytlu\formula_templates::version($assignment->templateid,$assignment->templaterevision);
        $options=[$assignment->templateid.':'.$assignment->templaterevision=>$v->name.' — phiên bản '.$assignment->templaterevision.' (admin đã áp dụng)'];
    }else{
        foreach(\local_mytlu\formula_templates::active() as $tpl){$options[$tpl->id.':'.$tpl->revision]=$tpl->name.' — phiên bản '.$tpl->revision;}
        if($template&&!isset($options[$selection])){$options[$selection]=$template->name.' — phiên bản '.$template->revision.' (đang dùng)';}
    }
    echo html_writer::start_tag('form',['method'=>'get','action'=>$base->out(false),'class'=>'mb-3']);
    echo html_writer::empty_tag('input',['type'=>'hidden','name'=>'courseid','value'=>$courseid]);
    echo html_writer::tag('label','Công thức mẫu của lớp',['for'=>'dqt-rule-template','class'=>'form-label']);
    echo html_writer::select($options,'template',$selection,false,['id'=>'dqt-rule-template','class'=>'form-select mb-2']);
    echo html_writer::tag('button','Chọn mẫu / tải thành phần',['type'=>'submit','class'=>'btn btn-outline-primary']);echo html_writer::end_tag('form');
    if(!$isadmin&&!$template){echo $OUTPUT->notification('Chọn mẫu do admin cấu hình để ghép các cột điểm. Nếu chưa có mẫu, liên hệ admin tạo mẫu theo quy định.','info');}
}
if($template){echo $OUTPUT->notification('Đang dùng mẫu: '.s($template->name).' — phiên bản '.(int)$template->revision.'. Thành phần, trọng số và cách tính do admin quy định; bạn chỉ ghép cột điểm của lớp.','info');}
echo html_writer::start_tag('form',['method'=>'post','action'=>$url->out(false),'id'=>'dqt-form','autocomplete'=>'off']);
foreach(['sesskey'=>sesskey(),'revision'=>$stored->revision??0,'template'=>$selection] as $name=>$value){echo html_writer::empty_tag('input',['type'=>'hidden','name'=>$name,'value'=>$value]);}
$select=function(string $name,string $label,array $options,$value)use($caneditrule):void{
    echo html_writer::start_div('mb-3');echo html_writer::tag('label',s($label),['for'=>'dqt-'.$name,'class'=>'form-label']);
    echo html_writer::select($options,$name,$value,false,['id'=>'dqt-'.$name,'class'=>'form-select','disabled'=>$caneditrule?null:'disabled']);echo html_writer::end_div();
};
echo html_writer::start_div('row');echo html_writer::start_div('col-md-3');$select('maxscore','Thang điểm kết quả',[10=>'0–10',100=>'0–100'],$input['maxscore']);echo html_writer::end_div();
echo html_writer::start_div('col-md-3');$select('decimals','Chữ số thập phân',[0=>'0',1=>'1',2=>'2',3=>'3',4=>'4'],$input['decimals']);echo html_writer::end_div();
echo html_writer::start_div('col-md-6');$select('missing','Khi có điểm trống',['block'=>'Chưa trả kết quả (mặc định)','zero'=>'Tạm tính điểm trống bằng 0','omit'=>'Tạm bỏ phần trống, phân bổ lại trọng số phần đã có'],$input['missing']);echo html_writer::end_div();echo html_writer::end_div();
$row=function(array $part)use($items,$canmap,$caneditrule):string{
    $s=html_writer::start_tag('tr',['class'=>'dqt-part']);
    $s.=html_writer::tag('td',html_writer::empty_tag('input',['type'=>'text','name'=>'partlabel[]','value'=>$part['label'],'maxlength'=>120,'class'=>'form-control','aria-label'=>'Tên thành phần','disabled'=>$caneditrule?null:'disabled']));
    $options=html_writer::tag('option','Chọn cột điểm',['value'=>0]);
    if(!empty($part['itemid'])&&!isset($items[$part['itemid']])){$options.=html_writer::tag('option','Nguồn không khả dụng #'.(int)$part['itemid'],['value'=>$part['itemid'],'selected'=>'selected','disabled'=>'disabled']);}
    foreach($items as $item){$options.=html_writer::tag('option',s($item->sourcename).' ['.format_float($item->grademin,2).'–'.format_float($item->grademax,2).']',
        ['value'=>$item->id,'selected'=>(int)$part['itemid']===(int)$item->id?'selected':null]);}
    $s.=html_writer::tag('td',html_writer::tag('select',$options,['name'=>'itemid[]','class'=>'form-select','aria-label'=>'Nguồn điểm Moodle','disabled'=>$canmap?null:'disabled']));
    $s.=html_writer::tag('td',html_writer::empty_tag('input',['type'=>'text','name'=>'weight[]','value'=>$part['weight'],'inputmode'=>'decimal','maxlength'=>6,'class'=>'form-control','aria-label'=>'Trọng số phần trăm','disabled'=>$caneditrule?null:'disabled']));
    $s.=html_writer::tag('td',$caneditrule?html_writer::tag('button','Xóa',['type'=>'button','class'=>'btn btn-outline-danger dqt-remove']):'');
    return $s.html_writer::end_tag('tr');
};
echo html_writer::start_div('table-responsive');echo '<table class="table"><thead><tr><th>Thành phần</th><th>Cột điểm nguồn</th><th>Trọng số (%)</th><th></th></tr></thead><tbody id="dqt-parts">';
foreach($input['rows'] as $part){echo $row($part);}echo '</tbody></table>';echo html_writer::end_div();
if($caneditrule){echo html_writer::tag('button','Thêm thành phần',['type'=>'button','id'=>'dqt-add','class'=>'btn btn-outline-primary mb-3']);echo '<template id="dqt-template">'.$row(['itemid'=>0,'label'=>'','weight'=>'']).'</template>';}
echo html_writer::div('','alert alert-info',['id'=>'dqt-total','aria-live'=>'polite']);echo html_writer::tag('p','',['id'=>'dqt-expression']);
echo html_writer::tag('p','Chỉ làm tròn kết quả cuối. Điểm bị miễn, bị ẩn ngoài quyền xem, vượt thang hoặc cột chưa tính lại sẽ được đánh dấu để rà soát.',['class'=>'small text-muted']);
echo html_writer::tag('button','Xem trước điểm quá trình',['type'=>'submit','name'=>'action','value'=>'preview','class'=>'btn btn-primary me-2 dqt-submit','disabled'=>(!$definition&&!$canmanage)?'disabled':null]);
if($canmap){echo html_writer::tag('button',$template?'Lưu ghép cột theo mẫu':'Lưu công thức cho lớp',['type'=>'submit','name'=>'action','value'=>'save','class'=>'btn btn-outline-primary dqt-submit']);}
if($preview){
    echo $OUTPUT->heading('Kết quả xem trước',3);
    if($draft){echo $OUTPUT->notification('Đang tính bằng cấu hình chưa lưu.','info');}
    echo html_writer::tag('p','Thời điểm tính: '.userdate($preview['calculatedat']).' · Chỉ sinh viên ghi danh đang có hiệu lực'.($preview['grouped']?' trong các nhóm bạn được phép xem.':'.'));
    $table=new html_table();$table->attributes=['class'=>'table table-striped'];$table->head=['Mã sinh viên','Họ tên'];
    foreach($definition['components'] as $part){$table->head[]=s($part['label']).' ('.format_float($part['weight']/100,2).'%)';}
    $table->head[]='DQT dự kiến / '.$definition['maxscore'];$table->head[]='Trạng thái';
    $states=['complete'=>'Đủ điểm','provisional'=>'Tạm tính — có điểm trống','incomplete'=>'Chưa đủ điểm','invalid'=>'Cần rà soát'];
    $partstates=['missing'=>'Chưa có điểm','hidden'=>'Điểm ẩn','excluded'=>'Được miễn/loại khỏi cột','stale'=>'Cột chưa tính lại','outofrange'=>'Điểm ngoài thang'];
    foreach($preview['rows'] as $entry){$user=$entry['user'];$result=$entry['result'];$cells=[s($user->idnumber?:$user->username),s(fullname($user))];
        foreach($result['components'] as $part){$cells[]=$part['status']==='graded'?format_float($part['raw'],4).html_writer::tag('div','Quy đổi: '.format_float($part['scaled'],4).' · Đóng góp: '.format_float($part['contribution'],4),['class'=>'small text-muted']):s($partstates[$part['status']]??'Cần rà soát');}
        $cells[]=$result['score']===null?'—':format_float($result['score'],$definition['decimals']);$cells[]=$states[$result['status']];$table->data[]=$cells;
    }
    echo html_writer::start_div('table-responsive');echo html_writer::table($table);echo html_writer::end_div();
    if(!$preview['rows']){echo $OUTPUT->notification('Chưa có sinh viên phù hợp trong phạm vi bảng điểm này.','info');}
    $first=$preview['total']?$preview['page']*$preview['pagesize']+1:0;$last=min(($preview['page']+1)*$preview['pagesize'],$preview['total']);
    echo html_writer::tag('p','Đang xem '.$first.'–'.$last.' / '.$preview['total'].' sinh viên.');
    if($preview['page']>0){echo html_writer::tag('button','Trang trước',['type'=>'submit','name'=>'previewpage','value'=>$preview['page']-1,'class'=>'btn btn-outline-secondary me-2']);}
    if($last<$preview['total']){echo html_writer::tag('button','Trang sau',['type'=>'submit','name'=>'previewpage','value'=>$preview['page']+1,'class'=>'btn btn-outline-secondary']);}
}
echo html_writer::end_tag('form');
if($canmanage&&$stored){
    echo html_writer::tag('p',html_writer::link(new moodle_url('/local/mytlu/mock.php',['courseid'=>$courseid]),
        'Gửi thử DQT tới bộ nhận local / xem gói điểm',['class'=>'btn btn-outline-primary mt-3']));
    echo html_writer::tag('p','Gửi thử dùng công thức đã lưu của lớp. Có bước xem trước gói điểm và nhật ký phản hồi; chưa kết nối hệ thống đào tạo thật.',['class'=>'small text-muted']);
}
$history=\local_mytlu\formula_service::history($courseid);
if($history){echo $OUTPUT->heading('Lịch sử cấu hình',3);$table=new html_table();$table->head=['Phiên bản','Người lưu','Thời điểm'];
    foreach($history as $version){$table->data[]=[(int)$version->revision,s(fullname($version)),userdate($version->timecreated)];}echo html_writer::table($table);}
echo $OUTPUT->footer();
