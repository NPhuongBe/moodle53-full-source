<?php
// This file is part of Moodle - https://moodle.org/

namespace local_deptdashboard\local;

/** Access scope and interpretation for standard Moodle events. */
final class activity_log {
    public const PAGE_SIZE = 50;
    public const SUMMARY_LIMIT = 20000;
    public const EXPORT_LIMIT = 10000;
    private const EXTERNAL_TOOLS = ['mod_lti', 'mod_bigbluebuttonbn', 'mod_zoom', 'mod_teamsmeeting'];
    private const EVENT_FILTERS = [
        'access' => ['loggedin', 'loggedout', 'viewed'],
        'changes' => ['created', 'updated', 'deleted'],
        'submission' => ['started', 'submitted', 'reviewed', 'graded'],
    ];

    public static function event_filters(): array {
        return array_keys(self::EVENT_FILTERS);
    }

    public static function is_admin(): bool {
        return has_capability('moodle/site:config', \context_system::instance());
    }

    /** Get the current user's explicitly assigned teaching courses. */
    public static function teaching_courses(): array {
        global $DB, $USER;
        static $coursesbyuser = [];
        if (!isloggedin() || isguestuser()) {
            return [];
        }
        if (isset($coursesbyuser[$USER->id])) {
            return $coursesbyuser[$USER->id];
        }
        $courses = $DB->get_records_sql(
            "SELECT c.id, c.fullname, c.visible, MAX(CASE WHEN ra.component = :manual THEN 1 ELSE 0 END) AS manualrole
               FROM {role_assignments} ra
               JOIN {role} r ON r.id = ra.roleid
               JOIN {context} ctx ON ctx.id = ra.contextid
               JOIN {course} c ON c.id = ctx.instanceid
              WHERE ra.userid = :teacher AND ctx.contextlevel = :coursecontext
                AND r.archetype IN ('teacher', 'editingteacher')
           GROUP BY c.id, c.fullname, c.visible",
            ['teacher' => $USER->id, 'coursecontext' => CONTEXT_COURSE, 'manual' => ''],
        );
        foreach ($courses as $id => $course) {
            $context = \context_course::instance($id);
            if ((!is_enrolled($context, null, '', true) && !($course->manualrole && is_viewing($context))) ||
                    !can_access_course($course, $USER, '', true)) {
                unset($courses[$id]);
            }
        }
        return $coursesbyuser[$USER->id] = array_keys($courses);
    }

