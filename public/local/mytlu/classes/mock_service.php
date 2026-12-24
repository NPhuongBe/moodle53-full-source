<?php
namespace local_mytlu;
defined('MOODLE_INTERNAL') || die();

/** Local-only packet snapshots and mock receiver ledger, isolated from Moodle grades. */
final class mock_service {
    public const ENDPOINT='http://127.0.0.1:8082/local/mytlu/mock_receive.php';
    public const SCENARIOS=['success'=>'Nhận thành công tất cả', 'locked'=>'Giả lập tất cả điểm đã khóa',
        'mixed'=>'Giả lập xen kẽ thành công / điểm đã khóa', 'unavailable'=>'Giả lập lỗi máy chủ HTTP 503'];

    public static function guard(int $courseid): \context_course {
        global $CFG;
        if($CFG->wwwroot!=='http://127.0.0.1:8082'){
            throw new \InvalidArgumentException('Chức năng giả lập chỉ chạy trên Moodle local 127.0.0.1:8082.');
        }
        return formula_service::context($courseid,true);
    }
    public static function candidates(int $courseid): array {
        self::guard($courseid);$stored=formula_service::load($courseid);
        if(!$stored){throw new \InvalidArgumentException('Lưu ghép cột theo mẫu của lớp trước khi tạo gói gửi thử.');}
        $rows=[];$codes=[];$total=0;
        for($page=0;;$page++){
            $preview=formula_service::preview($courseid,$stored->config,$page,100);$total=$preview['total'];
            if($total>5000){throw new \InvalidArgumentException('Lớp vượt giới hạn 5.000 sinh viên của bộ gửi thử local.');}
            foreach($preview['rows'] as $row){
                $user=$row['user'];$code=trim((string)($user->idnumber?:$user->username));$reason='';
                if($row['result']['status']!=='complete'||$row['result']['score']===null){$reason=$row['result']['status'];}
                if($code===''||\core_text::strlen($code)>128||preg_match('/[\x00-\x20\x7F]/',$code)){$reason='invalidcode';}
                $key=\core_text::strtolower($code);$codes[$key][]=(int)$user->id;
                $rows[(int)$user->id]=$row+['code'=>$code,'reason'=>$reason];
            }
            if(count($rows)>=$total){break;}
            if(!$preview['rows']||$page>=49||$preview['page']!==$page){throw new \InvalidArgumentException('Danh sách lớp thay đổi. Hãy tải lại trang.');}
        }
        foreach($codes as $ids){if(count($ids)>1){foreach($ids as $uid){$rows[$uid]['reason']='duplicatecode';}}}
        return ['formula'=>$stored,'rows'=>$rows,'total'=>$total];
    }
    private static function selected(array $source, array $ids): array {
        $ids=array_map('intval',$ids);
        if(!$ids||count($ids)>200||count($ids)!==count(array_unique($ids))){
            throw new \InvalidArgumentException('Chọn từ 1 đến 200 sinh viên khác nhau để gửi thử.');
        }
        sort($ids,SORT_NUMERIC);$entries=[];
        foreach($ids as $uid){
            if(!isset($source['rows'][$uid])||$source['rows'][$uid]['reason']!==''){
                throw new \InvalidArgumentException('Có sinh viên ngoài phạm vi hoặc chưa đủ điểm hợp lệ. Hãy chọn lại danh sách.');
            }
            $row=$source['rows'][$uid];$entries[]=['moodleUserId'=>$uid,'studentCode'=>$row['code'],
                'mark'=>$row['result']['score'],'sourceResult'=>$row['result']];
        }
        return $entries;
    }
    private static function fingerprint(array $source, array $entries): string {
        return hash('sha256',json_encode(['formulaRevision'=>(int)$source['formula']->revision,
            'definition'=>$source['formula']->config,'entries'=>$entries],JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION));
    }
    public static function prepare(int $courseid, array $ids, string $scenario, int $revision): \stdClass {
        global $DB,$USER;
        self::guard($courseid);
        if(!isset(self::SCENARIOS[$scenario])){throw new \InvalidArgumentException('Chế độ phản hồi giả lập không hợp lệ.');}
        $source=self::candidates($courseid);
        if((int)$source['formula']->revision!==$revision){throw new \InvalidArgumentException('Công thức đã thay đổi. Tải lại danh sách trước khi tạo gói.');}
        $entries=self::selected($source,$ids);$course=get_course($courseid);
        $mapping=$DB->get_record('local_mytlu_course',['courseid'=>$courseid]);
        $requestid='mock-dqt-'.bin2hex(random_bytes(16));
        $payload=['schema'=>'moodle-dqt-mock/v1','environment'=>'local-mock','requestId'=>$requestid,
            'moodleCourseId'=>$courseid,'moodleCourseName'=>$course->fullname,
            'trainingReference'=>['courseClassUuid'=>$mapping->classuuid??null,'semesterCode'=>$mapping->semester??null,'subjectExamCode'=>null],
            'formulaRevision'=>$revision,'maxScore'=>$source['formula']->config['maxscore'],'decimals'=>$source['formula']->config['decimals'],
            'preparedByMoodleUserId'=>(int)$USER->id,'preparedAt'=>date(DATE_ATOM),
            'items'=>array_map(static fn($e)=>['moodleUserId'=>$e['moodleUserId'],'studentCode'=>$e['studentCode'],'mark'=>$e['mark']],$entries)];
        $record=(object)['requestid'=>$requestid,'courseid'=>$courseid,'userid'=>$USER->id,'formularevision'=>$revision,
            'scenario'=>$scenario,'status'=>'preview','payload'=>json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION),
            'sourcehash'=>self::fingerprint($source,$entries),'sourceitems'=>json_encode(array_column($source['formula']->config['components'],'itemid')),
            'response'=>null,'httpcode'=>0,'itemcount'=>count($entries),'timecreated'=>time(),'timesent'=>0];
        $record->id=$DB->insert_record('local_mytlu_mockrun',$record);
        return $record;
    }
    public static function run(int $id): \stdClass {
        global $DB,$USER;
        $run=$DB->get_record('local_mytlu_mockrun',['id'=>$id],'*',MUST_EXIST);$ctx=self::guard((int)$run->courseid);
        if(!is_siteadmin()){
            if((int)$run->userid!==(int)$USER->id){throw new \moodle_exception('nopermissions','error','','view local mock package');}
            $payload=json_decode($run->payload,true,64,JSON_THROW_ON_ERROR);
            $allowed=formula_service::roster_user_ids((int)$run->courseid);
            if(array_diff(array_column($payload['items'],'moodleUserId'),$allowed)){
                throw new \moodle_exception('nopermissions','error','','view students outside current course groups');
            }
            $items=formula_service::items((int)$run->courseid);$sources=json_decode($run->sourceitems,true,64,JSON_THROW_ON_ERROR);
            if(array_diff($sources,array_keys($items))){throw new \moodle_exception('nopermissions','error','','view unavailable grade sources');}
            if(!has_capability('moodle/grade:viewhidden',$ctx)){
                [$ii,$ip]=$DB->get_in_or_equal($sources,SQL_PARAMS_NAMED,'mockitem');
                [$ui,$up]=$DB->get_in_or_equal(array_column($payload['items'],'moodleUserId'),SQL_PARAMS_NAMED,'mockuser');
                if($DB->record_exists_select('grade_grades',"itemid $ii AND userid $ui AND (hidden=1 OR hidden>:mocknow)",$ip+$up+['mocknow'=>time()])){
                    throw new \moodle_exception('nopermissions','error','','view hidden grade sources');
                }
            }
        }
        return $run;
    }
    public static function history(int $courseid): array {
        global $DB,$USER;
        self::guard($courseid);$where='courseid=:cid';$params=['cid'=>$courseid];
        if(!is_siteadmin()){$where.=' AND userid=:uid';$params['uid']=$USER->id;}
        return $DB->get_records_select('local_mytlu_mockrun',$where,$params,'id DESC',
            'id,requestid,scenario,status,httpcode,itemcount,timecreated,timesent',0,20);
    }
    public static function attempts(int $runid): array {
        global $DB;self::run($runid);
        return $DB->get_records('local_mytlu_mocktry',['runid'=>$runid],'id DESC','*',0,20);
    }
    private static function attempt(int $runid, int $httpcode, string $outcome): void {
        global $DB,$USER;
        $DB->insert_record('local_mytlu_mocktry',(object)['runid'=>$runid,'userid'=>$USER->id,'httpcode'=>$httpcode,'outcome'=>$outcome,'timecreated'=>time()]);
    }
    private static function envelope(\stdClass $run, array $response, int $httpcode, bool $replayed): array {
        return ['httpcode'=>$httpcode,'body'=>['environment'=>'local-mock','requestId'=>$run->requestid,'replayed'=>$replayed,
            'response'=>$response,'logUrl'=>'/local/mytlu/mock.php?courseid='.$run->courseid.'&runid='.$run->id]];
    }
    /** Invoked only by the local POST receiver. Never performs an outbound request or calls grade_update. */
    public static function receive(int $id, string $wirepayload): array {
        global $DB;
        $run=self::run($id);$lock=\core\lock\lock_config::get_lock_factory('local_mytlu_mock')->get_lock('course_'.$run->courseid,5);
        if(!$lock){throw new \InvalidArgumentException('Bộ nhận local đang xử lý lớp này. Hãy thử lại cùng gói.');}
        try{
            $run=self::run($id);$payload=json_decode($run->payload,true,64,JSON_THROW_ON_ERROR);
            try{$incoming=json_decode($wirepayload,true,64,JSON_THROW_ON_ERROR);}catch(\JsonException $e){$incoming=null;}
            if($incoming!==$payload){
                self::attempt($id,400,'payload_changed');
                return self::envelope($run,['status'=>'rejected','message'=>'Gói điểm đã bị thay đổi sau khi xem trước. Tạo lại gói trước khi gửi.'],400,false);
            }
            if($run->status!=='preview'){
                self::attempt($id,(int)$run->httpcode,'replayed');
                return self::envelope($run,json_decode($run->response,true,64,JSON_THROW_ON_ERROR),(int)$run->httpcode,true);
            }
            $stale=false;
            try{
                $source=self::candidates((int)$run->courseid);
                $entries=self::selected($source,array_column($payload['items'],'moodleUserId'));
                $stale=self::fingerprint($source,$entries)!==$run->sourcehash;
            }catch(\InvalidArgumentException $e){$stale=true;}
            $tx=$DB->start_delegated_transaction();$now=time();$httpcode=200;$results=[];
            if($stale){
                $httpcode=409;$response=['status'=>'source_changed','message'=>'Điểm, công thức hoặc danh sách lớp đã thay đổi. Xem trước và tạo gói mới.'];
            }else if($run->scenario==='unavailable'){
                $httpcode=503;$response=['status'=>'simulated_unavailable','message'=>'Lỗi HTTP 503 được giả lập trên local. Không có điểm nào được nhận.'];
            }else{
                foreach($payload['items'] as $i=>$part){
                    $accepted=$run->scenario==='success'||($run->scenario==='mixed'&&$i%2===0);
                    if($accepted){
                        $mark=$DB->get_record('local_mytlu_mockmark',['courseid'=>$run->courseid,'userid'=>$part['moodleUserId']]);
                        $value=(object)['courseid'=>$run->courseid,'userid'=>$part['moodleUserId'],'mark'=>$part['mark'],'requestid'=>$run->requestid,'timemodified'=>$now];
                        if($mark){$value->id=$mark->id;$DB->update_record('local_mytlu_mockmark',$value);}else{$DB->insert_record('local_mytlu_mockmark',$value);}
                    }
                    $results[]=['moodleUserId'=>$part['moodleUserId'],'studentCode'=>$part['studentCode'],
                        'status'=>$accepted?'accepted':'rejected','reasonCode'=>$accepted?null:'MARK_LOCKED_SIMULATED'];
                }
                $accepted=count(array_filter($results,static fn($r)=>$r['status']==='accepted'));
                $response=['status'=>'processed','message'=>'Bộ nhận giả lập local đã xử lý gói; hệ thống đào tạo thật không được gọi.',
                    'receivedAt'=>date(DATE_ATOM,$now),'accepted'=>$accepted,'rejected'=>count($results)-$accepted,'items'=>$results];
            }
            $run->status=$stale?'stale':($httpcode===200?'done':'failed');$run->httpcode=$httpcode;
            $run->response=json_encode($response,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);$run->timesent=$now;
            $DB->update_record('local_mytlu_mockrun',$run);self::attempt($id,$httpcode,$run->status);
            $tx->allow_commit();return self::envelope($run,$response,$httpcode,false);
        }catch(\Throwable $e){if(isset($tx)&&!$tx->is_disposed()){$tx->rollback($e);}throw $e;}
        finally{$lock->release();}
    }
}
