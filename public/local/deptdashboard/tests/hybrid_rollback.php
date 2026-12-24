<?php
// Local statistics regression checks. Reuses existing accounts; all fixture writes roll back.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--run-local-rollback') { exit(1); }
define('CLI_SCRIPT', true);
require('D:/LMS/Moodle3113Stage/moodle-5.3-release/config.php');
if ($CFG->wwwroot !== 'http://127.0.0.1:8082') { throw new RuntimeException('Local test only'); }
spl_autoload_register(static function(string $class): void {
    $prefix='local_deptdashboard\\';
    if (str_starts_with($class,$prefix)) {
        $file=__DIR__.'/../classes/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php';
        if (is_file($file)) { require_once($file); }
    }
}, true, true);
require_once($CFG->dirroot.'/course/lib.php');
\core\session\manager::set_user(get_admin());
$tables=['user','course','course_categories','context','enrol','user_enrolments','role_assignments'];
$counts=static function()use($DB,$tables):array{$r=[];foreach($tables as $t){$r[$t]=$DB->count_records($t);}return $r;};
$before=$counts();
$check=static function(bool $ok,string $label):void{if(!$ok){throw new RuntimeException('FAILED '.$label);}echo 'PASS ',$label,PHP_EOL;};
$transaction=$DB->start_delegated_transaction();
$failure=null;
$stage='select existing accounts';
try {
    $student=$DB->get_record_sql("SELECT TOP 1 u.* FROM {user} u WHERE u.deleted=0 AND u.suspended=0 AND u.confirmed=1
        AND EXISTS(SELECT 1 FROM {role_assignments} ra JOIN {role} r ON r.id=ra.roleid WHERE ra.userid=u.id AND r.archetype=:type)
        ORDER BY u.id",['type'=>'student']);
    $teacher=$DB->get_record_sql("SELECT TOP 1 u.* FROM {user} u WHERE u.deleted=0 AND u.suspended=0 AND u.confirmed=1 AND u.id<>:sid
        AND EXISTS(SELECT 1 FROM {role_assignments} ra JOIN {role} r ON r.id=ra.roleid WHERE ra.userid=u.id AND r.archetype IN ('editingteacher','teacher'))
        ORDER BY u.id",['sid'=>$student->id]);
    if (!$student || !$teacher) { throw new RuntimeException('Existing fixture accounts unavailable'); }
    $stage='create fixture categories';
    $suffix=bin2hex(random_bytes(4));
    $year=core_course_category::create(['name'=>'Năm học 2098-2099','parent'=>0]);
    $semester=core_course_category::create(['name'=>'Học kỳ I','parent'=>$year->id]);
    $cohort=core_course_category::create(['name'=>'Khóa 99','parent'=>$semester->id]);
    $department=core_course_category::create(['name'=>'Hybrid fixture '.$suffix,'parent'=>$cohort->id]);
    $stage='create fixture course';
    $course=create_course((object)['category'=>$department->id,'fullname'=>'Synthetic hybrid '.$suffix,
        'shortname'=>'HYBRID-'.$suffix,'visible'=>0,'newsitems'=>0,'startdate'=>strtotime('2026-08-01'),'enddate'=>strtotime('2026-09-01')]);
    $context=context_course::instance($course->id);
    $stage='look up fixture roles';
    $studentrole=$DB->get_field('role','id',['archetype'=>'student'],MUST_EXIST);
    $teacherrole=$DB->get_field('role','id',['archetype'=>'editingteacher'],MUST_EXIST);
    $stage='enrol existing fixture accounts';
    $manual=enrol_get_plugin('manual');
    $instance=$DB->get_record('enrol',['courseid'=>$course->id,'enrol'=>'manual']);
    if (!$instance) {
        $enrolid=$manual->add_instance($course,['status'=>ENROL_INSTANCE_ENABLED,'customint1'=>0]);
        $instance=$DB->get_record('enrol',['id'=>$enrolid],'*',MUST_EXIST);
    }
    $instance->customint1=0;
    $manual->enrol_user($instance,$student->id,$studentrole,strtotime('2026-08-01'),0);
    role_assign($teacherrole,$teacher->id,$context->id);
    $insert=static function(int $userid,string $time,string $event,string $crud,int $level)use($DB,$course,$context):void{
        $DB->insert_record('logstore_standard_log',(object)['eventname'=>$event,'component'=>'core','action'=>$crud==='r'?'viewed':'updated',
            'target'=>'course','objecttable'=>'course','objectid'=>$course->id,'crud'=>$crud,'edulevel'=>$level,
            'contextid'=>$context->id,'contextlevel'=>CONTEXT_COURSE,'contextinstanceid'=>$course->id,'userid'=>$userid,
            'courseid'=>$course->id,'other'=>'{}','timecreated'=>strtotime($time),'origin'=>'web','ip'=>'127.0.0.1','anonymous'=>0]);
    };
    $stage='insert fixture events';
    foreach(['2026-08-01 23:55:00','2026-08-02 00:05:00','2026-08-02 10:00:00'] as $time) {
        $insert($student->id,$time,'\\core\\event\\course_viewed','r',\core\event\base::LEVEL_PARTICIPATING);
    }
    $insert($teacher->id,'2026-08-02 11:00:00','\\core\\event\\course_viewed','r',\core\event\base::LEVEL_PARTICIPATING);
    $insert($student->id,'2026-08-02 12:00:00','\\mod_assign\\event\\assessable_submitted','c',\core\event\base::LEVEL_PARTICIPATING);
    $insert($student->id,'2026-08-03 12:00:00','\\mod_assign\\event\\assessable_submitted','c',\core\event\base::LEVEL_PARTICIPATING);
    $insert($teacher->id,'2026-08-02 13:00:00','\\mod_resource\\event\\course_module_updated','u',\core\event\base::LEVEL_TEACHING);
    $dates=[strtotime('2026-08-01'),strtotime('2026-09-01')-1];
    $stage='calculate fixture report';
    $report=\local_deptdashboard\local\dashboard::report(0,$year->id,$semester->id,0,20,$dates,new DateTimeZone('Asia/Ho_Chi_Minh'));
    $totals=$report['totals'];
    $check($totals['courses']===1 && $totals['withteachers']===1,'course and teacher scope');
    $check($totals['lecturers']===1 && $totals['activelecturers']===1,'unique active lecturer');
    $check($totals['learningstudents']===1 && $totals['enrolledstudents']===1,'unique learner across multiple days');
    $check($totals['studentcourseviews']===3,'teacher views excluded from student visits');
    $check($report['daily']['visits']===['2026-08-01'=>1,'2026-08-02'=>2], 'local midnight chart buckets');
    $check(array_sum($report['daily']['visits'])===$totals['studentcourseviews'],'chart totals match indicators');
    $rows=\local_deptdashboard\local\dashboard::activity_export_rows(0,$year->id,$semester->id,'student',$dates);
    $check(count($rows)===1 && $rows[0]['activitycount']===2 && $rows[0]['coursecount']===1,'export matches distinct learning events');
    $teacherrows=\local_deptdashboard\local\dashboard::activity_export_rows(0,$year->id,$semester->id,'teacher',$dates);
    $check(count($teacherrows)===1 && $teacherrows[0]['activitycount']===1,'teacher export matches indicator');
    $outside=$DB->get_field_sql('SELECT MIN(id) FROM {course} WHERE id<>:site AND category<>:cat',['site'=>SITEID,'cat'=>$department->id]);
    $blocked=false;
    try{\local_deptdashboard\local\dashboard::report(0,$year->id,$semester->id,onlycourseid:(int)$outside);}catch(moodle_exception $e){$blocked=$e->errorcode==='nopermissions';}
    $check($blocked,'outside course rejected before report');
    $check($DB->count_records('user')===$before['user'],'no accounts created');
} catch(Throwable $e) { $failure=$e; }
try { $transaction->rollback(new RuntimeException('Expected fixture rollback')); } catch(RuntimeException $e) {
    if ($e->getMessage()!=='Expected fixture rollback') { throw $e; }
}
if ($failure) { echo 'Test failed at: ',$stage,PHP_EOL; echo 'Failure: ',get_class($failure),' ',($failure->errorcode ?? $failure->getMessage()),PHP_EOL; throw $failure; }
$check($counts()===$before,'all fixture business data rolled back');
echo 'Hybrid regression checks completed',PHP_EOL;
