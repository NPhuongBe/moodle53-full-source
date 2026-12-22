<?php
// This file is part of Moodle - http://moodle.org/

namespace local_deptdashboard\local;

/** Membership rules shared by LMS course access and course listings. */
final class course_scope {
    /**
     * Whether the catalog should be limited to the current user's own classes.
     *
     * @return bool
     */
    public static function is_personal(): bool {
        return !is_siteadmin() && !has_capability('local/deptdashboard:viewall', \context_system::instance());
    }

    /**
     * Get active enrolments and explicitly assigned teaching roles in accessible courses.
     *
     * @return array Courses indexed by course ID.
     */
    public static function personal_courses(): array {
        global $DB, $USER;
        if (!isloggedin() || isguestuser()) {
            return [];
        }
        $courses = enrol_get_my_courses();
        // A direct teaching role can also be assigned independently of an enrolment.
        $assignments = $DB->get_records_sql(
            "SELECT c.id, c.category, c.fullname, c.shortname, c.visible
               FROM {course} c
              WHERE c.id <> :siteid
                AND EXISTS (SELECT 1 FROM {context} ctx
                               JOIN {role_assignments} ra ON ra.contextid = ctx.id
                               JOIN {role} r ON r.id = ra.roleid
                              WHERE ctx.instanceid = c.id AND ctx.contextlevel = :coursecontext
                                AND ra.userid = :userid AND ra.component = :manualrole
                                AND r.archetype IN ('teacher', 'editingteacher'))",
            ['siteid' => SITEID, 'coursecontext' => CONTEXT_COURSE, 'userid' => $USER->id, 'manualrole' => ''],
        );
        foreach (array_diff_key($assignments, $courses) as $id => $course) {
            $context = \context_course::instance($id);
            if (is_viewing($context) && can_access_course($course, $USER, '', true)) {
                $courses[$id] = $course;
            }
        }
        return $courses;
    }

    /** Visible courses in which the user's previous enrolment has expired. */
    public static function past_courses(): array {
        global $DB, $USER;
        if (!isloggedin() || isguestuser()) {
            return [];
        }
        return $DB->get_records_sql(
            "SELECT c.id, c.fullname, c.shortname, c.category, c.visible
               FROM {course} c
              WHERE c.visible = 1 AND c.id <> :siteid
                AND EXISTS (SELECT 1 FROM {enrol} e
                               JOIN {user_enrolments} ue ON ue.enrolid = e.id
                              WHERE e.courseid = c.id AND ue.userid = :userid
                                AND e.status = :enabled AND ue.status = :active
                                AND ue.timeend > ue.timestart AND ue.timeend <= :today)",
            ['siteid' => SITEID, 'userid' => $USER->id, 'enabled' => ENROL_INSTANCE_ENABLED,
                'active' => ENROL_USER_ACTIVE, 'today' => time()],
        );
    }
}
