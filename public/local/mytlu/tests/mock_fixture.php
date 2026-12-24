<?php
if(PHP_SAPI!=='cli'||!defined('DQT_MOCK_TEST')){exit(1);}
define('DQT_TEMPLATE_TEST',true);require(__DIR__.'/template_fixture.php');
try{
    $mockTables=['local_mytlu_mockrun','local_mytlu_mockmark','local_mytlu_mocktry'];$mockBefore=[];
    foreach($mockTables as $t){$mockBefore[$t]=$DB->count_records($t);}
    [$skip,$skipparams]=$DB->get_in_or_equal(array_unique(array_merge(array_keys(get_admins()),[(int)$CFG->siteguest,(int)$fixtureTeacher->id])),SQL_PARAMS_NAMED,'skip',false);
    $mockStudents=array_values($DB->get_records_sql("SELECT TOP 3 u.* FROM {user} u WHERE u.deleted=0 AND u.suspended=0 AND u.confirmed=1 AND u.id $skip
        AND EXISTS(SELECT 1 FROM {role_assignments} ra JOIN {role} r ON r.id=ra.roleid WHERE ra.userid=u.id AND r.archetype='student') ORDER BY u.id",$skipparams));
    if(count($mockStudents)!==3){throw new RuntimeException('Existing test learners unavailable');}
    $mockCourseId=(int)$fixtureCourses[0]->id;$mockContext=context_course::instance($mockCourseId);
    $mockManual=enrol_get_plugin('manual');$mockEnrol=$DB->get_record('enrol',['courseid'=>$mockCourseId,'enrol'=>'manual']);
    if(!$mockEnrol){$mockEnrolId=$mockManual->add_instance($fixtureCourses[0],['status'=>ENROL_INSTANCE_ENABLED,'customint1'=>0]);$mockEnrol=$DB->get_record('enrol',['id'=>$mockEnrolId],'*',MUST_EXIST);}
    $mockEnrol->customint1=0;$mockStudentRole=(int)$DB->get_field('role','id',['archetype'=>'student'],MUST_EXIST);
    foreach($mockStudents as $i=>$student){
        $mockManual->enrol_user($mockEnrol,$student->id,$mockStudentRole);
        foreach($fixtureItems[$mockCourseId] as $j=>$itemid){
            $values=[[8,7],[6,9],[null,null]];
            $DB->insert_record('grade_grades',(object)['itemid'=>$itemid,'userid'=>$student->id,'rawgrademin'=>0,'rawgrademax'=>10,
                'finalgrade'=>$values[$i][$j],'hidden'=>0,'excluded'=>0]);
        }
    }
    $mockManual->enrol_user($mockEnrol,$fixtureTeacher->id,$fixtureTeacherRole);
    $DB->set_field('grade_items','needsupdate',0,['courseid'=>$mockCourseId]);
    $mockInput=['templateid'=>(int)$fixtureTemplate->id,'templaterevision'=>1,'rows'=>array_map(static fn($id)=>['itemid'=>$id],$fixtureItems[$mockCourseId])];
    $mockFormula=\local_mytlu\formula_service::save($mockCourseId,$mockInput,0);
    $mockGradeSnapshot=static function()use($DB,$mockCourseId):string{return serialize([
        $DB->get_records('grade_items',['courseid'=>$mockCourseId],'id'),
        $DB->get_records_sql('SELECT gg.* FROM {grade_grades} gg JOIN {grade_items} gi ON gi.id=gg.itemid WHERE gi.courseid=? ORDER BY gg.id',[$mockCourseId]),
        $DB->count_records('grade_grades_history')]);};
    $mockOriginalGrades=$mockGradeSnapshot();
    $mockFinish=static function()use($fixtureFinish,$fixtureCheck,$mockBefore,$DB):void{
        $fixtureFinish();foreach($mockBefore as $t=>$n){$fixtureCheck($DB->count_records($t)===$n,'rollback restores '.$t);}
    };
}catch(Throwable $e){$fixtureFinish();throw $e;}
