<?php
namespace local_aiusage;
defined('MOODLE_INTERNAL') || die();
final class evidence {
    public static function cell($value): string {
        $value=(string)$value;return preg_match('/^\s*[=+\-@]/u',$value)?"'".$value:$value;
    }
    public static function build(int $assignmentid,string $used='',string $state=''): array {
        global $DB,$USER;$a=service::assignment($assignmentid);$rows=service::report($assignmentid);$out=[];$policies=[];
        $participants=service::participants($assignmentid);$sealed=[];
        foreach($rows as $row){
            $d=$row['decl'];$u=$row['user'];$review=$row['review'];$current=$review->state??'unreviewed';
            if(!empty($row['submission']->latest)&&$d->status==='submitted'&&$row['submission']->status==='submitted'){$sealed[(int)$d->userid]=true;}
            if($used!==''&&$d->used!==$used){continue;}if($state!==''&&$current!==$state){continue;}
            $p=$row['policy'];$policies[$p->policyid.':'.$p->revision]=['policyid'=>(int)$p->policyid,'revision'=>(int)$p->revision,'name'=>$p->name,'mode'=>$p->mode,'body'=>$p->body];
            $out[]=['declid'=>(int)$d->id,'userid'=>(int)$d->userid,'studentCode'=>$u->idnumber?:$u->username,'fullName'=>fullname($u),
                'submissionid'=>(int)$d->submissionid,'attempt'=>(int)$d->attemptnumber+1,'latestAttempt'=>!empty($row['submission']->latest),
                'submissionStatus'=>$row['submission']->status,'declarationStatus'=>$d->status,'declarationRevision'=>(int)$d->revision,
                'usedAI'=>$d->used,'acknowledged'=>(bool)$d->ack,'tool'=>$d->tool,'purpose'=>$d->purpose,'scope'=>$d->scope,'verification'=>$d->verification,'evidence'=>$d->evidence,
                'policyid'=>(int)$d->policyid,'policyRevision'=>(int)$d->policyrevision,'policyName'=>$p->name,'declaredAt'=>(int)$d->timemodified,'submittedAt'=>(int)$d->submittedat,
                'reviewState'=>$current,'reviewComment'=>$review->comment??'','reviewerId'=>(int)($review->userid??0),'reviewedAt'=>(int)($review->timecreated??0),
                'warning'=>$row['warning'],'contentChanged'=>$row['contentchanged'],'contentHash'=>$d->contenthash,
                'versions'=>array_values($DB->get_records('local_aiusage_declver',['declid'=>$d->id],'revision')),
                'reviews'=>array_values($DB->get_records('local_aiusage_review',['declid'=>$d->id],'id')),
                'replies'=>array_values($DB->get_records('local_aiusage_reply',['declid'=>$d->id],'id')),
                'audit'=>array_values(service::audit_for_decl($d))];
        }
        $rule=service::rule($assignmentid);
        if($rule){$p=service::policy((int)$rule->policyid,(int)$rule->policyrevision);$policies[$p->policyid.':'.$p->revision]=['policyid'=>(int)$p->policyid,'revision'=>(int)$p->revision,'name'=>$p->name,'mode'=>$p->mode,'body'=>$p->body];}
        return ['schema'=>'moodle-aiusage-evidence/v1','generatedAt'=>date(DATE_ATOM),'generatedByMoodleUserId'=>(int)$USER->id,
            'courseid'=>(int)$a->get_course()->id,'courseName'=>$a->get_course()->fullname,'assignmentid'=>$assignmentid,
            'assignmentName'=>$a->get_instance()->name,'cmid'=>(int)$a->get_course_module()->id,
            'activityUrl'=>(new \moodle_url('/mod/assign/view.php',['id'=>$a->get_course_module()->id]))->out(false),
            'rule'=>$rule,'policies'=>array_values($policies),'rows'=>$out,
            'coverage'=>['studentsInScope'=>count($participants),'studentsSealed'=>count(array_intersect_key($participants,$sealed)),
                'pendingStudents'=>array_values(array_map(static fn($u)=>['userid'=>(int)$u->id,'studentCode'=>$u->idnumber?:$u->username,'fullName'=>fullname($u)],array_diff_key($participants,$sealed)))]];
    }
    public static function csv_rows(array $e): array {
        $rows=[['Lớp','Bài tập','Mã sinh viên','Họ tên','Lần nộp','Trạng thái bài nộp','Trạng thái bản khai','Phiên bản bản khai','Tự khai dùng AI',
            'Tên quy định','Phiên bản quy định','Đã xác nhận','Công cụ','Mục đích','Phạm vi hỗ trợ','Tự kiểm chứng','Minh chứng bổ sung','Chốt lúc (ISO 8601)',
            'Rà soát','Nhận xét','ID người rà soát','Rà soát lúc (ISO 8601)','Cảnh báo đối chiếu','Nội dung thay đổi','Mã đối chiếu bài nộp']];
        foreach($e['rows'] as $r){$rows[]=array_map([self::class,'cell'],[$e['courseName'],$e['assignmentName'],$r['studentCode'],$r['fullName'],$r['attempt'],$r['submissionStatus'],$r['declarationStatus'],$r['declarationRevision'],$r['usedAI'],
            $r['policyName'],$r['policyRevision'],$r['acknowledged']?'Có':'Không',$r['tool'],$r['purpose'],$r['scope'],$r['verification'],$r['evidence'],$r['submittedAt']?date(DATE_ATOM,$r['submittedAt']):'',
            $r['reviewState'],$r['reviewComment'],$r['reviewerId'],$r['reviewedAt']?date(DATE_ATOM,$r['reviewedAt']):'',$r['warning'],$r['contentChanged']?'Có':'Không',$r['contentHash']]);}
        return $rows;
    }
}
