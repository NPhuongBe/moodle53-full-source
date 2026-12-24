<?php
defined('MOODLE_INTERNAL') || die();

/** Required disclosure companion; policy activation is controlled by local_aiusage. */
class assign_submission_aiusage extends assign_submission_plugin {
    public function get_name(){return get_string('pluginname','assignsubmission_aiusage');}
    public function is_configurable(){return false;}
    public function allow_submissions(){return true;}
    public function is_enabled(){
        $instance=$this->assignment->get_instance();
        return !empty($instance->id)&&\local_aiusage\service::rule((int)$instance->id)!==null;
    }
    public function save_settings(stdClass $data){$this->set_config('enabled',$this->is_enabled()?1:0);return true;}
    public function get_settings(MoodleQuickForm $mform){
        if(!$this->is_enabled()){return;}
        $url=new moodle_url('/local/aiusage/activity.php',['cmid'=>$this->assignment->get_course_module()->id]);
        $mform->addElement('static','aiusage_policy_settings','Quy định AI',html_writer::link($url,'Xem hoặc thay đổi quy định AI áp dụng cho bài tập'));
    }
    public function get_form_elements_for_user($submission,MoodleQuickForm $mform,stdClass $data,$userid){
        global $USER;
        if((int)$userid!==(int)$USER->id){$mform->addElement('static','aiusage_owner_only','Khai báo AI','Bản khai phải do chính sinh viên xác nhận.');return true;}
        return $this->get_form_elements($submission,$mform,$data);
    }
    public function get_form_elements($submission,MoodleQuickForm $mform,stdClass $data){
        $aid=(int)$this->assignment->get_instance()->id;$decl=$submission?\local_aiusage\service::declaration((int)$submission->id):null;
        $rule=\local_aiusage\service::rule($aid);$policy=\local_aiusage\service::policy((int)$rule->policyid,(int)$rule->policyrevision);
        $mform->addElement('header','aiusage_header','Khai báo sử dụng trí tuệ nhân tạo (AI)');
        $mform->addElement('static','aiusage_policy','Quy định áp dụng',html_writer::tag('strong',s($policy->name).' — phiên bản '.$policy->revision).
            html_writer::div(\local_aiusage\service::plain($policy->body),'border rounded p-3 mb-2').
            html_writer::tag('p','Có thể lưu nháp khi chưa khai đủ. Trước khi nộp chính thức cần xác nhận quy định và hoàn tất bản khai. Chỉ khai phần cần thiết, không gửi mật khẩu, token hoặc toàn bộ lịch sử trò chuyện riêng tư.'));
        foreach(['policyid'=>$rule->policyid,'policyrevision'=>$rule->policyrevision,'declrevision'=>$decl->revision??0] as $key=>$value){
            $name='aiusage_'.$key;$mform->addElement('hidden',$name,$value);$mform->setType($name,PARAM_INT);$data->$name=$value;
        }
        $mform->addElement('select','aiusage_used','Bạn có sử dụng AI trong bài này không?',[''=>'Chọn có hoặc không','no'=>'Không sử dụng AI','yes'=>'Có sử dụng AI']);$mform->setType('aiusage_used',PARAM_ALPHA);
        $mform->addElement('text','aiusage_tool','Tên công cụ / phiên bản nếu biết',['size'=>60,'maxlength'=>255]);$mform->setType('aiusage_tool',PARAM_TEXT);
        $labels=['purpose'=>'AI được dùng để làm gì?','scope'=>'Phần nào trong bài được AI hỗ trợ?','verification'=>'Bạn đã tự kiểm chứng, chỉnh sửa kết quả như thế nào?','evidence'=>'Minh chứng hoặc mô tả bổ sung (tùy chọn)'];
        foreach($labels as $key=>$label){$mform->addElement('textarea','aiusage_'.$key,$label,['rows'=>3,'cols'=>65,'maxlength'=>\local_aiusage\service::FIELDS[$key]]);$mform->setType('aiusage_'.$key,PARAM_TEXT);}
        $mform->addElement('advcheckbox','aiusage_ack','Xác nhận','Tôi đã đọc quy định phiên bản này và chịu trách nhiệm về tính trung thực của bản khai.');$mform->setType('aiusage_ack',PARAM_BOOL);
        foreach(['used','tool','purpose','scope','verification','evidence','ack'] as $key){$name='aiusage_'.$key;$data->$name=$decl->$key??($key==='ack'?0:'');}
        if(!$decl||(int)$decl->policyid!==(int)$rule->policyid||(int)$decl->policyrevision!==(int)$rule->policyrevision){$data->aiusage_ack=0;}
        foreach(['tool','purpose','scope','verification','evidence'] as $key){$mform->hideIf('aiusage_'.$key,'aiusage_used','neq','yes');}
        return true;
    }
    public function save(stdClass $submission,stdClass $data){
        \local_aiusage\service::save($this->assignment,$submission,$data);return true;
    }
    private function check_work($submission){
        foreach($this->assignment->get_submission_plugins() as $plugin){
            if($plugin->get_type()!=='aiusage'&&$plugin->is_enabled()&&$plugin->is_visible()&&$plugin->allow_submissions()&&!$plugin->is_empty($submission)){return true;}
        }
        return 'Bản khai AI không thay thế nội dung bài làm. Hãy nhập hoặc đính kèm bài làm trước khi nộp.';
    }
    public function precheck_submission($submission){return \local_aiusage\service::precheck($submission)??$this->check_work($submission);}
    public function submit_for_grading($submission){
        $check=$this->precheck_submission($submission);if($check!==true){\local_aiusage\service::fail((string)$check);}
    }
    public function is_empty(stdClass $submission){$d=\local_aiusage\service::declaration((int)$submission->id);return !$d||$d->status==='removed';}
    public function submission_is_empty(stdClass $data){return true;}
    public function view_summary(stdClass $submission,&$showviewlink){
        $decl=\local_aiusage\service::declaration((int)$submission->id);$showviewlink=true;
        if(!$decl){return 'Chưa khai báo AI.';}
        \local_aiusage\service::student_access($this->assignment,(int)$decl->userid);
        $review=\local_aiusage\service::latest_review((int)$decl->id,(int)$decl->revision);
        $status=$decl->status==='submitted'?'Đã chốt khi nộp bài':'Bản nháp';
        return s(($decl->used==='yes'?'Tự khai có dùng AI':($decl->used==='no'?'Tự khai không dùng AI':'Chưa chọn có/không')).' · '.$status).
            ($review?' · '.s(\local_aiusage\service::REVIEWS[$review->state]):'').html_writer::tag('p',html_writer::link(new moodle_url('/local/aiusage/review.php',['declid'=>$decl->id]),'Xem bản khai / giải trình / rà soát'));
    }
    public function view(stdClass $submission){$show=false;return $this->view_summary($submission,$show);}
    public function revert_to_draft(stdClass $submission){\local_aiusage\service::reopen((int)$submission->id);}
    public function copy_submission(stdClass $source,stdClass $dest){return true;}
    public function add_attempt(stdClass $old,stdClass $new){}
    public function remove(stdClass $submission){\local_aiusage\service::mark_removed((int)$submission->id);return true;}
    public function delete_instance(){
        global $DB;$aid=(int)$this->assignment->get_instance()->id;
        foreach($DB->get_records('local_aiusage_decl',['assignmentid'=>$aid]) as $d){\local_aiusage\service::remove_submission((int)$d->submissionid);}
        return true;
    }
    public function get_external_parameters(){
        $fields=[];
        foreach(['used'=>PARAM_ALPHA,'ack'=>PARAM_BOOL,'policyid'=>PARAM_INT,'policyrevision'=>PARAM_INT,'declrevision'=>PARAM_INT,
            'tool'=>PARAM_TEXT,'purpose'=>PARAM_TEXT,'scope'=>PARAM_TEXT,'verification'=>PARAM_TEXT,'evidence'=>PARAM_TEXT] as $name=>$type){
            $fields['aiusage_'.$name]=new \core_external\external_value($type,'AI disclosure '.$name,VALUE_OPTIONAL);
        }return $fields;
    }
    public function get_config_for_external(){
        $rule=\local_aiusage\service::rule((int)$this->assignment->get_instance()->id);
        return $rule?['enabled'=>1,'policyid'=>$rule->policyid,'policyrevision'=>$rule->policyrevision]:['enabled'=>0];
    }
}
