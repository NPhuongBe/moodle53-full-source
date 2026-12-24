<?php
namespace local_aiusage;
defined('MOODLE_INTERNAL') || die();
/** CLI-only factory for the explicitly requested ungraded local pilot and rollback fixtures. */
final class pilot {
    public static function create(\stdClass $course,string $name): \assign {
        global $CFG,$DB;
        if(PHP_SAPI!=='cli'||$CFG->wwwroot!=='http://127.0.0.1:8082'){service::fail('Chỉ tạo bài thử trên local bằng CLI.');}
        require_capability('moodle/course:manageactivities',\context_course::instance($course->id));
        require_once($CFG->dirroot.'/course/modlib.php');
        $data=(object)['modulename'=>'assign','module'=>$DB->get_field('modules','id',['name'=>'assign'],MUST_EXIST),
            'name'=>$name,'section'=>0,'visible'=>1,'showdescription'=>1,'intro'=>'Bài tập thử trên local, không tính điểm. Viết khoảng 100–150 từ về lợi ích và giới hạn của AI trong học tập. Có thể dùng AI gợi ý, nhưng cần tự kiểm chứng và khai báo trung thực trong phần Khai báo AI trước khi nộp chính thức.',
            'introformat'=>FORMAT_PLAIN,'alwaysshowdescription'=>1,'submissiondrafts'=>1,'requiresubmissionstatement'=>0,
            'sendnotifications'=>0,'sendstudentnotifications'=>0,'sendlatenotifications'=>0,'duedate'=>0,'allowsubmissionsfromdate'=>0,'cutoffdate'=>0,'gradingduedate'=>0,
            'grade'=>0,'gradepass'=>0,'teamsubmission'=>0,'requireallteammemberssubmit'=>0,'teamsubmissiongroupingid'=>0,
            'blindmarking'=>0,'attemptreopenmethod'=>'manual','maxattempts'=>3,'markingworkflow'=>0,'markingallocation'=>0,
            'markercount'=>0,'optionalmarkercount'=>0,'markinganonymous'=>0,'activityformat'=>0,'timelimit'=>0,'submissionattachments'=>0,
            'groupmode'=>0,'groupingid'=>0,'completion'=>0,'assignsubmission_onlinetext_enabled'=>1,'assignsubmission_onlinetext_wordlimit_enabled'=>0,
            'assignsubmission_file_enabled'=>0,'assignsubmission_comments_enabled'=>0,'assignsubmission_aiusage_enabled'=>0,
            'assignfeedback_comments_enabled'=>0,'assignfeedback_file_enabled'=>0,'assignfeedback_editpdf_enabled'=>0];
        $created=add_moduleinfo($data,$course);
        return service::from_cmid((int)$created->coursemodule);
    }
}
