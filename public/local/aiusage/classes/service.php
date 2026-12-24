<?php
namespace local_aiusage;
defined('MOODLE_INTERNAL') || die();

/** AI disclosure workflow. No AI provider, training API or grade-writing calls. */
final class service {
    public const MODES=['forbidden'=>'Không được sử dụng AI','limited'=>'Được sử dụng AI có điều kiện','required'=>'Bài thực hành yêu cầu sử dụng AI'];
    public const REVIEWS=['reviewed'=>'Đã rà soát','needs_clarification'=>'Yêu cầu giải trình','referred'=>'Chuyển xử lý theo quy định'];
    public const FIELDS=['tool'=>255,'purpose'=>2000,'scope'=>3000,'verification'=>3000,'evidence'=>3000];
    public static function fail(string $message): never { throw new \moodle_exception('workflowerror','local_aiusage','',$message); }
    public static function admin(): bool { return has_capability('moodle/site:config',\context_system::instance()); }
    public static function plain(string $value): string {return \html_writer::div(s($value),'',['style'=>'white-space:pre-wrap']);}
    private static function text($value,int $limit): string {
        if(!is_scalar($value)&&$value!==null){self::fail('Trường khai báo không hợp lệ.');}
        $value=trim(clean_param((string)$value,PARAM_TEXT));
        if(\core_text::strlen($value)>$limit||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$value)){self::fail('Nội dung vượt giới hạn hoặc chứa ký tự không hợp lệ.');}
        return $value;
    }
    public static function assignment(int $id): \assign {
        global $CFG;
        require_once($CFG->dirroot.'/mod/assign/locallib.php');
        $cm=get_coursemodule_from_instance('assign',$id,0,false,MUST_EXIST);$course=get_course($cm->course);
        return new \assign(\context_module::instance($cm->id),$cm,$course);
    }
    public static function from_cmid(int $cmid): \assign {
        $cm=get_coursemodule_from_id('assign',$cmid,0,false,MUST_EXIST);return self::assignment((int)$cm->instance);
    }
    public static function view_access(\assign $assign): void {
        require_capability('mod/assign:view',$assign->get_context());
        $cm=get_fast_modinfo($assign->get_course())->get_cm($assign->get_course_module()->id);
        if(!$cm->uservisible){self::fail('Bạn chưa được truy cập bài tập này.');}
    }
    public static function student_access(\assign $assign,int $uid): void {
        global $DB,$USER;
        self::view_access($assign);$ctx=$assign->get_context();
        if(has_capability('mod/assign:grade',$ctx)){
            if($assign->is_blind_marking()){self::fail('Bản thử nghiệm chưa mở chi tiết khai báo cho bài đang chấm ẩn danh.');}
            if(!is_siteadmin()&&!$assign->can_view_submission($uid)){self::fail('Không có quyền xem sinh viên này.');}
            if((int)groups_get_activity_groupmode($assign->get_course_module(),$assign->get_course())===SEPARATEGROUPS&&
                    !has_capability('moodle/site:accessallgroups',$ctx)){
                $groups=groups_get_all_groups($assign->get_course()->id,$USER->id,$assign->get_course_module()->groupingid);
                if(!$groups){self::fail('Bạn chưa được phân nhóm để xem khai báo này.');}
                [$in,$params]=$DB->get_in_or_equal(array_keys($groups),SQL_PARAMS_NAMED,'aigroup');$params['aiuser']=$uid;
                if(!$DB->record_exists_select('groups_members',"userid=:aiuser AND groupid $in",$params)){self::fail('Sinh viên nằm ngoài các nhóm bạn được phép xem.');}
            }
        }else{
            if((int)$USER->id!==$uid||!is_enrolled($assign->get_course_context(),$USER,'',true)){self::fail('Chỉ được xem khai báo của chính mình trong lớp đang tham gia.');}
            require_capability('mod/assign:submit',$ctx);
        }
    }
    public static function rule(int $assignmentid): ?\stdClass {
        global $DB;return $DB->get_record('local_aiusage_rule',['assignmentid'=>$assignmentid])?:null;
    }
    public static function policy(int $id,int $revision): \stdClass {
        global $DB;return $DB->get_record('local_aiusage_polver',['policyid'=>$id,'revision'=>$revision],'*',MUST_EXIST);
    }
    public static function policies(): array {global $DB;return $DB->get_records('local_aiusage_policy',['active'=>1],'name,id');}
    public static function audit(int $cmid,string $action,int $entityid,array $details=[]): void {
        global $DB,$USER;if(!empty($USER->realuser)){$details['realuserid']=(int)$USER->realuser;}
        $DB->insert_record('local_aiusage_audit',(object)['cmid'=>$cmid,'userid'=>$USER->id??0,'action'=>$action,
            'entityid'=>$entityid,'details'=>json_encode($details,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'timecreated'=>time()]);
    }
    public static function save_policy(int $id,int $revision,string $name,string $mode,string $body,int $active): \stdClass {
        global $DB,$USER;
        require_capability('moodle/site:config',\context_system::instance());
        $name=self::text($name,150);$body=self::text($body,20000);
        if($name===''||$body===''||!isset(self::MODES[$mode])||!in_array($active,[0,1],true)){self::fail('Điền tên, nội dung và mức sử dụng AI hợp lệ.');}
        $lock=\core\lock\lock_config::get_lock_factory('local_aiusage')->get_lock('policy_'.$id,5);
        if(!$lock){self::fail('Quy định đang được cập nhật. Thử lại sau.');}
        try{
            $r=$id?$DB->get_record('local_aiusage_policy',['id'=>$id]):false;
            if(($id&&!$r)||($r?(int)$r->revision:0)!==$revision){self::fail('Quy định đã thay đổi. Tải lại trang trước khi lưu.');}
            $tx=$DB->start_delegated_transaction();$now=time();$r=$r?:(object)['revision'=>0,'timecreated'=>$now];
            $r->revision++;$r->name=$name;$r->mode=$mode;$r->body=$body;$r->active=$active;$r->userid=$USER->id;$r->timemodified=$now;
            if($id){$DB->update_record('local_aiusage_policy',$r);}else{$r->id=$DB->insert_record('local_aiusage_policy',$r);}
            $DB->insert_record('local_aiusage_polver',(object)['policyid'=>$r->id,'revision'=>$r->revision,'name'=>$name,'mode'=>$mode,'body'=>$body,'userid'=>$USER->id,'timecreated'=>$now]);
            self::audit(0,'policy_saved',(int)$r->id,['revision'=>$r->revision,'active'=>$active]);$tx->allow_commit();return $r;
        }catch(\Throwable $e){if(isset($tx)&&!$tx->is_disposed()){$tx->rollback($e);}throw $e;}finally{$lock->release();}
    }
    public static function rule_state(?\stdClass $r): string {return $r?($r->id.':'.$r->policyid.':'.$r->policyrevision.':'.$r->timemodified):'0';}
    public static function apply(int $assignmentid,int $policyid,int $revision,string $expected): void {
        global $DB,$USER;
        $assign=self::assignment($assignmentid);self::view_access($assign);
        require_capability('mod/assign:grade',$assign->get_context());require_capability('moodle/course:manageactivities',$assign->get_context());
        if($assign->get_instance()->teamsubmission){self::fail('Bản thử nghiệm này áp dụng cho bài nộp cá nhân, chưa áp dụng bài nộp nhóm.');}
        if($assign->get_instance()->blindmarking){self::fail('Bản thử nghiệm chưa áp dụng cho bài tập chấm ẩn danh.');}
        if(!$assign->get_instance()->submissiondrafts){self::fail('Bật yêu cầu sinh viên bấm nút nộp bài trong cài đặt bài tập trước khi áp dụng quy định.');}
        $haswork=false;foreach($assign->get_submission_plugins() as $plugin){
            if($plugin->get_type()!=='aiusage'&&$plugin->is_enabled()&&$plugin->is_visible()&&$plugin->allow_submissions()){$haswork=true;break;}
        }
        if(!$haswork){self::fail('Bật nộp văn bản hoặc tệp bài làm trước khi áp dụng quy định. Bản khai AI không thay thế nội dung bài.');}
        if(get_config('assignsubmission_aiusage','disabled')){self::fail('Plugin khai báo AI đang bị tắt toàn hệ thống.');}
        $p=$DB->get_record('local_aiusage_policy',['id'=>$policyid,'active'=>1]);
        if(!$p||(int)$p->revision!==$revision){self::fail('Chọn lại phiên bản quy định đang hoạt động.');}
        $lock=\core\lock\lock_config::get_lock_factory('local_aiusage')->get_lock('rule_'.$assignmentid,5);
        if(!$lock){self::fail('Bài tập đang được cập nhật. Thử lại sau.');}
        try{
            $old=self::rule($assignmentid);if(self::rule_state($old)!==$expected){self::fail('Quy định của bài tập đã thay đổi. Tải lại trang.');}
            if($old&&(int)$old->policyid===$policyid&&(int)$old->policyrevision===$revision){return;}
            $tx=$DB->start_delegated_transaction();$r=(object)['assignmentid'=>$assignmentid,'policyid'=>$policyid,'policyrevision'=>$revision,'userid'=>$USER->id,'timemodified'=>time()];
            if($old){$r->id=$old->id;$DB->update_record('local_aiusage_rule',$r);}else{$DB->insert_record('local_aiusage_rule',$r);}
            $plugin=$assign->get_submission_plugin_by_type('aiusage');if(!$plugin){self::fail('Plugin khai báo khi nộp bài chưa được cài đặt.');}
            $plugin->set_config('enabled',1);
            self::audit((int)$assign->get_course_module()->id,'policy_applied',$assignmentid,['policyid'=>$policyid,'revision'=>$revision]);$tx->allow_commit();
        }catch(\Throwable $e){if(isset($tx)&&!$tx->is_disposed()){$tx->rollback($e);}throw $e;}finally{$lock->release();}
    }
    public static function declaration(int $submissionid): ?\stdClass {global $DB;return $DB->get_record('local_aiusage_decl',['submissionid'=>$submissionid])?:null;}
    public static function effective(int $assignmentid,?\stdClass $decl=null): ?\stdClass {
        if($decl&&$decl->status==='submitted'){return self::policy((int)$decl->policyid,(int)$decl->policyrevision);}
        $r=self::rule($assignmentid);return $r?self::policy((int)$r->policyid,(int)$r->policyrevision):null;
    }
    private static function version(\stdClass $r,string $action): void {
        global $DB,$USER;
        $snapshot=clone $r;unset($snapshot->id);$snapshot->recordedByRealUserId=(int)($USER->realuser??$USER->id??0);
        $DB->insert_record('local_aiusage_declver',(object)['declid'=>$r->id,'revision'=>$r->revision,'snapshot'=>json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
            'action'=>$action,'userid'=>$USER->id??0,'timecreated'=>time()]);
    }
    public static function complete(\stdClass $r): ?string {
        if(!in_array($r->used,['yes','no'],true)||!(int)$r->ack){return 'Chọn có/không sử dụng AI và xác nhận đã đọc quy định trước khi nộp chính thức.';}
        if($r->used==='yes'){foreach(['tool','purpose','scope','verification'] as $f){if(trim((string)$r->$f)===''){return 'Khi có dùng AI, cần khai công cụ, mục đích, phần nội dung được hỗ trợ và cách tự kiểm chứng.';}}}
        return null;
    }
    public static function save(\assign $assign,\stdClass $submission,\stdClass $data): \stdClass {
        global $DB,$USER;
        if((int)$submission->userid!==(int)$USER->id||$submission->groupid){self::fail('Bản khai báo phải do chính sinh viên thực hiện cho bài nộp cá nhân.');}
        self::student_access($assign,(int)$submission->userid);require_capability('mod/assign:submit',$assign->get_context());
        $rule=self::rule((int)$submission->assignment);if(!$rule){self::fail('Bài tập chưa được áp dụng quy định AI.');}
        if((int)$submission->assignment!==(int)$assign->get_instance()->id){self::fail('Bài nộp không thuộc bài tập.');}
        $actual=$DB->get_record('assign_submission',['id'=>$submission->id],'*',MUST_EXIST);
        if($actual->status==='submitted'){self::fail('Bài đã nộp chính thức. Cần mở lại bài nộp để thay đổi bản khai; giải trình dùng mục riêng.');}
        $lock=\core\lock\lock_config::get_lock_factory('local_aiusage')->get_lock('submission_'.$submission->id,5);
        if(!$lock){self::fail('Bản khai đang được cập nhật. Thử lại sau.');}
        try{
            $old=self::declaration((int)$submission->id);$provided=property_exists($data,'aiusage_used');
            $expected=$provided?(int)($data->aiusage_declrevision??0):($old?(int)$old->revision:0);
            if(($old?(int)$old->revision:0)!==$expected){self::fail('Bản khai đã thay đổi. Tải lại biểu mẫu.');}
            if($provided&&((int)($data->aiusage_policyid??0)!==(int)$rule->policyid||(int)($data->aiusage_policyrevision??0)!==(int)$rule->policyrevision)){
                self::fail('Quy định đã thay đổi sau khi mở biểu mẫu. Tải lại và xác nhận phiên bản mới.');
            }
            $r=$old?clone $old:(object)['assignmentid'=>$submission->assignment,'submissionid'=>$submission->id,'userid'=>$submission->userid,
                'attemptnumber'=>$submission->attemptnumber,'revision'=>0,'timecreated'=>time()];
            $r->policyid=$rule->policyid;$r->policyrevision=$rule->policyrevision;
            $r->used=$provided?self::text($data->aiusage_used,3):($old->used??'');
            if(!in_array($r->used,['','yes','no'],true)){self::fail('Lựa chọn sử dụng AI không hợp lệ.');}
            $r->ack=$provided&&!empty($data->aiusage_ack)?1:0;
            foreach(self::FIELDS as $f=>$limit){$key='aiusage_'.$f;$r->$f=$provided?self::text($data->$key??'',$limit):($old->$f??'');}
            if($r->used==='no'){foreach(self::FIELDS as $f=>$limit){$r->$f='';}}
            $r->status='draft';$r->submittedat=0;$r->contenthash='';$r->revision++;$r->timemodified=time();
            if($submission->status==='submitted'&&($message=self::complete($r))){self::fail($message);}
            $tx=$DB->start_delegated_transaction();
            if($old){$DB->update_record('local_aiusage_decl',$r);}else{$r->id=$DB->insert_record('local_aiusage_decl',$r);}
            self::version($r,'saved');self::audit((int)$assign->get_course_module()->id,'declaration_saved',(int)$r->id,['revision'=>$r->revision]);$tx->allow_commit();return $r;
        }catch(\Throwable $e){if(isset($tx)&&!$tx->is_disposed()){$tx->rollback($e);}throw $e;}finally{$lock->release();}
    }
    public static function precheck(\stdClass $submission): ?string {
        $r=self::declaration((int)$submission->id);if(!$r){return 'Bạn chưa có bản khai báo AI cho lần nộp bài này. Mở Sửa bài nộp để khai báo.';}
        if($message=self::complete($r)){return $message;}
        if($r->status==='submitted'){
            return $submission->status==='submitted'?null:'Bài đã được mở lại. Hãy xác nhận lại bản khai trước khi nộp.';
        }
        $rule=self::rule((int)$submission->assignment);
        if(!$rule||(int)$r->policyid!==(int)$rule->policyid||(int)$r->policyrevision!==(int)$rule->policyrevision){return 'Quy định đã đổi. Mở Sửa bài nộp và xác nhận lại quy định.';}
        return null;
    }
    public static function content_hash(int $submissionid): string {
        global $DB;
        $s=$DB->get_record('assign_submission',['id'=>$submissionid],'*',MUST_EXIST);$cm=get_coursemodule_from_instance('assign',$s->assignment);
        $text=$DB->get_record('assignsubmission_onlinetext',['submission'=>$submissionid],'onlinetext,onlineformat');
        $files=$DB->get_records_sql("SELECT id,component,filearea,filename,filepath,contenthash,filesize FROM {files} WHERE contextid=:ctx
            AND component IN ('assignsubmission_file','assignsubmission_onlinetext') AND itemid=:sid AND filename<>'.'
            ORDER BY component,filearea,filepath,filename,id",['ctx'=>\context_module::instance($cm->id)->id,'sid'=>$submissionid]);
        return hash('sha256',json_encode(['submissionid'=>$submissionid,'attempt'=>(int)$s->attemptnumber,'text'=>$text,'files'=>array_values($files)],JSON_THROW_ON_ERROR));
    }
    public static function finalize(int $submissionid): void {
        global $DB;
        $s=$DB->get_record('assign_submission',['id'=>$submissionid]);if(!$s||!self::rule((int)$s->assignment)){return;}
        $r=self::declaration($submissionid);if(!$r||$s->status!=='submitted'){return;}
        $lock=\core\lock\lock_config::get_lock_factory('local_aiusage')->get_lock('submission_'.$submissionid,5);
        if(!$lock){self::fail('Không chốt được bản khai. Liên hệ quản trị viên để kiểm tra nhật ký.');}
        try{
            $r=self::declaration($submissionid);$hash=self::content_hash($submissionid);
            if($r->status==='submitted'&&$r->contenthash===$hash){return;}
            if($message=self::complete($r)){self::fail($message);}
            $tx=$DB->start_delegated_transaction();$r->status='submitted';$r->submittedat=time();$r->timemodified=time();$r->revision++;$r->contenthash=$hash;
            $DB->update_record('local_aiusage_decl',$r);self::version($r,'submitted');
            $cm=get_coursemodule_from_instance('assign',$s->assignment);self::audit((int)$cm->id,'declaration_submitted',(int)$r->id,['revision'=>$r->revision]);$tx->allow_commit();
        }catch(\Throwable $e){if(isset($tx)&&!$tx->is_disposed()){$tx->rollback($e);}throw $e;}finally{$lock->release();}
    }
    public static function reopen(int $submissionid): void {
        global $DB;$r=self::declaration($submissionid);if(!$r||$r->status==='draft'){return;}
        $tx=$DB->start_delegated_transaction();$r->status='draft';$r->ack=0;$r->contenthash='';$r->submittedat=0;$r->revision++;$r->timemodified=time();
        $DB->update_record('local_aiusage_decl',$r);self::version($r,'reopened');
        $cm=get_coursemodule_from_instance('assign',$r->assignmentid);self::audit((int)$cm->id,'declaration_reopened',(int)$r->id,['revision'=>$r->revision]);$tx->allow_commit();
    }
    public static function read(int $declid): \stdClass {
        global $DB;$r=$DB->get_record('local_aiusage_decl',['id'=>$declid],'*',MUST_EXIST);
        self::student_access(self::assignment((int)$r->assignmentid),(int)$r->userid);return $r;
    }
    public static function latest_review(int $declid,int $revision): ?\stdClass {
        global $DB;$rows=$DB->get_records('local_aiusage_review',['declid'=>$declid,'declrevision'=>$revision],'id DESC','*',0,1);return $rows?reset($rows):null;
    }
    public static function warning(\stdClass $r): string {
        $p=self::policy((int)$r->policyid,(int)$r->policyrevision);
        if($p->mode==='forbidden'&&$r->used==='yes'){return 'Khai có dùng AI trong bài không cho phép: cần giảng viên làm rõ.';}
        if($p->mode==='required'&&$r->used==='no'){return 'Khai không dùng AI trong bài thực hành yêu cầu AI: cần giảng viên làm rõ.';}
        return '';
    }
    public static function review(int $id,int $revision,int $expectedreview,string $state,string $comment): void {
        global $DB,$USER;$r=self::read($id);$assign=self::assignment((int)$r->assignmentid);require_capability('mod/assign:grade',$assign->get_context());
        $comment=self::text($comment,5000);
        if(!isset(self::REVIEWS[$state])||($state!=='reviewed'&&$comment==='')){self::fail('Chọn kết quả và ghi rõ yêu cầu giải trình hoặc lý do chuyển xử lý.');}
        $lock=\core\lock\lock_config::get_lock_factory('local_aiusage')->get_lock('submission_'.$r->submissionid,5);if(!$lock){self::fail('Bản khai đang thay đổi. Thử lại sau.');}
        try{
            $r=self::read($id);$latest=self::latest_review($id,(int)$r->revision);
            if((int)$r->revision!==$revision||($latest?(int)$latest->id:0)!==$expectedreview){self::fail('Bản khai hoặc kết quả rà soát đã đổi. Tải lại trang.');}
            if($r->status!=='submitted'||$DB->get_field('assign_submission','status',['id'=>$r->submissionid])!=='submitted'||$r->contenthash!==self::content_hash((int)$r->submissionid)){
                self::fail('Chỉ rà soát bản khai đã chốt, gắn với nội dung bài nộp không thay đổi.');
            }
            $tx=$DB->start_delegated_transaction();$rid=$DB->insert_record('local_aiusage_review',(object)['declid'=>$id,'declrevision'=>$revision,'state'=>$state,'comment'=>$comment,'userid'=>$USER->id,'timecreated'=>time()]);
            self::audit((int)$assign->get_course_module()->id,'review_saved',$id,['reviewid'=>$rid,'revision'=>$revision,'state'=>$state]);$tx->allow_commit();
        }catch(\Throwable $e){if(isset($tx)&&!$tx->is_disposed()){$tx->rollback($e);}throw $e;}finally{$lock->release();}
    }
    public static function reply(int $id,int $revision,int $reviewid,string $body): void {
        global $DB,$USER;$r=self::read($id);$body=self::text($body,5000);
        $lock=\core\lock\lock_config::get_lock_factory('local_aiusage')->get_lock('submission_'.$r->submissionid,5);if(!$lock){self::fail('Bản khai đang được xử lý. Thử lại sau.');}
        try{
            $r=self::read($id);$review=self::latest_review($id,(int)$r->revision);
            if((int)$r->userid!==(int)$USER->id||$r->status!=='submitted'||(int)$r->revision!==$revision||!$review||
                (int)$review->id!==$reviewid||$review->state!=='needs_clarification'||$body===''){self::fail('Chỉ sinh viên của bản khai được giải trình yêu cầu đang chờ xử lý.');}
            $tx=$DB->start_delegated_transaction();$rid=$DB->insert_record('local_aiusage_reply',(object)['declid'=>$id,'declrevision'=>$revision,'body'=>$body,'userid'=>$USER->id,'timecreated'=>time()]);
            $cm=get_coursemodule_from_instance('assign',$r->assignmentid);self::audit((int)$cm->id,'clarification_added',$id,['replyid'=>$rid,'reviewid'=>$reviewid,'revision'=>$revision]);$tx->allow_commit();
        }catch(\Throwable $e){if(isset($tx)&&!$tx->is_disposed()){$tx->rollback($e);}throw $e;}finally{$lock->release();}
    }
    public static function participants(int $assignmentid): array {
        $a=self::assignment($assignmentid);require_capability('mod/assign:grade',$a->get_context());$users=[];
        foreach(get_enrolled_users($a->get_context(),'mod/assign:submit',0,'u.id,u.username,u.idnumber,u.firstname,u.lastname','u.lastname,u.firstname,u.id',0,0,true) as $u){
            try{self::student_access($a,(int)$u->id);$users[(int)$u->id]=$u;}catch(\moodle_exception $e){continue;}
        }return $users;
    }
    public static function audit_for_decl(\stdClass $decl): array {
        global $DB;$cm=get_coursemodule_from_instance('assign',$decl->assignmentid);
        return $DB->get_records_select('local_aiusage_audit',"cmid=:cm AND entityid=:decl AND action IN ('declaration_saved','declaration_submitted','declaration_reopened','declaration_removed','review_saved','clarification_added')",
            ['cm'=>$cm->id,'decl'=>$decl->id],'id');
    }
    public static function report(int $assignmentid): array {
        global $DB;$a=self::assignment($assignmentid);self::view_access($a);require_capability('mod/assign:grade',$a->get_context());$rows=[];
        foreach($DB->get_records('local_aiusage_decl',['assignmentid'=>$assignmentid],'userid,attemptnumber,id') as $r){
            try{self::student_access($a,(int)$r->userid);}catch(\moodle_exception $e){continue;}
            $u=$DB->get_record('user',['id'=>$r->userid],'id,username,idnumber,firstname,lastname');
            $s=$DB->get_record('assign_submission',['id'=>$r->submissionid],'status,attemptnumber,latest');
            if(!$s){continue;}
            $review=self::latest_review((int)$r->id,(int)$r->revision);$policy=self::policy((int)$r->policyid,(int)$r->policyrevision);
            $rows[]=['decl'=>$r,'user'=>$u,'submission'=>$s,'review'=>$review,'policy'=>$policy,'warning'=>self::warning($r),
                'contentchanged'=>$r->status==='submitted'&&$r->contenthash!==self::content_hash((int)$r->submissionid)];
        }
        return $rows;
    }
    public static function remove_submission(int $submissionid): void {
        global $DB;$r=self::declaration($submissionid);if(!$r){return;}
        foreach(['local_aiusage_declver','local_aiusage_review','local_aiusage_reply'] as $t){$DB->delete_records($t,['declid'=>$r->id]);}
        $DB->delete_records('local_aiusage_decl',['id'=>$r->id]);
    }
    public static function mark_removed(int $submissionid): void {
        global $DB;$r=self::declaration($submissionid);if(!$r||$r->status==='removed'){return;}
        $tx=$DB->start_delegated_transaction();$r->status='removed';$r->ack=0;$r->used='';$r->contenthash='';$r->submittedat=0;
        foreach(self::FIELDS as $f=>$limit){$r->$f='';}$r->revision++;$r->timemodified=time();
        $DB->update_record('local_aiusage_decl',$r);self::version($r,'removed');$cm=get_coursemodule_from_instance('assign',$r->assignmentid);
        self::audit((int)$cm->id,'declaration_removed',(int)$r->id,['revision'=>$r->revision]);$tx->allow_commit();
    }
}
