<?php
namespace local_deptdashboard\local;

defined('MOODLE_INTERNAL') || die();

/** Read-only statistics for categories the current user is allowed to manage. */
class dashboard {
    /** Number of course rows shown on one dashboard page. */
    public const COURSES_PER_PAGE = 20;

    /** Whether the user can view every department, including institution-wide totals. */
    public static function can_view_all(): bool {
        return is_siteadmin() || has_capability('local/deptdashboard:viewall', \context_system::instance());
    }

    /** Whether the user has any dashboard scope assigned. */
    public static function can_access_dashboard(): bool {
        if (self::can_view_all()) {
            return true;
        }
        $allcategories = self::all_categories();
        foreach ($allcategories as $category) {
            $parent = $allcategories[$category->parent] ?? null;
            if ($parent && self::is_cohort_category($parent->name) &&
                    has_capability('local/deptdashboard:view', \context_coursecat::instance((int)$category->id))) {
                return true;
            }
        }
        return false;
    }

    /** Whether the current account is allowed to view a concrete department category. */
    private static function can_view_department_category(object $category): bool {
        return self::can_view_all() || has_capability('local/deptdashboard:view',
            \context_coursecat::instance((int)$category->id));
    }

    /** Required evidence types shown in the course checklist. */
    public static function material_types(): array {
        return ['slides', 'references', 'syllabus'];
    }

    /** Return the department categories this user is permitted to view. */
    public static function department_categories(): array {
        $allcategories = self::all_categories();
        $departments = [];
        foreach ($allcategories as $category) {
            $parent = $allcategories[$category->parent] ?? null;
            if (!$parent || !self::is_cohort_category($parent->name)) {
                continue;
            }
            $key = self::normalise_department($category->name);
            $permitted = self::can_view_all() || has_capability('local/deptdashboard:view',
                \context_coursecat::instance((int)$category->id));
            if ($key !== '' && $permitted && !isset($departments[$key])) {
                $departments[$key] = $category;
            }
        }
        uasort($departments, static function($left, $right): int {
            return strnatcasecmp($left->name, $right->name);
        });
        $result = [];
        foreach ($departments as $category) {
            $result[$category->id] = $category;
        }
        return $result;
    }

    /** Return all category records for hierarchy checks. */
    private static function all_categories(): array {
        global $DB;
        return $DB->get_records('course_categories', null, 'sortorder ASC, id ASC', 'id, name, path, parent');
    }

    /** Return one in-memory department/year/semester catalog for dependent filter controls. */
    public static function filter_catalog(): array {
        $departments = self::department_categories();
        $all = self::all_categories();
        $yearnodes = [];
        foreach ($all as $category) {
            if (preg_match('/^n[aă]m\\s*h[oọ]c\\b/iu', trim($category->name))) {
                $yearnodes[$category->id] = $category;
            }
        }
        $catalog = [];
        foreach ($departments as $departmentid => $department) {
            $departmentkey = self::normalise_department($department->name);
            $departmentyears = [];
            $departmentsemesters = [];
            foreach ($yearnodes as $year) {
                $semesters = [];
                foreach ($all as $root) {
                    $parent = $all[$root->parent] ?? null;
                    if (!$parent || !self::is_cohort_category($parent->name) ||
                            self::normalise_department($root->name) !== $departmentkey ||
                            !self::can_view_department_category($root) ||
                            !self::is_category_descendant_path($root->path, $year->path)) {
                        continue;
                    }
                    foreach (array_filter(explode('/', $root->path)) as $ancestorid) {
                        $ancestor = $all[(int)$ancestorid] ?? null;
                        if ($ancestor && self::is_category_descendant_path($ancestor->path, $year->path) &&
                                preg_match('/^h[oọ]c\\s*k[yỳ]\\b/iu', trim($ancestor->name))) {
                            $semesters[$ancestor->id] = $ancestor;
                        }
                    }
                }
                if ($semesters) {
                    uasort($semesters, static function($a, $b): int { return strnatcasecmp($a->name, $b->name); });
                    $departmentyears[$year->id] = $year;
                    $departmentsemesters[$year->id] = $semesters;
                }
            }
            uasort($departmentyears, static function($a, $b): int { return strnatcasecmp($a->name, $b->name); });
            $catalog[$departmentid] = ['years' => $departmentyears, 'semesters' => $departmentsemesters];
        }
        if (self::can_view_all()) {
            $years = self::academic_years(0);
            $semesters = [];
            foreach ($years as $yearid => $year) {
                $semesters[$yearid] = self::semesters(0, (int)$yearid);
            }
            $catalog = [0 => ['years' => $years, 'semesters' => $semesters]] + $catalog;
        }
        return $catalog;
    }