    /** Construct an identical access scope for listings and aggregates. */
    public static function query(int $from, int $until, string $account, string $kind = '', int $courseid = 0, int $cmid = 0): array {
        global $DB, $USER;
        $source = '{logstore_standard_log}';
        $where = 'l.timecreated >= :fromtime AND l.timecreated < :untiltime AND u.deleted = 0';
        $params = ['fromtime' => $from, 'untiltime' => $until];
        if (isset(self::EVENT_FILTERS[$kind])) {
            [$actions, $actionparams] = $DB->get_in_or_equal(self::EVENT_FILTERS[$kind], SQL_PARAMS_NAMED, 'action');
            $where .= " AND l.action $actions";
            $params += $actionparams;
        }
        if ($courseid > 0) {
            $where .= ' AND l.courseid = :filtercourse';
            $params['filtercourse'] = $courseid;
        }
        if ($cmid > 0) {
            $where .= ' AND l.contextlevel = :filtercontext AND l.contextinstanceid = :filtermodule';
            $params += ['filtercontext' => CONTEXT_MODULE, 'filtermodule' => $cmid];
        }
        if ($account !== '') {
            $accountcondition = $DB->sql_equal('email', ':email', false) . ' OR ' .
                $DB->sql_equal('idnumber', ':studentcode', false) . ' OR ' . $DB->sql_equal('username', ':username', false);
            $matches = $DB->get_fieldset_select('user', 'id', "deleted = 0 AND ($accountcondition)",
                array_fill_keys(['email', 'studentcode', 'username'], $account));
            if ($matches) {
                [$matchsql, $matchparams] = $DB->get_in_or_equal($matches, SQL_PARAMS_NAMED, 'accountid');
                $where .= " AND l.userid $matchsql";
                $params += $matchparams;
            } else {
                $where .= ' AND 1 = 0';
            }
        }
        if (!self::is_admin()) {
            $courses = self::teaching_courses();
            if (!$courses) {
                throw new \required_capability_exception(\context_system::instance(), 'moodle/site:config', 'nopermissions', '');
            }
            [$insql, $inparams] = $DB->get_in_or_equal($courses, SQL_PARAMS_NAMED, 'teachcourse');
            $source = "(SELECT ownlog.* FROM {logstore_standard_log} ownlog
                         WHERE ownlog.userid = :ownuserid AND ownlog.timecreated >= :ownfrom AND ownlog.timecreated < :ownuntil
                           AND ownlog.anonymous = 0 AND (ownlog.realuserid IS NULL OR ownlog.realuserid = 0)
                        UNION ALL
                        SELECT l.* FROM {logstore_standard_log} l
                         WHERE l.courseid $insql AND l.userid <> :otherthan
                           AND l.timecreated >= :coursefrom AND l.timecreated < :courseuntil
                           AND l.anonymous = 0 AND (l.realuserid IS NULL OR l.realuserid = 0)
                           AND l.contextlevel IN (:courselevel, :modulelevel)
                          AND EXISTS (SELECT 1 FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
                                       WHERE ue.userid = l.userid AND e.courseid = l.courseid
                                         AND ue.status = :enrolled AND e.status = :enabled
                                         AND ue.timestart <= :started AND (ue.timeend = 0 OR ue.timeend > :notexpired)
                                         AND ue.timecreated <= l.timecreated AND ue.timestart <= l.timecreated)
                          AND EXISTS (SELECT 1 FROM {role_assignments} ra JOIN {role} r ON r.id = ra.roleid
                                        JOIN {context} ctx ON ctx.id = ra.contextid
                                       WHERE ra.userid = l.userid AND ctx.instanceid = l.courseid
                                         AND ctx.contextlevel = :rolelevel AND r.archetype = :studentrole))";
            $params += $inparams + ['ownuserid' => $USER->id, 'otherthan' => $USER->id,
                'ownfrom' => $from, 'ownuntil' => $until, 'coursefrom' => $from, 'courseuntil' => $until,
                'courselevel' => CONTEXT_COURSE, 'modulelevel' => CONTEXT_MODULE,
                'rolelevel' => CONTEXT_COURSE, 'studentrole' => 'student', 'enrolled' => ENROL_USER_ACTIVE,
                'enabled' => ENROL_INSTANCE_ENABLED, 'started' => time(), 'notexpired' => time()];
        }
        $fromsql = "FROM $source l JOIN {user} u ON u.id = l.userid
                    LEFT JOIN {course} c ON c.id = l.courseid WHERE $where";
        return [$fromsql, $params];
    }

    /** Prevent spreadsheet programs from interpreting exported text as a formula. */
    public static function csv_cell(string $value): string {
        return preg_match('/^(?:[\t\r\n]|[\x00-\x20]*[=+@-])/u', $value) ? "'" . $value : $value;
    }

    /** Get a localized event label, retaining the source action for retired plugins. */
    public static function event_label(\stdClass $event): string {
        $label = match ($event->action . ':' . $event->target) {
            'viewed:course' => 'activitylogviewcourse',
            'viewed:course_module' => 'activitylogviewmodule',
            'loggedin:user' => 'activityloglogin',
            'loggedout:user' => 'activityloglogout',
            'viewed:discussion' => 'activitylogviewdiscussion',
            'created:post' => 'activitylogpost',
            'submitted:submission', 'submitted:assessable' => 'activitylogsubmitted',
            'started:attempt' => 'activitylogstartattempt',
            'submitted:attempt' => 'activitylogsubmitattempt',
            default => '',
        };
        if ($label !== '') {
            return get_string($label, 'local_deptdashboard');
        }
        $class = $event->eventname;
        if (is_subclass_of($class, \core\event\base::class)) {
            return $class::get_name();
        }
        return get_string('activitylogfallback', 'local_deptdashboard', $event->action . ' · ' . $event->target);
    }

    public static function external_tool(\stdClass $event): bool {
        return in_array($event->component, self::EXTERNAL_TOOLS, true);
    }

    /** Estimate activity from consecutive browser/app events within 30 minutes. */
    public static function summary(string $fromsql, array $params): array {
        global $DB;
        $records = $DB->get_records_sql(
            "SELECT l.id, l.userid, l.courseid, l.timecreated, l.component, c.fullname AS coursename $fromsql
                 AND l.origin IN ('web', 'ws') ORDER BY l.userid, l.timecreated, l.id",
            $params, 0, self::SUMMARY_LIMIT + 1,
        );
        $truncated = count($records) > self::SUMMARY_LIMIT;
        $previous = null;
        $courses = [];
        $online = $external = 0;
        foreach (array_slice($records, 0, self::SUMMARY_LIMIT) as $event) {
            $external += self::external_tool($event);
            $interval = $previous && $previous->userid === $event->userid ? $event->timecreated - $previous->timecreated : 0;
            if ($interval > 0 && $interval <= 1800) {
                $online += $interval;
                if ($event->coursename && (int) $event->courseid !== SITEID && $event->courseid === $previous->courseid) {
                    $course = $courses[$event->courseid] ?? ['name' => $event->coursename, 'seconds' => 0];
                    $course['seconds'] += $interval;
                    $courses[$event->courseid] = $course;
                }
            }
            $previous = $event;
        }
        return ['online' => $online, 'external' => $external, 'courses' => array_values($courses), 'truncated' => $truncated];
    }
}
