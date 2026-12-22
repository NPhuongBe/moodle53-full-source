<?php
// This file is part of Moodle - https://moodle.org/

namespace local_deptdashboard\local;

/** Course-level evidence calculated from Moodle's original records. */
final class learning_evidence {
    /** Build the indicators and per-activity counts shown in the dashboard. */
    public static function collect(\stdClass $course, \completion_info $completion, array $modules, int $now): array {
        global $DB;
        $courseparams = ['evidencecourse' => $course->id];
        [$learners, $learnerparams] = get_enrolled_sql(\context_course::instance($course->id),
            'moodle/course:isincompletionreports', 0, true);
        $roster = "($learners)";
        $enrolled = $DB->count_records_sql("SELECT COUNT(1) FROM $roster roster", $learnerparams);
        $participating = $DB->count_records_sql(
            "SELECT COUNT(DISTINCT l.userid) FROM {logstore_standard_log} l
              WHERE l.courseid = :evidencecourse AND l.userid IN $roster AND l.anonymous = 0
                AND (l.realuserid IS NULL OR l.realuserid = 0) AND l.edulevel = :participating
                AND l.timecreated >= :periodstart AND l.timecreated <= :periodend",
            $courseparams + $learnerparams + ['participating' => \core\event\base::LEVEL_PARTICIPATING,
                'periodstart' => $now - 30 * DAYSECS, 'periodend' => $now],
        );

        $assignments = $DB->get_records_sql_menu(
            "SELECT s.assignment, COUNT(1) FROM {assign_submission} s JOIN {assign} a ON a.id = s.assignment
              WHERE a.course = :evidencecourse AND s.latest = 1 AND s.status = :submitted GROUP BY s.assignment",
            $courseparams + ['submitted' => 'submitted'],
        );
        $quizzes = $DB->get_records_sql_menu(
            "SELECT qa.quiz, COUNT(1) FROM {quiz_attempts} qa JOIN {quiz} q ON q.id = qa.quiz
              WHERE q.course = :evidencecourse AND qa.preview = 0 AND qa.state = :finished GROUP BY qa.quiz",
            $courseparams + ['finished' => 'finished'],
        );
        $feedbacktext = $DB->sql_compare_text('g.feedback', 255);
        $feedback = $DB->count_records_sql(
            "SELECT COUNT(DISTINCT g.userid) FROM {grade_grades} g JOIN {grade_items} i ON i.id = g.itemid
              WHERE i.courseid = :evidencecourse AND g.userid IN $roster
                AND g.feedback IS NOT NULL AND $feedbacktext <> :emptyfeedback",
            $courseparams + $learnerparams + ['emptyfeedback' => ''],
        );
        $assignmentcomments = null;
        $assignmentfiles = null;
        if ($DB->get_manager()->table_exists('assignfeedback_comments')) {
            $commenttext = $DB->sql_compare_text('f.commenttext', 255);
            $assignmentcomments = $DB->count_records_sql(
                "SELECT COUNT(DISTINCT g.userid) FROM {assignfeedback_comments} f JOIN {assign_grades} g ON g.id = f.grade
                  JOIN {assign} a ON a.id = g.assignment WHERE a.course = :evidencecourse AND g.userid IN $roster
                    AND f.commenttext IS NOT NULL AND $commenttext <> :emptycomment",
                $courseparams + $learnerparams + ['emptycomment' => ''],
            );
        }
        if ($DB->get_manager()->table_exists('assignfeedback_file')) {
            $assignmentfiles = $DB->count_records_sql(
                "SELECT COUNT(DISTINCT g.userid) FROM {assignfeedback_file} f JOIN {assign_grades} g ON g.id = f.grade
                  JOIN {assign} a ON a.id = g.assignment WHERE a.course = :evidencecourse AND g.userid IN $roster AND f.numfiles > 0",
                $courseparams + $learnerparams,
            );
        }
        $graded = $DB->count_records_sql(
            "SELECT COUNT(DISTINCT g.userid) FROM {grade_grades} g JOIN {grade_items} i ON i.id = g.itemid
              WHERE i.courseid = :evidencecourse AND i.itemtype = :coursetotal AND g.userid IN $roster AND g.finalgrade IS NOT NULL",
            $courseparams + $learnerparams + ['coursetotal' => 'course'],
        );

        $published = $tracked = $submitted = $finished = 0;
        $byactivity = $trackedids = [];
        foreach ($modules as $cm) {
            $published += $cm->visible && $cm->visibleoncoursepage && $cm->get_section_info()->visible;
            $istracked = (bool) $completion->is_enabled($cm);
            if ($istracked) {
                $trackedids[] = $cm->id;
                $tracked++;
            }
            $assessment = null;
            if ($cm->modname === 'assign') {
                $assessment = (int) ($assignments[$cm->instance] ?? 0);
                $submitted += $assessment;
            } else if ($cm->modname === 'quiz') {
                $assessment = (int) ($quizzes[$cm->instance] ?? 0);
                $finished += $assessment;
            }
            $byactivity[$cm->id] = ['assessment' => $assessment, 'completed' => $istracked ? 0 : null];
        }

        $coursecompleted = $completion->is_enabled() && $completion->has_criteria() ? $DB->count_records_sql(
            "SELECT COUNT(DISTINCT cc.userid) FROM {course_completions} cc
              WHERE cc.course = :evidencecourse AND cc.timecompleted > 0 AND cc.userid IN $roster",
            $courseparams + $learnerparams,
        ) : null;
        $activitycompleted = null;
        if ($trackedids) {
            [$states, $stateparams] = $DB->get_in_or_equal([COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS, COMPLETION_COMPLETE_FAIL],
                SQL_PARAMS_NAMED, 'completionstate');
            [$insql, $activityparams] = $DB->get_in_or_equal($trackedids, SQL_PARAMS_NAMED, 'trackedcm');
            $condition = "FROM {course_modules_completion} mc WHERE mc.coursemoduleid $insql
                            AND mc.completionstate $states AND mc.userid IN $roster";
            $params = $learnerparams + $stateparams + $activityparams;
            $activitycompleted = $DB->count_records_sql("SELECT COUNT(DISTINCT mc.userid) $condition", $params);
            $counts = $DB->get_records_sql_menu("SELECT mc.coursemoduleid, COUNT(DISTINCT mc.userid) $condition
                                                GROUP BY mc.coursemoduleid", $params);
            foreach ($counts as $cmid => $count) {
                $byactivity[$cmid]['completed'] = (int) $count;
            }
        }

        $metrics = [
            'organisation' => ['activities' => count($modules), 'published' => $published],
            'participation' => ['active' => $participating, 'enrolled' => $enrolled],
            'assessment' => ['submissions' => $submitted, 'attempts' => $finished],
            'feedback' => ['learners' => $feedback, 'comments' => $assignmentcomments, 'files' => $assignmentfiles],
            'results' => ['graded' => $graded],
            'completion' => ['tracked' => $tracked, 'activity' => $activitycompleted, 'course' => $coursecompleted],
        ];
        return ['metrics' => $metrics, 'activities' => $byactivity];
    }
}