    /** Return academic years containing this department, or all years for the institution option. */
    public static function academic_years(int $categoryid): array {
        $departments = self::department_categories();
        if ($categoryid !== 0 && !isset($departments[$categoryid])) {
            return [];
        }
        $keys = $categoryid === 0 ? self::department_keys() :
            [self::normalise_department($departments[$categoryid]->name) => true];
        $all = self::all_categories();
        $years = [];
        foreach ($all as $year) {
            if (!preg_match('/^n[aă]m\\s*h[oọ]c\\b/iu', trim($year->name))) {
                continue;
            }
            foreach ($all as $root) {
                $parent = $all[$root->parent] ?? null;
                if ($parent && self::is_cohort_category($parent->name) &&
                        isset($keys[self::normalise_department($root->name)]) &&
                        self::can_view_department_category($root) &&
                        self::is_category_descendant_path($root->path, $year->path)) {
                    $years[$year->id] = $year;
                    break;
                }
            }
        }
        uasort($years, static function($a, $b): int { return strnatcasecmp($a->name, $b->name); });
        return $years;
    }

    /** Return semesters available for a department and year, or across departments for leadership. */
    public static function semesters(int $categoryid, int $yearid): array {
        $years = self::academic_years($categoryid);
        if (!isset($years[$yearid])) {
            return [];
        }
        $keys = $categoryid === 0 ? self::department_keys() :
            [self::normalise_department(self::department_categories()[$categoryid]->name) => true];
        $all = self::all_categories();
        $semesters = [];
        foreach ($all as $root) {
            $parent = $all[$root->parent] ?? null;
            if (!$parent || !self::is_cohort_category($parent->name) ||
                    !isset($keys[self::normalise_department($root->name)]) ||
                    !self::can_view_department_category($root) ||
                    !self::is_category_descendant_path($root->path, $years[$yearid]->path)) {
                continue;
            }
            foreach (array_filter(explode('/', $root->path)) as $ancestorid) {
                $ancestor = $all[(int)$ancestorid] ?? null;
                if ($ancestor && preg_match('/^h[oọ]c\\s*k[yỳ]\\b/iu', trim($ancestor->name))) {
                    $semesters[$ancestor->id] = $ancestor;
                }
            }
        }
        uasort($semesters, static function($a, $b): int { return strnatcasecmp($a->name, $b->name); });
        return $semesters;
    }

