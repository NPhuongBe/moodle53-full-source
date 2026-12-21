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
                    self::can_view_department_category($category)) {
                return true;
            }
        }
        return false;
    }

    /** Whether the current account is allowed to view a concrete department category. */
    private static function can_view_department_category(object $category): bool {
        return self::can_view_all() || self::has_department_role_in_category((int)$category->id) || group_scope::can_view($category->name);
    }

    /** Check a department head role assigned directly to this department category. */
    private static function has_department_role_in_category(int $categoryid): bool {
        $assignedcategories = self::department_role_category_ids();
        return isset($assignedcategories[$categoryid]);
    }

    /** Load a user's direct department-head category assignments once per request. */
    private static function department_role_category_ids(): array {
        global $DB, $USER;
        static $cache = null;

        if ($cache !== null) {
            return $cache;
        }
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'deptdashboardhead']);
        if (!$roleid || empty($USER->id)) {
            $cache = [];
            return $cache;
        }
        $sql = "SELECT ctx.instanceid AS categoryid
                  FROM {role_assignments} ra
                  JOIN {context} ctx ON ctx.id = ra.contextid
                 WHERE ra.roleid = :roleid
                   AND ra.userid = :userid
                   AND ctx.contextlevel = :contextlevel";
        $records = $DB->get_records_sql($sql, [
            'roleid' => (int)$roleid,
            'userid' => (int)$USER->id,
            'contextlevel' => CONTEXT_COURSECAT,
        ]);
        $cache = [];
        foreach ($records as $record) {
            $cache[(int)$record->categoryid] = true;
        }
        return $cache;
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
            $permitted = self::can_view_department_category($category);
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
            $departmentcohorts = [];
            foreach ($yearnodes as $year) {
                $semesters = [];
                $cohorts = [];
                foreach ($all as $root) {
                    $parent = $all[$root->parent] ?? null;
                    if (!$parent || !self::is_cohort_category($parent->name) ||
                            self::normalise_department($root->name) !== $departmentkey ||
                            !self::can_view_department_category($root) ||
                            !self::is_category_descendant_path($root->path, $year->path)) {
                        continue;
                    }
                    $cohortkey = self::cohort_key($parent->name);
                    if ($cohortkey !== '') {
                        $cohorts[$cohortkey] = $parent->name;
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
                    uksort($cohorts, 'strnatcasecmp');
                    $departmentcohorts[$year->id] = $cohorts;
                }
            }
            uasort($departmentyears, static function($a, $b): int { return strnatcasecmp($a->name, $b->name); });
            $catalog[$departmentid] = ['years' => $departmentyears, 'semesters' => $departmentsemesters,
                'cohorts' => $departmentcohorts];
        }
        if (self::can_view_all()) {
            $years = self::academic_years(0);
            $semesters = [];
            $cohorts = [];
            foreach ($years as $yearid => $year) {
                $semesters[$yearid] = self::semesters(0, (int)$yearid);
                $cohorts[$yearid] = [];
                foreach ($departments as $departmentid => $department) {
                    foreach ($catalog[$departmentid]['cohorts'][$yearid] ?? [] as $key => $name) {
                        $cohorts[$yearid][$key] = $name;
                    }
                }
                uksort($cohorts[$yearid], 'strnatcasecmp');
            }
            $catalog = [0 => ['years' => $years, 'semesters' => $semesters, 'cohorts' => $cohorts]] + $catalog;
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

    /** Return a stable filter key for cohort labels such as "Khóa 68" and "K68". */
    private static function cohort_key(string $name): string {
        if (preg_match('/^(?:kh[oó]a\s*|k)(\d{2,4})$/iu', trim($name), $matches)) {
            return 'k' . $matches[1];
        }
        return '';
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
    private static function department_scope(int $categoryid, int $yearid, int $semesterid, string $cohortkey = ''): array {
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
                    ($cohortkey === '' || self::cohort_key($parent->name) === $cohortkey) &&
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

    /** Use a staged report for multiple cohorts so each request stays within the FastCGI limit. */
    public static function report_for_view(int $categoryid, int $yearid, int $semesterid, string $cohortkey,
            int $page, int $perpage, array $cohortkeys): array {
        global $SESSION;
        if (!$yearid || $cohortkey !== '' || count($cohortkeys) < 2) {
            return self::report($categoryid, $yearid, $semesterid, $cohortkey, $page, $perpage);
        }
        [$selected, $scopeids] = self::department_scope($categoryid, $yearid, $semesterid);
        $key = self::batch_key($categoryid, $yearid, $semesterid, $page, $perpage, $scopeids);
        $jobs = $SESSION->local_deptdashboard_batches ?? [];
        if (!empty($jobs[$key]['report']) && ($jobs[$key]['updated'] ?? 0) > time() - 120) {
            return $jobs[$key]['report'];
        }
        return ['pending' => true, 'category' => $selected, 'batchkey' => $key];
    }

    /** Process one permitted cohort and merge distinct users across cohorts. */
    public static function batch_step(int $categoryid, int $yearid, int $semesterid, int $page, int $perpage,
            array $cohortkeys): array {
        global $DB, $SESSION;
        [$selected, $scopeids] = self::department_scope($categoryid, $yearid, $semesterid);
        if (!$scopeids || count($cohortkeys) < 2) {
            throw new \moodle_exception('invalidparameter');
        }
        $key = self::batch_key($categoryid, $yearid, $semesterid, $page, $perpage, $scopeids);
        $jobs = $SESSION->local_deptdashboard_batches ?? [];
        foreach ($jobs as $oldkey => $oldjob) {
            if (($oldjob['updated'] ?? 0) <= time() - 120) {
                unset($jobs[$oldkey]);
            }
        }
        if (!empty($jobs[$key]['report'])) {
            return ['done' => true, 'completed' => count($cohortkeys), 'total' => count($cohortkeys)];
        }
        if (!isset($jobs[$key])) {
            [$filter, $params] = self::category_course_filter($scopeids, 'batchcourse');
            $courses = $DB->get_records_sql("SELECT id, fullname, startdate, enddate FROM {course}
                    WHERE id {$filter} ORDER BY fullname, id", $params);
            $starts = array_filter(array_map(static fn($course) => (int)$course->startdate, $courses));
            $ends = array_filter(array_map(static fn($course) => (int)$course->enddate, $courses));
            $start = $starts ? min($starts) : 0;
            $end = $ends ? max($ends) : 0;
            if (!$start || $end < $start) {
                $start = $end = 0;
            }
            $jobs[$key] = [
                'index' => 0, 'keys' => array_values($cohortkeys), 'bounds' => [$start, $end],
                'displayids' => array_slice(array_keys($courses), max(0, $page) * max(1, $perpage), max(1, $perpage)),
                'totalcourses' => count($courses), 'courses' => [], 'users' => ['teacher' => [], 'student' => [], 'enrolled' => []],
                'totals' => ['courses' => 0, 'withteachers' => 0, 'lecturers' => 0, 'activelecturers' => 0,
                    'learningstudents' => 0, 'enrolledstudents' => 0, 'studentcourseviews' => 0,
                    'completecourses' => 0, 'materialviews' => 0, 'materialcount' => 0, 'downloads' => null],
                'updated' => time(),
            ];
        }
        $job = $jobs[$key];
        $cohort = $job['keys'][$job['index']] ?? null;
        if ($cohort === null || !in_array($cohort, $cohortkeys, true)) {
            throw new \moodle_exception('invalidparameter');
        }
        $part = self::report($categoryid, $yearid, $semesterid, $cohort, 0, $perpage,
            $job['displayids'], $job['bounds'], true);
        if (!isset($job['base'])) {
            $job['base'] = $part;
            unset($job['base']['userids'], $job['base']['courses']);
        }
        foreach (['courses', 'withteachers', 'studentcourseviews', 'completecourses', 'materialviews', 'materialcount'] as $metric) {
            $job['totals'][$metric] += $part['totals'][$metric];
        }
        $job['totals']['lecturers'] = max($job['totals']['lecturers'], $part['totals']['lecturers']);
        foreach (['teacher', 'student', 'enrolled'] as $type) {
            foreach ($part['userids'][$type] ?? [] as $userid) {
                $job['users'][$type][(int)$userid] = true;
            }
        }
        foreach ($part['courses'] as $courseid => $course) {
            $job['courses'][$courseid] = $course;
        }
        $job['index']++;
        $job['updated'] = time();
        $done = $job['index'] >= count($job['keys']);
        if ($done) {
            $report = $job['base'];
            $job['totals']['activelecturers'] = count($job['users']['teacher']);
            $job['totals']['learningstudents'] = count($job['users']['student']);
            $job['totals']['enrolledstudents'] = count($job['users']['enrolled']);
            $report['totals'] = $job['totals'];
            $report['totalcourses'] = $job['totalcourses'];
            $report['page'] = $page;
            $report['perpage'] = $perpage;
            $report['courses'] = [];
            foreach ($job['displayids'] as $courseid) {
                if (isset($job['courses'][$courseid])) {
                    $report['courses'][$courseid] = $job['courses'][$courseid];
                }
            }
            unset($report['userids']);
            $jobs[$key] = ['report' => $report, 'updated' => time()];
        } else {
            $jobs[$key] = $job;
        }
        $SESSION->local_deptdashboard_batches = $jobs;
        return ['done' => $done, 'completed' => $job['index'], 'total' => count($job['keys'])];
    }

    /** Include the permitted category scope in the session cache key. */
    private static function batch_key(int $categoryid, int $yearid, int $semesterid, int $page, int $perpage,
            array $scopeids): string {
        sort($scopeids);
        return hash('sha256', serialize([3, $categoryid, $yearid, $semesterid, $page, $perpage, $scopeids]));
    }

    /** Return a page of course cards within the current user's department scope. */
    public static function department_course_cards(int $categoryid, int $yearid, int $semesterid,
            string $cohortkey, int $page, int $perpage = 12): array {
        global $DB;

        $years = self::academic_years($categoryid);
        if (!$yearid && $years) {
            $yearid = (int)array_key_last($years);
        }
        if (!isset($years[$yearid])) {
            return ['courses' => [], 'total' => 0, 'page' => 0, 'year' => null];
        }
        [, $categoryids] = self::department_scope($categoryid, $yearid, $semesterid, $cohortkey);
        if (!$categoryids) {
            return ['courses' => [], 'total' => 0, 'page' => 0, 'year' => $years[$yearid]];
        }
        [$filter, $params] = self::category_course_filter($categoryids, 'cardcourse');
        $total = $DB->count_records_sql("SELECT COUNT(1) FROM {course} WHERE id {$filter}", $params);
        $perpage = max(1, $perpage);
        $page = min(max(0, $page), max(0, (int)ceil($total / $perpage) - 1));
        $courses = $DB->get_records_sql("SELECT id, fullname, shortname, category, visible
                FROM {course} WHERE id {$filter} ORDER BY fullname, id", $params, $page * $perpage, $perpage);
        return ['courses' => $courses, 'total' => (int)$total, 'page' => $page, 'year' => $years[$yearid]];
    }

    /** Return details for a course only if it belongs to the permitted department scope. */
    public static function department_course_detail(int $courseid, int $categoryid, int $yearid,
            int $semesterid, string $cohortkey): array {
        global $DB;
        [$selected, $categoryids] = self::department_scope($categoryid, $yearid, $semesterid, $cohortkey);
        $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
        if ($courseid == SITEID || !in_array((int)$course->category, $categoryids, true)) {
            throw new \moodle_exception('nopermissions', 'error', '', 'view department course');
        }
        $report = self::report($categoryid, $yearid, $semesterid, $cohortkey, 0, 1, [$courseid], null, false, $courseid);
        return [$selected, $course, $report['courses'][$courseid] ?? null];
    }

    /** Build dashboard data for one department or institution across a selected year and optional semester. */
    public static function report(int $categoryid, int $yearid, int $semesterid, string $cohortkey = '', int $page = 0,
            int $perpage = self::COURSES_PER_PAGE, ?array $displaycourseids = null, ?array $datebounds = null,
            bool $includeuserids = false, int $onlycourseid = 0): array {
        global $DB;
        $years = self::academic_years($categoryid);
        $semesters = self::semesters($categoryid, $yearid);
        [$selected, $categoryids, $departmentkeys] = self::department_scope($categoryid, $yearid, $semesterid, $cohortkey);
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
        if ($datebounds !== null) {
            [$start, $end] = $datebounds;
            $daterange = $start && $end >= $start ? userdate($start, get_string('strftimedate', 'langconfig')) . ' – ' .
                userdate($end, get_string('strftimedate', 'langconfig')) : get_string('datesunknown', 'local_deptdashboard');
        }
        [$coursefiltersql, $coursefilterparams] = $categoryids ?
            self::category_course_filter($categoryids, 'reportcourse') : ['= 0', []];
        if ($onlycourseid && $categoryids) {
            $coursefiltersql = '= :onlycourseid';
            $coursefilterparams = ['onlycourseid' => $onlycourseid];
        }
        $courses = $categoryids ? $DB->get_records_sql("SELECT c.id, c.fullname, c.shortname, c.category, c.startdate, c.enddate
                FROM {course} c WHERE c.id {$coursefiltersql} ORDER BY c.fullname", $coursefilterparams) : [];
        $courseids = array_map('intval', array_keys($courses));
        // Detailed per-course figures are only displayed for the current page.
        // Keep the institution/department totals scoped to all courses below.
        $pagecourseids = $displaycourseids === null ?
            array_slice($courseids, max(0, $page) * max(1, $perpage), max(1, $perpage)) :
            array_values(array_intersect($courseids, $displaycourseids));
        $displaylookup = array_fill_keys($pagecourseids, true);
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

        // Resolve inherited roles once, before reading logs. SQL Server can produce very expensive
        // plans when the role-context path comparison is joined to every log row.
        $teacherlist = self::course_role_map($courseids, 'teacher');
        $studentlist = self::course_role_map($courseids, 'student');
        [$visits] = self::role_log_counts($courseids, $studentlist, $start, $end, null, '\\core\\event\\course_viewed');
        [, $activebycourse, $students] = self::role_log_counts($courseids, $studentlist, $start, $end,
            \core\event\base::LEVEL_PARTICIPATING);
        [, , $teachers] = self::role_log_counts($courseids, $teacherlist, $start, $end,
            \core\event\base::LEVEL_TEACHING, null, $departmentuserids);

        // Resolve visible file activities first; avoid joining the large log table to module and context tables.
        $filemodules = $DB->get_records_sql("SELECT cm.id, cm.course, m.name
                FROM {course_modules} cm JOIN {modules} m ON m.id = cm.module
                WHERE cm.course $coursefiltersql AND cm.visible = 1 AND cm.deletioninprogress = 0
                  AND m.name IN (:resourcename, :foldername)", $coursefilterparams + [
                    'resourcename' => 'resource', 'foldername' => 'folder']);
        $materialviews = [];
        if ($filemodules && $start && $end) {
            $viewparams = $coursefilterparams + [
                'resourceviewevent' => '\\mod_resource\\event\\course_module_viewed',
                'folderviewevent' => '\\mod_folder\\event\\course_module_viewed',
                'starttime' => $start, 'endtime' => $end, 'modulecontext' => CONTEXT_MODULE];
            $views = $DB->get_recordset_sql("SELECT l.courseid, l.contextinstanceid, COUNT(*) AS viewcount
                    FROM {logstore_standard_log} l
                    WHERE l.courseid $coursefiltersql AND l.contextlevel = :modulecontext
                      AND l.eventname IN (:resourceviewevent, :folderviewevent)
                      AND l.timecreated >= :starttime AND l.timecreated <= :endtime
                    GROUP BY l.courseid, l.contextinstanceid", $viewparams);
            foreach ($views as $view) {
                $module = $filemodules[$view->contextinstanceid] ?? null;
                if ($module && (int)$module->course === (int)$view->courseid) {
                    $materialviews[$view->courseid] = ($materialviews[$view->courseid] ?? 0) + (int)$view->viewcount;
                }
            }
            $views->close();
        }
        $mappings = $DB->get_records_select('local_deptdash_mat', "courseid $coursefiltersql", $coursefilterparams, '',
                'id, courseid, materialtype, cmid');
        $bycourse = [];
        foreach ($mappings as $mapping) {
            if (!in_array($mapping->materialtype, self::material_types(), true)) {
                continue;
            }
            $bycourse[$mapping->courseid][$mapping->materialtype] = $mapping;
        }

        [$enrolled, $enrolledusers] = self::enrolled_student_counts($courseids, $studentlist, $start, $end);
        $teacheractivity = self::teacher_activity_map($pagecourseids, $start, $end, $teacherlist);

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
            $showcourse = isset($displaylookup[$course->id]);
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
        $data['totals']['activelecturers'] = count($teachers);
        $data['totals']['learningstudents'] = count($students);
        $data['totals']['enrolledstudents'] = count($enrolledusers);
        if ($includeuserids) {
            $data['userids'] = ['teacher' => $teachers, 'student' => $students, 'enrolled' => $enrolledusers];
        }
        return $data;
    }

    /** Return unique teacher/student activity summaries for CSV export. */
    public static function activity_export_rows(int $categoryid, int $yearid, int $semesterid, string $type,
            string $cohortkey = ''): array {
        global $DB;
        if (!in_array($type, ['teacher', 'student'], true)) {
            throw new \moodle_exception('invalidparameter');
        }
        [$selected, $categoryids, $departmentkeys] = self::department_scope($categoryid, $yearid, $semesterid, $cohortkey);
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
    private static function course_role_map(array $courseids, string $type): array {
        global $DB;
        if (!$courseids) {
            return [];
        }
        $contextcourses = [];
        $contextids = [];
        // Fetch course contexts in batches instead of resolving each course separately.
        foreach (array_chunk($courseids, 500) as $chunk) {
            [$coursesql, $courseparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'contextcourse');
            $contexts = $DB->get_records_select('context', "contextlevel = :courselevel AND instanceid {$coursesql}",
                $courseparams + ['courselevel' => CONTEXT_COURSE], '', 'id, instanceid, path');
            foreach ($contexts as $context) {
                $courseid = (int)$context->instanceid;
                foreach (array_filter(explode('/', $context->path)) as $ancestorid) {
                    $ancestorid = (int)$ancestorid;
                    $contextids[$ancestorid] = $ancestorid;
                    $contextcourses[$ancestorid][$courseid] = $courseid;
                }
            }
        }
        $rolecondition = $type === 'teacher' ? "(r.archetype IN ('editingteacher', 'teacher')
            OR LOWER(r.shortname) LIKE '%teacher%' OR LOWER(r.shortname) LIKE '%lecturer%'
            OR LOWER(r.shortname) LIKE '%giangvien%' OR LOWER(r.shortname) LIKE '%giang_vien%'
            OR LOWER(r.name) LIKE N'%giảng viên%')" : "(r.archetype = 'student'
            OR LOWER(r.shortname) LIKE '%student%' OR LOWER(r.name) LIKE N'%sinh viên%')";
        $result = [];
        foreach (array_chunk(array_values($contextids), 500) as $chunk) {
            [$contextsql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'teacherctx');
            $records = $DB->get_records_sql("SELECT ra.id AS assignmentid, ra.contextid, ra.userid,
                    u.firstname, u.lastname, u.email
                FROM {role_assignments} ra JOIN {role} r ON r.id = ra.roleid
                JOIN {user} u ON u.id = ra.userid
                WHERE ra.contextid {$contextsql} AND u.deleted = 0 AND u.suspended = 0
                    AND {$rolecondition}
                ORDER BY u.lastname, u.firstname", $params);
            foreach ($records as $record) {
                foreach ($contextcourses[$record->contextid] ?? [] as $courseid) {
                    $result[$courseid][$record->userid] = $type === 'teacher' ? fullname($record) : true;
                }
            }
        }
        return $result;
    }

    /** Count log events after matching course roles in memory, avoiding role/path joins per log row. */
    private static function role_log_counts(array $courseids, array $roles, int $start, int $end,
            ?int $edulevel = null, ?string $eventname = null, ?array $allowedusers = null): array {
        global $DB;
        $events = $counts = $users = [];
        if (!$courseids || !$roles || !$start || !$end || $allowedusers === []) {
            return [$events, $counts, $users];
        }
        $allowedset = $allowedusers === null ? null : array_fill_keys($allowedusers, true);
        foreach (array_chunk($courseids, 500) as $chunk) {
            [$coursesql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'logcourse');
            $params += ['logstart' => $start, 'logend' => $end];
            $condition = '';
            if ($edulevel !== null) {
                $condition .= ' AND l.edulevel = :loglevel AND l.crud <> :logread';
                $params += ['loglevel' => $edulevel, 'logread' => 'r'];
            }
            if ($eventname !== null) {
                $condition .= ' AND l.eventname = :logevent';
                $params['logevent'] = $eventname;
            }
            if ($allowedusers && count($allowedusers) <= 500) {
                [$usersql, $userparams] = $DB->get_in_or_equal($allowedusers, SQL_PARAMS_NAMED, 'loguser');
                $condition .= " AND l.userid {$usersql}";
                $params += $userparams;
            }
            $records = $DB->get_recordset_sql("SELECT l.courseid, l.userid, COUNT(*) AS eventcount
                    FROM {logstore_standard_log} l WHERE l.courseid {$coursesql}
                      AND l.timecreated >= :logstart AND l.timecreated <= :logend {$condition}
                    GROUP BY l.courseid, l.userid", $params);
            foreach ($records as $record) {
                $courseid = (int)$record->courseid;
                $userid = (int)$record->userid;
                if (!isset($roles[$courseid][$userid]) || ($allowedset !== null && !isset($allowedset[$userid]))) {
                    continue;
                }
                $events[$courseid] = ($events[$courseid] ?? 0) + (int)$record->eventcount;
                $counts[$courseid] = ($counts[$courseid] ?? 0) + 1;
                $users[$userid] = $userid;
            }
            $records->close();
        }
        return [$events, $counts, $users];
    }

    /** Count enrolled students by course and across courses using the resolved role map. */
    private static function enrolled_student_counts(array $courseids, array $roles, int $start, int $end): array {
        global $DB;
        $counts = $users = [];
        foreach (array_chunk($courseids, 500) as $chunk) {
            [$coursesql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'enrolledcourse');
            $records = $DB->get_recordset_sql("SELECT e.courseid, ue.userid
                    FROM {enrol} e JOIN {user_enrolments} ue ON ue.enrolid = e.id
                    WHERE e.courseid {$coursesql} AND e.status = 0 AND ue.status = 0
                      AND (ue.timestart = 0 OR ue.timestart <= :enrolend)
                      AND (ue.timeend = 0 OR ue.timeend >= :enrolstart)
                    GROUP BY e.courseid, ue.userid", $params + ['enrolstart' => $start, 'enrolend' => $end]);
            foreach ($records as $record) {
                $courseid = (int)$record->courseid;
                $userid = (int)$record->userid;
                if (isset($roles[$courseid][$userid])) {
                    $counts[$courseid] = ($counts[$courseid] ?? 0) + 1;
                    $users[$userid] = $userid;
                }
            }
            $records->close();
        }
        return [$counts, $users];
    }

    /** Summarise substantive teaching events per lecturer and course within the selected date range. */
    private static function teacher_activity_map(array $courseids, int $start, int $end, array $teachers): array {
        global $DB;
        if (!$courseids || !$start || !$end) {
            return [];
        }
        [$coursesql, $courseparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'teacheractivitycourse');
        $params = $courseparams + [
            'teachinglevel' => \core\event\base::LEVEL_TEACHING,
            'readcrud' => 'r',
            'starttime' => $start,
            'endtime' => $end,
        ];
        $records = $DB->get_recordset_sql("SELECT l.courseid, l.userid, l.component, l.action,
                    COUNT(*) AS activitycount
                FROM {logstore_standard_log} l
                WHERE l.courseid {$coursesql} AND l.edulevel = :teachinglevel
                    AND l.crud <> :readcrud AND l.timecreated >= :starttime AND l.timecreated <= :endtime
                GROUP BY l.courseid, l.userid, l.component, l.action", $params);
        $result = [];
        foreach ($records as $record) {
            $courseid = (int)$record->courseid;
            $userid = (int)$record->userid;
            if (!isset($teachers[$courseid][$userid])) {
                continue;
            }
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
        return $component === 'core' ? 'Moodle' : $component;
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
            array $departmentuserids = [], bool $returnids = false): int|array {
        global $DB;
        if (!$categoryids || !in_array($type, ['teacher', 'student'], true)) {
            return $returnids ? [] : 0;
        }
        if ($type === 'teacher' && !$departmentuserids) {
            return $returnids ? [] : 0;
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
        $select = $returnids ? 'SELECT DISTINCT l.userid' : 'SELECT COUNT(DISTINCT l.userid)';
        $sql = "{$select}
                FROM {logstore_standard_log} l
                JOIN {context} ctx ON ctx.contextlevel = :contextlevel AND ctx.instanceid = l.courseid
                JOIN {role_assignments} ra ON ra.userid = l.userid
                JOIN {context} rolectx ON rolectx.id = ra.contextid
                    AND (rolectx.id = ctx.id OR ctx.path LIKE CONCAT(rolectx.path, '/%'))
                JOIN {role} r ON r.id = ra.roleid AND {$rolecondition}
                JOIN {user} u ON u.id = l.userid AND u.deleted = 0 AND u.suspended = 0
                WHERE l.courseid {$coursefilter} AND l.edulevel = :edulevel AND l.crud <> :readcrud
                    AND l.timecreated >= :starttime AND l.timecreated <= :endtime {$useridcondition}";
        return $returnids ? $DB->get_fieldset_sql($sql, $params) : (int)$DB->count_records_sql($sql, $params);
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
                    AND (rolectx.id = ctx.id OR ctx.path LIKE CONCAT(rolectx.path, '/%'))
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