    /** Add the observed course date bounds to a semester label. */
    public static function semester_label(object $semester): string {
        global $DB;
        $managed = self::all_categories();
        $categoryids = [];
        foreach ($managed as $category) {
            if (self::is_category_descendant_path($category->path, $semester->path)) {
                $categoryids[] = (int)$category->id;
            }
        }
        if (!$categoryids) {
            return format_string($semester->name) . ' (' . get_string('datesunknown', 'local_deptdashboard') . ')';
        }
        [$filter, $params] = self::category_course_filter($categoryids, 'semesterdate');
        $bounds = $DB->get_record_sql("SELECT MIN(NULLIF(startdate, 0)) AS startdate,
                MAX(NULLIF(enddate, 0)) AS enddate FROM {course} WHERE id {$filter}", $params);
        $start = (int)($bounds->startdate ?? 0);
        $end = (int)($bounds->enddate ?? 0);
        $dates = ($start && $end >= $start) ? userdate($start, get_string('strftimedate', 'langconfig')) . '–' .
            userdate($end, get_string('strftimedate', 'langconfig')) : get_string('datesunknown', 'local_deptdashboard');
        return format_string($semester->name) . ' (' . $dates . ')';
    }

    /** Format a count as numerator / denominator with a percentage. */
    public static function ratio(int $numerator, int $denominator): string {
        $percentage = $denominator > 0 ? number_format(($numerator / $denominator) * 100, 2, ',', '.') : '0,00';
        return $numerator . ' / ' . $denominator . ' (' . $percentage . '%)';
    }

    /** Moodle category paths end in a slash; compare them without adding a duplicate separator. */
    private static function is_category_descendant_path(string $candidate, string $ancestor): bool {
        return strpos(rtrim($candidate, '/') . '/', rtrim($ancestor, '/') . '/') === 0;
    }

    /** Identify cohort nodes such as "Khóa 68" or "K68". */
    private static function is_cohort_category(string $name): bool {
        $name = \core_text::strtolower(trim($name));
        $name = preg_replace('/\s+/u', ' ', $name);
        return (bool)preg_match('/^(?:kh[oó]a\s*\d{2,4}|k\d{2,4})$/u', $name);
    }

    /** Return normalized department names available to this user's dashboard. */
    private static function department_keys(): array {
        $keys = [];
        foreach (self::department_categories() as $category) {
            $key = self::normalise_department($category->name);
            if ($key !== '') {
                $keys[$key] = true;
            }
        }
        return $keys;
    }

    /** Resolve a department or institution selection to course categories for one year and optional semester. */
    private static function department_scope(int $categoryid, int $yearid, int $semesterid): array {
        $departments = self::department_categories();
        if ($categoryid === 0 && self::can_view_all()) {
            $selected = (object)['id' => 0, 'name' => get_string('allinstitution', 'local_deptdashboard')];
            $departmentkeys = self::department_keys();
        } else if (isset($departments[$categoryid])) {
            $selected = $departments[$categoryid];
            $departmentkeys = [self::normalise_department($selected->name) => true];
        } else {
            throw new \moodle_exception('nopermissions', 'error', '', 'view department dashboard');
        }
        $years = self::academic_years($categoryid);
        $semesters = self::semesters($categoryid, $yearid);
        if (!isset($years[$yearid]) || ($semesterid && !isset($semesters[$semesterid]))) {
            return [$selected, [], $departmentkeys];
        }
        $allcategories = self::all_categories();
        $departmentroots = [];
        $scopepath = $semesterid ? $semesters[$semesterid]->path : $years[$yearid]->path;
        foreach ($allcategories as $category) {
            $parent = $allcategories[$category->parent] ?? null;
            if ($parent && self::is_cohort_category($parent->name) &&
                    isset($departmentkeys[self::normalise_department($category->name)]) &&
                    self::can_view_department_category($category) &&
                    self::is_category_descendant_path($category->path, $scopepath)) {
                $departmentroots[] = $category;
            }
        }
        $categoryids = [];
        foreach ($allcategories as $category) {
            foreach ($departmentroots as $root) {
                if (self::is_category_descendant_path($category->path, $root->path)) {
                    $categoryids[] = (int)$category->id;
                    break;
                }
            }
        }
        return [$selected, array_values(array_unique($categoryids)), $departmentkeys];
    }

    /** Build dashboard data for one department or institution across a selected year and optional semester. */
    public static function report(int $categoryid, int $yearid, int $semesterid, int $page = 0,
            int $perpage = self::COURSES_PER_PAGE): array {
        global $DB;
        $years = self::academic_years($categoryid);
        $semesters = self::semesters($categoryid, $yearid);
        [$selected, $categoryids, $departmentkeys] = self::department_scope($categoryid, $yearid, $semesterid);
        $start = 0;
        $end = 0;
        $daterange = get_string('datesunknown', 'local_deptdashboard');
        if ($categoryids) {
            [$datefilter, $dateparams] = self::category_course_filter($categoryids, 'datecourse');
            $bounds = $DB->get_record_sql("SELECT MIN(NULLIF(startdate, 0)) AS startdate,
                    MAX(NULLIF(enddate, 0)) AS enddate FROM {course} WHERE id {$datefilter}", $dateparams);
            $start = (int)($bounds->startdate ?? 0);
            $end = (int)($bounds->enddate ?? 0);
            if ($start && $end >= $start) {
                $daterange = userdate($start, get_string('strftimedate', 'langconfig')) . ' – ' .
                    userdate($end, get_string('strftimedate', 'langconfig'));
            } else {
                $start = $end = 0;
            }
        }
        [$coursefiltersql, $coursefilterparams] = $categoryids ?
            self::category_course_filter($categoryids, 'reportcourse') : ['= 0', []];
        $courses = $categoryids ? $DB->get_records_sql("SELECT c.id, c.fullname, c.shortname, c.category, c.startdate, c.enddate
                FROM {course} c WHERE c.id {$coursefiltersql} ORDER BY c.fullname", $coursefilterparams) : [];
        $courseids = array_map('intval', array_keys($courses));
        $data = [
            'category' => $selected,
            'years' => $years,
            'year' => $years[$yearid] ?? null,
            'semesters' => $semesters,
            'semester' => $semesters[$semesterid] ?? null,
            'daterange' => $daterange,
            'yearid' => $yearid,
            'semesterid' => $semesterid,
            'page' => max(0, $page),
            'perpage' => max(1, $perpage),
            'totalcourses' => count($courses),
            'courses' => [],
            'totals' => ['courses' => count($courses), 'withteachers' => 0, 'lecturers' => 0,
                'activelecturers' => 0, 'learningstudents' => 0, 'enrolledstudents' => 0,
                'studentcourseviews' => 0, 'completecourses' => 0, 'materialviews' => 0,
                'materialcount' => 0, 'downloads' => null],
        ];

        // Match the teacher roster to this one department across all selected cohorts.
        $departmentusers = self::department_users($departmentkeys);
        $departmentuserids = [];
        foreach ($departmentusers as $departmentuser) {
            if (!isset($departmentkeys[self::normalise_department($departmentuser->department)])) {
                continue;
            }
            $departmentuserids[] = (int)$departmentuser->id;
            $data['totals']['lecturers']++;
        }
        if (!$courseids) {
            return $data;
        }

        $logparams = $coursefilterparams + ['contextlevel' => CONTEXT_COURSE, 'studentrole' => 'student',
            'courseevent' => '\\core\\event\\course_viewed', 'starttime' => $start, 'endtime' => $end];
        $visits = $DB->get_records_sql_menu("SELECT l.courseid, COUNT(DISTINCT l.id) AS visit_count
                FROM {logstore_standard_log} l
                JOIN {context} ctx ON ctx.contextlevel = :contextlevel AND ctx.instanceid = l.courseid
                JOIN {role_assignments} ra ON ra.userid = l.userid
                JOIN {context} rolectx ON rolectx.id = ra.contextid
                    AND (rolectx.id = ctx.id OR ctx.path LIKE CONCAT(rolectx.path, '%'))
                JOIN {role} r ON r.id = ra.roleid AND (r.archetype = :studentrole
                    OR LOWER(r.shortname) LIKE '%student%' OR LOWER(r.name) LIKE N'%sinh viên%')
                JOIN {user} u ON u.id = l.userid AND u.deleted = 0 AND u.suspended = 0
                WHERE l.courseid $coursefiltersql AND l.eventname = :courseevent
                    AND l.timecreated >= :starttime AND l.timecreated <= :endtime
                GROUP BY l.courseid", $logparams);

        $materialparams = $coursefilterparams + ['viewevent' => '%course_module_viewed', 'starttime' => $start,
            'endtime' => $end, 'modulecontext' => CONTEXT_MODULE,
            'resourcename' => 'resource', 'foldername' => 'folder'];
        $materialviews = $DB->get_records_sql_menu("SELECT cm.course AS courseid, COUNT(DISTINCT l.id) AS view_count
                FROM {course_modules} cm
                JOIN {modules} m ON m.id = cm.module AND m.name IN (:resourcename, :foldername)
                JOIN {context} ctx ON ctx.contextlevel = :modulecontext AND ctx.instanceid = cm.id
                JOIN {logstore_standard_log} l ON l.courseid = cm.course
                    AND l.contextlevel = ctx.contextlevel AND l.contextinstanceid = ctx.instanceid
                    AND l.eventname LIKE :viewevent
                WHERE cm.course $coursefiltersql AND cm.visible = 1 AND cm.deletioninprogress = 0
                    AND l.timecreated >= :starttime AND l.timecreated <= :endtime
                GROUP BY cm.course", $materialparams);
        $mappings = $DB->get_records_select('local_deptdash_mat', "courseid $coursefiltersql", $coursefilterparams, '',
                'id, courseid, materialtype, cmid');
        $bycourse = [];
        foreach ($mappings as $mapping) {
            if (!in_array($mapping->materialtype, self::material_types(), true)) {
                continue;
            }
            $bycourse[$mapping->courseid][$mapping->materialtype] = $mapping;
        }

        $enrolled = $DB->get_records_sql_menu("SELECT e.courseid, COUNT(DISTINCT ue.userid) AS studentcount
                FROM {enrol} e JOIN {user_enrolments} ue ON ue.enrolid = e.id
                JOIN {user} u ON u.id = ue.userid AND u.deleted = 0 AND u.suspended = 0
                JOIN {context} ctx ON ctx.instanceid = e.courseid AND ctx.contextlevel = :enrolcontext
                JOIN {role_assignments} ra ON ra.userid = ue.userid
                JOIN {context} rolectx ON rolectx.id = ra.contextid
                    AND (rolectx.id = ctx.id OR ctx.path LIKE CONCAT(rolectx.path, '%'))
                JOIN {role} r ON r.id = ra.roleid AND (r.archetype = :enrolstudent
                    OR LOWER(r.shortname) LIKE '%student%' OR LOWER(r.name) LIKE N'%sinh viên%')
                WHERE e.courseid {$coursefiltersql} AND e.status = 0 AND ue.status = 0
                    AND (ue.timestart = 0 OR ue.timestart <= :enrolend)
                    AND (ue.timeend = 0 OR ue.timeend >= :enrolstart)
                GROUP BY e.courseid", $coursefilterparams + [
                    'enrolcontext' => CONTEXT_COURSE, 'enrolstudent' => 'student',
                    'enrolstart' => $start, 'enrolend' => $end,
                ]);
        $activebycourse = $DB->get_records_sql_menu("SELECT l.courseid, COUNT(DISTINCT l.userid) AS activecount
                FROM {logstore_standard_log} l
                JOIN {context} ctx ON ctx.contextlevel = :activecontext AND ctx.instanceid = l.courseid
                JOIN {role_assignments} ra ON ra.userid = l.userid
                JOIN {context} rolectx ON rolectx.id = ra.contextid
                    AND (rolectx.id = ctx.id OR ctx.path LIKE CONCAT(rolectx.path, '%'))
                JOIN {role} r ON r.id = ra.roleid AND (r.archetype = :activerole
                    OR LOWER(r.shortname) LIKE '%student%' OR LOWER(r.name) LIKE N'%sinh viên%')
                JOIN {user} u ON u.id = l.userid AND u.deleted = 0 AND u.suspended = 0
                WHERE l.courseid {$coursefiltersql} AND l.edulevel = :activelevel AND l.crud <> :activeread
                    AND l.timecreated >= :activestart AND l.timecreated <= :activeend
                GROUP BY l.courseid", $coursefilterparams + [
                    'activecontext' => CONTEXT_COURSE, 'activerole' => 'student',
                    'activelevel' => \core\event\base::LEVEL_PARTICIPATING, 'activeread' => 'r',
                    'activestart' => $start, 'activeend' => $end,
                ]);
        // The teacher KPI covers every course in scope, not only the current table page.
        $teacherlist = self::course_teacher_map($courseids);
        $teacheractivity = self::teacher_activity_map($courseids, $start, $end);

        // Count uploaded files shared through visible Moodle File and Folder activities.
        $filecounts = $DB->get_records_sql_menu("SELECT cm.course AS courseid, COUNT(DISTINCT f.id) AS filecount
                FROM {course_modules} cm
                JOIN {modules} m ON m.id = cm.module
                    AND m.name IN (:resourcenamefilter, :foldernamefilter)
                JOIN {context} ctx ON ctx.contextlevel = :filecontext AND ctx.instanceid = cm.id
                JOIN {files} f ON f.contextid = ctx.id AND f.filename <> '.'
                    AND ((m.name = :resourcename AND f.component = :resourcecomponent AND f.filearea = :resourcearea)
                      OR (m.name = :foldername AND f.component = :foldercomponent AND f.filearea = :folderarea))
                JOIN {course_sections} cs ON cs.id = cm.section AND cs.course = cm.course AND cs.visible = 1
                WHERE cm.course $coursefiltersql AND cm.visible = 1 AND cm.deletioninprogress = 0
                GROUP BY cm.course", $coursefilterparams + [
                    'resourcenamefilter' => 'resource', 'foldernamefilter' => 'folder',
                    'resourcename' => 'resource', 'resourcecomponent' => 'mod_resource', 'resourcearea' => 'content',
                    'foldername' => 'folder', 'foldercomponent' => 'mod_folder', 'folderarea' => 'content',
                    'filecontext' => CONTEXT_MODULE,
                ]);

        $rowindex = 0;
        foreach ($courses as $course) {
            $showcourse = $rowindex >= ($data['page'] * $data['perpage']) &&
                $rowindex < (($data['page'] + 1) * $data['perpage']);
            $rowindex++;
            $coursematerials = $bycourse[$course->id] ?? [];
            $viewcount = (int)($materialviews[$course->id] ?? 0);
            $course->teacher_count = count($teacherlist[$course->id] ?? []);
            $course->teachers = $teacherlist[$course->id] ?? [];
            $course->teacher_activity = $teacheractivity[$course->id] ?? [];
            $course->student_visits = (int)($visits[$course->id] ?? 0);
            $course->enrolled_students = (int)($enrolled[$course->id] ?? 0);
            $course->active_students = (int)($activebycourse[$course->id] ?? 0);
            $course->material_count = count($coursematerials);
            $course->material_complete = $course->material_count === count(self::material_types());
            $course->material_views = $viewcount;
            $course->uploaded_file_count = (int)($filecounts[$course->id] ?? 0);
            $course->materials = $coursematerials;
            if ($showcourse) {
                $data['courses'][$course->id] = $course;
            }
            $data['totals']['withteachers'] += $course->teacher_count > 0 ? 1 : 0;
            $data['totals']['studentcourseviews'] += $course->student_visits;
            $data['totals']['enrolledstudents'] += $course->enrolled_students;
            $data['totals']['completecourses'] += $course->material_complete ? 1 : 0;
            $data['totals']['materialviews'] += $course->material_views;
            $data['totals']['materialcount'] += $course->uploaded_file_count;
        }
        $data['totals']['activelecturers'] = self::count_activity_users_for_categories(
            $categoryids, $start, $end, 'teacher', $departmentuserids);
        $data['totals']['learningstudents'] = self::count_activity_users_for_categories(
            $categoryids, $start, $end, 'student');
        [$enrolfilter, $enrolfilterparams] = self::category_course_filter($categoryids, 'totalenrol');
        $data['totals']['enrolledstudents'] = (int)$DB->count_records_sql("SELECT COUNT(DISTINCT ue.userid)
                FROM {enrol} e JOIN {user_enrolments} ue ON ue.enrolid = e.id
                JOIN {user} u ON u.id = ue.userid AND u.deleted = 0 AND u.suspended = 0
                JOIN {context} ctx ON ctx.instanceid = e.courseid AND ctx.contextlevel = :totalcontext
                JOIN {role_assignments} ra ON ra.userid = ue.userid
                JOIN {context} rolectx ON rolectx.id = ra.contextid
                    AND (rolectx.id = ctx.id OR ctx.path LIKE CONCAT(rolectx.path, '%'))
                JOIN {role} r ON r.id = ra.roleid AND (r.archetype = :totalstudent
                    OR LOWER(r.shortname) LIKE '%student%' OR LOWER(r.name) LIKE N'%sinh viên%')
                WHERE e.courseid {$enrolfilter} AND e.status = 0 AND ue.status = 0
                    AND (ue.timestart = 0 OR ue.timestart <= :totalend)
                    AND (ue.timeend = 0 OR ue.timeend >= :totalstart)", $enrolfilterparams + [
                    'totalcontext' => CONTEXT_COURSE, 'totalstudent' => 'student',
                    'totalstart' => $start, 'totalend' => $end,
                ]);
        return $data;
    }

    /** Return unique teacher/student activity summaries for CSV export. */
    public static function activity_export_rows(int $categoryid, int $yearid, int $semesterid, string $type): array {
        global $DB;
        if (!in_array($type, ['teacher', 'student'], true)) {
            throw new \moodle_exception('invalidparameter');
        }
        [$selected, $categoryids, $departmentkeys] = self::department_scope($categoryid, $yearid, $semesterid);
        $departmentuserids = [];
        if ($type === 'teacher') {
            $users = self::department_users($departmentkeys);
            foreach ($users as $user) {
                if (isset($departmentkeys[self::normalise_department($user->department)])) {
                    $departmentuserids[] = (int)$user->id;
                }
            }
        }
        if (!$categoryids) {
            return [];
        }
        [$coursefilter, $courseparams] = self::category_course_filter($categoryids, 'exportdate');
        $bounds = $DB->get_record_sql("SELECT MIN(NULLIF(startdate, 0)) AS startdate,
                MAX(NULLIF(enddate, 0)) AS enddate FROM {course} WHERE id {$coursefilter}", $courseparams);
        $start = (int)($bounds->startdate ?? 0);
        $end = (int)($bounds->enddate ?? 0);
        if (!$start || !$end || $end < $start) {
            return [];
        }
        return self::activity_users_for_categories($categoryids, $start, $end, $type, $departmentuserids);
    }

    /** Build a course-id subquery from a short list of permitted category ids. */
    private static function category_course_filter(array $categoryids, string $prefix): array {
        global $DB;
        [$catsql, $catparams] = $DB->get_in_or_equal($categoryids, SQL_PARAMS_NAMED, $prefix . 'cat');
        $siteparam = $prefix . 'sitecourse';
        $sql = "IN (SELECT scopedcourse.id FROM {course} scopedcourse
                 WHERE scopedcourse.id <> :{$siteparam} AND scopedcourse.category {$catsql})";
        return [$sql, $catparams + [$siteparam => SITEID]];
    }

    /** Resolve teachers from course and inherited category/system role assignments. */
    private static function course_teacher_map(array $courseids): array {
        global $DB;
        if (!$courseids) {
            return [];
        }
        $contextcourses = [];
        $contextids = [];
        foreach ($courseids as $courseid) {
            $context = \context_course::instance($courseid);
            foreach (array_filter(explode('/', $context->path)) as $ancestorid) {
                $ancestorid = (int)$ancestorid;
                $contextids[$ancestorid] = $ancestorid;
                $contextcourses[$ancestorid][$courseid] = $courseid;
            }
        }
        [$contextsql, $params] = $DB->get_in_or_equal(array_values($contextids), SQL_PARAMS_NAMED, 'teacherctx');
        $records = $DB->get_records_sql("SELECT ra.id AS assignmentid, ra.contextid, ra.userid,
                    u.firstname, u.lastname, u.email
                FROM {role_assignments} ra JOIN {role} r ON r.id = ra.roleid
                JOIN {user} u ON u.id = ra.userid
                WHERE ra.contextid {$contextsql} AND u.deleted = 0 AND u.suspended = 0
                    AND (r.archetype IN ('editingteacher', 'teacher')
                         OR LOWER(r.shortname) LIKE '%teacher%' OR LOWER(r.shortname) LIKE '%lecturer%'
                         OR LOWER(r.shortname) LIKE '%giangvien%' OR LOWER(r.shortname) LIKE '%giang_vien%'
                         OR LOWER(r.name) LIKE N'%giảng viên%')
                ORDER BY u.lastname, u.firstname", $params);
        $result = [];
        foreach ($records as $record) {
            foreach ($contextcourses[$record->contextid] ?? [] as $courseid) {
                $result[$courseid][$record->userid] = fullname($record);
            }
        }
        return $result;
    }

    /** Summarise substantive teaching events per lecturer and course within the selected date range. */
    private static function teacher_activity_map(array $courseids, int $start, int $end): array {
        global $DB;
        if (!$courseids || !$start || !$end) {
            return [];
        }
        [$coursesql, $courseparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'teacheractivitycourse');
        $params = $courseparams + [
            'contextlevel' => CONTEXT_COURSE,
            'teacherarchetype1' => 'editingteacher',
            'teacherarchetype2' => 'teacher',
            'teachinglevel' => \core\event\base::LEVEL_TEACHING,
            'readcrud' => 'r',
            'starttime' => $start,
            'endtime' => $end,
        ];
        $records = $DB->get_recordset_sql("SELECT l.courseid, l.userid, l.component, l.action,
                    COUNT(DISTINCT l.id) AS activitycount
                FROM {logstore_standard_log} l
                JOIN {context} ctx ON ctx.contextlevel = :contextlevel AND ctx.instanceid = l.courseid
                JOIN {role_assignments} ra ON ra.userid = l.userid
                JOIN {context} rolectx ON rolectx.id = ra.contextid
                    AND (rolectx.id = ctx.id OR ctx.path LIKE CONCAT(rolectx.path, '%'))
                JOIN {role} r ON r.id = ra.roleid AND (r.archetype IN (:teacherarchetype1, :teacherarchetype2)
                    OR LOWER(r.shortname) LIKE '%teacher%' OR LOWER(r.shortname) LIKE '%lecturer%'
                    OR LOWER(r.shortname) LIKE '%giangvien%' OR LOWER(r.shortname) LIKE '%giang_vien%'
                    OR LOWER(r.name) LIKE N'%giảng viên%')
                JOIN {user} u ON u.id = l.userid AND u.deleted = 0 AND u.suspended = 0
                WHERE l.courseid {$coursesql} AND l.edulevel = :teachinglevel
                    AND l.crud <> :readcrud AND l.timecreated >= :starttime AND l.timecreated <= :endtime
                GROUP BY l.courseid, l.userid, l.component, l.action", $params);
        $result = [];
        foreach ($records as $record) {
            $courseid = (int)$record->courseid;
            $userid = (int)$record->userid;
            $count = (int)$record->activitycount;
            if (!isset($result[$courseid][$userid])) {
                $result[$courseid][$userid] = ['count' => 0, 'groups' => []];
            }
            $result[$courseid][$userid]['count'] += $count;
            $component = self::teaching_component_label((string)$record->component);
            $action = self::teaching_action_label((string)$record->action);
            $groupkey = $component . "\0" . $action;
            $result[$courseid][$userid]['groups'][$groupkey] = [
                'component' => $component,
                'action' => $action,
                'count' => $count,
            ];
        }
        $records->close();
        foreach ($result as &$courseactivity) {
            foreach ($courseactivity as &$teacheractivity) {
                uasort($teacheractivity['groups'], static function($left, $right): int {
                    return $right['count'] <=> $left['count'];
                });
                $teacheractivity['summary'] = implode('; ', array_map(static function($group): string {
                    return $group['component'] . ': ' . $group['action'] . ' (' . $group['count'] . ')';
                }, array_values($teacheractivity['groups'])));
                unset($teacheractivity['groups']);
            }
            unset($teacheractivity);
        }
        unset($courseactivity);
        return $result;
    }

    /** Convert a Moodle component identifier to a readable module name. */
    private static function teaching_component_label(string $component): string {
        $stringmanager = get_string_manager();
        if ($component && $stringmanager->string_exists('pluginname', $component)) {
            return get_string('pluginname', $component);
        }
        return $component === 'core' ? get_string('moodle') : $component;
    }

    /** Convert standard Moodle log actions to Vietnamese labels. */
    private static function teaching_action_label(string $action): string {
        $key = 'teachingaction_' . clean_param($action, PARAM_ALPHANUMEXT);
        if (get_string_manager()->string_exists($key, 'local_deptdashboard')) {
            return get_string($key, 'local_deptdashboard');
        }
        return str_replace('_', ' ', $action);
    }

    /** Return enabled Moodle accounts whose department profile matches the selected category tree. */
    private static function department_users(array $departmentkeys): array {
        global $DB;
        if (!$departmentkeys) {
            return [];
        }
        $departmentvalues = $DB->get_fieldset_sql("SELECT DISTINCT department FROM {user} WHERE department <> :empty",
                ['empty' => '']);
        $matchingvalues = [];
        foreach ($departmentvalues as $value) {
            if (isset($departmentkeys[self::normalise_department($value)])) {
                $matchingvalues[$value] = $value;
            }
        }
        if (!$matchingvalues) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_values($matchingvalues), SQL_PARAMS_NAMED, 'department');
        return $DB->get_records_select('user', "department {$insql} AND deleted = 0 AND suspended = 0", $params, '',
                'id, department');
    }

    /** Count unique users with substantive teaching or learning events. */
    private static function count_activity_users_for_categories(array $categoryids, int $start, int $end, string $type,
            array $departmentuserids = []): int {
        global $DB;
        if (!$categoryids || !in_array($type, ['teacher', 'student'], true)) {
            return 0;
        }
        if ($type === 'teacher' && !$departmentuserids) {
            return 0;
        }
        [$coursefilter, $params] = self::category_course_filter($categoryids, 'countactivity');
        $archetypes = $type === 'teacher' ? ['editingteacher', 'teacher'] : ['student'];
        [$rolesql, $roleparams] = $DB->get_in_or_equal($archetypes, SQL_PARAMS_NAMED, 'countrole');
        $rolecondition = "r.archetype {$rolesql}";
        if ($type === 'teacher') {
            $rolecondition = "({$rolecondition} OR LOWER(r.shortname) LIKE '%teacher%' OR " .
                "LOWER(r.shortname) LIKE '%lecturer%' OR LOWER(r.shortname) LIKE '%giangvien%' OR " .
                "LOWER(r.shortname) LIKE '%giang_vien%' OR LOWER(r.name) LIKE N'%giảng viên%')";
        } else {
            $rolecondition = "({$rolecondition} OR LOWER(r.shortname) LIKE '%student%' OR " .
                "LOWER(r.name) LIKE N'%sinh viên%')";
        }
        $params += $roleparams + [
            'contextlevel' => CONTEXT_COURSE,
            'edulevel' => $type === 'teacher' ? \core\event\base::LEVEL_TEACHING : \core\event\base::LEVEL_PARTICIPATING,
            'readcrud' => 'r',
            'starttime' => $start,
            'endtime' => $end,
        ];
        $useridcondition = '';
        if ($type === 'teacher') {
            [$useridsql, $useridparams] = $DB->get_in_or_equal($departmentuserids, SQL_PARAMS_NAMED, 'countteacher');
            $useridcondition = " AND l.userid {$useridsql}";
            $params += $useridparams;
        }
        return (int)$DB->count_records_sql("SELECT COUNT(DISTINCT l.userid)
                FROM {logstore_standard_log} l
                JOIN {context} ctx ON ctx.contextlevel = :contextlevel AND ctx.instanceid = l.courseid
                JOIN {role_assignments} ra ON ra.userid = l.userid
                JOIN {context} rolectx ON rolectx.id = ra.contextid
                    AND (rolectx.id = ctx.id OR ctx.path LIKE CONCAT(rolectx.path, '%'))
                JOIN {role} r ON r.id = ra.roleid AND {$rolecondition}
                JOIN {user} u ON u.id = l.userid AND u.deleted = 0 AND u.suspended = 0
                WHERE l.courseid {$coursefilter} AND l.edulevel = :edulevel AND l.crud <> :readcrud
                    AND l.timecreated >= :starttime AND l.timecreated <= :endtime {$useridcondition}", $params);
    }

    /** Aggregate substantive teaching or learning events by unique user for CSV export. */
    private static function activity_users_for_categories(array $categoryids, int $start, int $end, string $type,
            array $departmentuserids = []): array {
        global $DB;
        if (!$categoryids || !in_array($type, ['teacher', 'student'], true)) {
            return [];
        }
        if ($type === 'teacher' && !$departmentuserids) {
            return [];
        }
        [$coursefilter, $courseparams] = self::category_course_filter($categoryids, 'listactivity');
        $archetypes = $type === 'teacher' ? ['editingteacher', 'teacher'] : ['student'];
        [$rolesql, $roleparams] = $DB->get_in_or_equal($archetypes, SQL_PARAMS_NAMED, 'activityrole');
        $rolecondition = "r.archetype {$rolesql}";
        if ($type === 'teacher') {
            $rolecondition = "({$rolecondition} OR LOWER(r.shortname) LIKE '%teacher%' OR " .
                "LOWER(r.shortname) LIKE '%lecturer%' OR LOWER(r.shortname) LIKE '%giangvien%' OR " .
                "LOWER(r.shortname) LIKE '%giang_vien%' OR LOWER(r.name) LIKE N'%giảng viên%')";
        } else {
            $rolecondition = "({$rolecondition} OR LOWER(r.shortname) LIKE '%student%' OR " .
                "LOWER(r.name) LIKE N'%sinh viên%')";
        }
        $params = $courseparams + $roleparams + [
            'contextlevel' => CONTEXT_COURSE,
            'edulevel' => $type === 'teacher' ? \core\event\base::LEVEL_TEACHING : \core\event\base::LEVEL_PARTICIPATING,
            'readcrud' => 'r',
            'starttime' => $start,
            'endtime' => $end,
        ];
        $useridcondition = '';
        if ($type === 'teacher') {
            [$useridsql, $useridparams] = $DB->get_in_or_equal($departmentuserids, SQL_PARAMS_NAMED, 'deptteacher');
            $useridcondition = " AND l.userid {$useridsql}";
            $params += $useridparams;
        }
        $sql = "SELECT u.id AS userid, u.username, u.firstname, u.lastname, u.email, u.department,
                       c.id AS courseid, c.fullname AS coursename,
                       COUNT(DISTINCT l.id) AS activitycount,
                       MIN(l.timecreated) AS firstactivity, MAX(l.timecreated) AS lastactivity
                  FROM {logstore_standard_log} l
                  JOIN {context} ctx ON ctx.contextlevel = :contextlevel AND ctx.instanceid = l.courseid
                  JOIN {role_assignments} ra ON ra.userid = l.userid
                  JOIN {context} rolectx ON rolectx.id = ra.contextid
                    AND (rolectx.id = ctx.id OR ctx.path LIKE CONCAT(rolectx.path, '%'))
                  JOIN {role} r ON r.id = ra.roleid AND {$rolecondition}
                  JOIN {user} u ON u.id = l.userid AND u.deleted = 0 AND u.suspended = 0
                  JOIN {course} c ON c.id = l.courseid
                 WHERE l.courseid {$coursefilter} AND l.edulevel = :edulevel AND l.crud <> :readcrud
                   AND l.timecreated >= :starttime AND l.timecreated <= :endtime {$useridcondition}
              GROUP BY u.id, u.username, u.firstname, u.lastname, u.email, u.department, c.id, c.fullname
              ORDER BY u.lastname, u.firstname, u.username, c.fullname";
        $recordset = $DB->get_recordset_sql($sql, $params);
        $users = [];
        foreach ($recordset as $record) {
            $userid = (int)$record->userid;
            if (!isset($users[$userid])) {
                $users[$userid] = [
                    'userid' => $userid,
                    'username' => $record->username,
                    'fullname' => fullname($record),
                    'email' => $record->email,
                    'department' => $record->department,
                    'activitycount' => 0,
                    'courses' => [],
                    'firstactivity' => (int)$record->firstactivity,
                    'lastactivity' => (int)$record->lastactivity,
                ];
            }
            $users[$userid]['activitycount'] += (int)$record->activitycount;
            $users[$userid]['courses'][(int)$record->courseid] = $record->coursename;
            $users[$userid]['firstactivity'] = min($users[$userid]['firstactivity'], (int)$record->firstactivity);
            $users[$userid]['lastactivity'] = max($users[$userid]['lastactivity'], (int)$record->lastactivity);
        }
        $recordset->close();
        foreach ($users as &$user) {
            $user['coursecount'] = count($user['courses']);
            $user['courses'] = implode('; ', array_values($user['courses']));
        }
        unset($user);
        return array_values($users);
    }

    /** Normalise category and user profile department names for roster matching. */
    private static function normalise_department(string $department): string {
        $department = \core_text::strtolower(trim($department));
        $department = preg_replace('/^bộ môn\s*/u', '', $department);
        return preg_replace('/[^\p{L}\p{N}]+/u', '', $department);
    }
}
