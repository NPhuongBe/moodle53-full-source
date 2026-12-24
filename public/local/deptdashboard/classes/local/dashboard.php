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

    /** Required evidence types shown in the course checklist. */
    public static function material_types(): array {
        return ['slides', 'references', 'syllabus'];
    }

    /** Return the department categories this user is permitted to view. */
    public static function department_categories(): array {
        $allcategories = self::all_categories();
        $departments = [];
        foreach ($allcategories as $category) {
            if (!self::is_department_category($category, $allcategories)) {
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
        static $categories = null;
        return $categories ??= $DB->get_records('course_categories', null, 'sortorder ASC, id ASC', 'id, name, path, parent');
    }

    private static function is_academic_year(string $name): bool {
        return (bool)preg_match('/^n[aă]m\s*h[oọ]c\b/iu', trim($name));
    }

    private static function is_semester(string $name): bool {
        return (bool)preg_match('/^(?:h[oọ]c\s*k[yỳ]\b|HK(?:III|II|I|[1-3])(?=$|[\s_(\-]))/iu', trim($name));
    }

    private static function is_department_category(object $category, array $categories): bool {
        $parent = $categories[$category->parent] ?? null;
        return $parent && self::is_cohort_category($parent->name) &&
            !self::is_semester($category->name) && !self::is_academic_year($category->name) &&
            !self::is_cohort_category($category->name) && !preg_match('/^giai\s*đoạn\b/iu', trim($category->name));
    }

    /** Return one in-memory department/year/semester catalog for dependent filter controls. */
    public static function filter_catalog(): array {
        $departments = self::department_categories();
        $all = self::all_categories();
        $yearnodes = [];
        foreach ($all as $category) {
            if (preg_match('/^n[aă]m\s*h[oọ]c\b/iu', trim($category->name))) {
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
                                preg_match('/^h[oọ]c\s*k[yỳ]\b/iu', trim($ancestor->name))) {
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
        $all = self::all_categories();
        if ($categoryid === 0) {
            return self::can_view_all() ? array_filter($all, static fn($category) =>
                self::is_academic_year($category->name)) : [];
        }
        $departments = self::department_categories();
        if (!isset($departments[$categoryid])) {
            return [];
        }
        $key = self::normalise_department($departments[$categoryid]->name);
        $years = [];
        foreach ($all as $year) {
            if (!self::is_academic_year($year->name)) {
                continue;
            }
            foreach ($all as $root) {
                if (self::is_department_category($root, $all) &&
                        self::normalise_department($root->name) === $key &&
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
        $all = self::all_categories();
        if ($categoryid === 0) {
            return array_filter($all, static fn($category) => self::is_semester($category->name) &&
                self::is_category_descendant_path($category->path, $years[$yearid]->path));
        }
        $key = self::normalise_department(self::department_categories()[$categoryid]->name);
        $semesters = [];
        foreach ($all as $root) {
            if (!self::is_department_category($root, $all) ||
                    self::normalise_department($root->name) !== $key ||
                    !self::can_view_department_category($root) ||
                    !self::is_category_descendant_path($root->path, $years[$yearid]->path)) {
                continue;
            }
            foreach (array_filter(explode('/', $root->path)) as $ancestorid) {
                $ancestor = $all[(int)$ancestorid] ?? null;
                if ($ancestor && self::is_semester($ancestor->name) &&
                        self::is_category_descendant_path($ancestor->path, $years[$yearid]->path)) {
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
        $calendar = json_decode((string)get_config('local_deptdashboard', 'mytlu_semester_calendar'), true) ?: [];
        if (preg_match('/^(?:học kỳ|hk)\s*(III|II|I|[123])(?=$|[\s_(\-])/iu', trim($semester->name), $term)) {
            $term = ['I'=>1,'II'=>2,'III'=>3][strtoupper($term[1])] ?? (int)$term[1];
            $all = self::all_categories();
            foreach (array_filter(explode('/', $semester->path)) as $id) {
                $ancestor = $all[(int)$id] ?? null;
                if ($ancestor && preg_match('/(\d{4})\s*[-–]\s*(\d{4})/', $ancestor->name, $year)) {
                    $dates = $calendar[$term . '_' . $year[1] . '_' . $year[2]] ?? null;
                    if ($dates) {
                        $format = get_string('strftimedate', 'langconfig');
                        return format_string($semester->name) . ' (' . userdate($dates['start'], $format) . ' – ' . userdate($dates['end'], $format) . ')';
                    }
                }
            }
        }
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

    /** Return the nine indicators shared by all department dashboard views. */
    public static function summary_cards(array $totals, array $scope): array {
        $cards = [
            ['courses', (string) $totals['courses']],
            [$scope['categoryid'] === 0 ? 'institutionlecturers' : 'lecturers', (string) $totals['lecturers']],
            ['activelecturers', self::ratio($totals['activelecturers'], $totals['lecturers']), 'teacher'],
            ['courseswithteachers', self::ratio($totals['withteachers'], $totals['courses'])],
            ['courseswithmaterials', self::ratio($totals['completecourses'], $totals['courses'])],
            ['materialcount', (string) $totals['materialcount']],
            ['learningstudents', self::ratio($totals['learningstudents'], $totals['enrolledstudents']), 'student'],
            ['studentcourseviews', (string) $totals['studentcourseviews']],
            ['materialviews', (string) $totals['materialviews']],
        ];
        return array_map(static fn(array $card): array => [
            'label' => get_string($card[0], 'local_deptdashboard'),
            'value' => $card[1],
            'url' => isset($card[2]) ? (new \moodle_url('/local/deptdashboard/activity.php', $scope + ['type' => $card[2]]))->out(false) : '',
        ], $cards);
    }

    /** Format report date bounds in the current user's locale. */
    public static function report_date_range(int $start, int $end): string {
        if (!$start || $end < $start) {
            return get_string('datesunknown', 'local_deptdashboard');
        }
        $format = get_string('strftimedate', 'langconfig');
        return userdate($start, $format) . ' – ' . userdate($end, $format);
    }

    /** Read an optional date range in the viewer's timezone, including the last day. */
    public static function date_filter(): array {
        $params = ['datefrom' => optional_param('datefrom', '', PARAM_TEXT), 'dateto' => optional_param('dateto', '', PARAM_TEXT)];
        if ($params['datefrom'] === '' && $params['dateto'] === '') {
            return [[], []];
        }
        $timezone = \core_date::get_user_timezone_object();
        $dates = [];
        foreach ($params as $value) {
            $date = preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) ?
                \DateTimeImmutable::createFromFormat('!Y-m-d', $value, $timezone) : false;
            if (!$date || $date->format('Y-m-d') !== $value) {
                throw new \moodle_exception('homechartdateinvalid', 'local_deptdashboard');
            }
            $dates[] = $date;
        }
        if ($dates[0] > $dates[1]) {
            throw new \moodle_exception('homechartdateinvalid', 'local_deptdashboard');
        }
        return [$params, [$dates[0]->getTimestamp(), $dates[1]->modify('+1 day')->getTimestamp() - 1]];
    }

    /** Render the existing department ratios on a common percentage scale. */
    public static function render_ratio_chart(\core\output\core_renderer $output, array $totals): string {
        $chart = self::ratio_chart($totals);
        if (!$chart) {
            return '';
        }
        $headingid = \html_writer::random_id('deptdashboard-ratios-');
        return \html_writer::tag('section',
            \html_writer::tag('h3', get_string('chartratios', 'local_deptdashboard'), ['class' => 'h5 mb-2', 'id' => $headingid]) .
                $output->render_chart($chart),
            ['class' => 'local-deptdashboard-ratio-chart', 'aria-labelledby' => $headingid]);
    }

    /** Construct the shared report and homepage canvas. */
    public static function ratio_chart(array $totals): ?\core\chart_bar {
        $ratios = [
            ['chartteachersactive', 'activelecturers', 'lecturers', '#1b4590'],
            ['chartstudentsactive', 'learningstudents', 'enrolledstudents', '#2a756f'],
            ['chartclassesassigned', 'withteachers', 'courses', '#3567af'],
            ['chartclassesmaterials', 'completecourses', 'courses', '#94611f'],
        ];
        $labels = $values = $colors = [];
        foreach ($ratios as [$label, $numerator, $denominator, $color]) {
            if ($totals[$denominator] > 0) {
                $labels[] = get_string($label, 'local_deptdashboard');
                $values[] = round(100 * $totals[$numerator] / $totals[$denominator], 2);
                $colors[] = $color;
            }
        }
        if (!$values) {
            return null;
        }
        $chart = new \core\chart_bar();
        $chart->set_horizontal(true);
        $chart->set_legend_options(['display' => false]);
        $chart->set_labels($labels);
        $axis = $chart->get_xaxis(0, true);
        $axis->set_min(0);
        $axis->set_max(100);
        $axis->set_stepsize(25);
        $axis->set_label(get_string('chartpercent', 'local_deptdashboard'));
        $series = new \core\chart_series(get_string('chartpercent', 'local_deptdashboard'), $values);
        $series->set_colors($colors);
        $chart->add_series($series);
        return $chart;
    }

    /** Find the dated myTLU semester that contains today, preferring the most recent start. */
    public static function current_period(): array {
        $calendar = json_decode((string) get_config('local_deptdashboard', 'mytlu_semester_calendar'), true);
        $now = time();
        $start = 0;
        $period = [];
        foreach ($calendar ?? [] as $code => $dates) {
            if ($dates['start'] > $start && $dates['start'] <= $now && $now < $dates['end']) {
                $period = explode('_', $code);
                $start = $dates['start'];
            }
        }
        return $period;
    }

    /** Resolve the current calendar period within the user's default report scope. */
    public static function homepage_scope(array $datebounds = []): array {
        $categoryid = self::can_view_all() ? 0 : array_key_first(self::department_categories());
        if ($categoryid === null) { return []; }
        $years = self::academic_years((int)$categoryid);
        if (!$years) { return []; }
        $period = self::current_period();
        $calendar = json_decode((string)get_config('local_deptdashboard', 'mytlu_semester_calendar'), true) ?: [];
        if ($datebounds) {
            $best = 0;
            foreach ($calendar as $code => $bounds) {
                $overlap = min($datebounds[1] + 1, $bounds['end']) - max($datebounds[0], $bounds['start']);
                if ($overlap > $best) { $best = $overlap; $period = explode('_', $code); }
            }
        }
        uasort($years, static fn($a, $b) => strnatcasecmp($a->name, $b->name));
        $yearid = (int)array_key_last($years);
        foreach ($years as $year) {
            if ($period && preg_match('/' . $period[1] . '\s*[-–]\s*' . $period[2] . '$/u', trim($year->name))) {
                $yearid = (int)$year->id; break;
            }
        }
        $semesterid = 0;
        if (!$datebounds && $period) {
            $roman = ['1'=>'I','2'=>'II','3'=>'III'][$period[0]] ?? '';
            foreach (self::semesters((int)$categoryid, $yearid) as $semester) {
                if (preg_match('/^(?:học kỳ|hk)\s*(?:' . $roman . '|' . $period[0] . ')(?=$|[\s_(\-])/iu', trim($semester->name))) {
                    $semesterid = (int)$semester->id; break;
                }
            }
        }
        return ['categoryid'=>(int)$categoryid,'yearid'=>$yearid,'semesterid'=>$semesterid];
    }

    public static function scope_fingerprint(int $categoryid, int $yearid, int $semesterid, string $cohortkey = ''): string {
        [, $ids] = self::department_scope($categoryid, $yearid, $semesterid, $cohortkey);
        sort($ids);
        return hash('sha256', json_encode($ids));
    }

    /** Moodle category paths end in a slash; compare them without adding a duplicate separator. */
    private static function is_category_descendant_path(string $candidate, string $ancestor): bool {
        return strpos(rtrim($candidate, '/') . '/', rtrim($ancestor, '/') . '/') === 0;
    }

    /** Identify cohort nodes such as "Khóa 68" or "K68". */
    private static function is_cohort_category(string $name): bool {
        $name = \core_text::strtolower(trim($name));
        $name = preg_replace('/\s+/u', ' ', $name);
        return (bool)preg_match('/^(?:(?:kh[oó]a|khoá)\s*k?\s*\d{2,4}|k\d{2,4})$/u', $name);
    }

    /** Resolve a department or institution selection to course categories for one year and optional semester. */
    private static function department_scope(int $categoryid, int $yearid, int $semesterid, string $cohortkey = ''): array {
        $departments = self::department_categories();
        if ($categoryid === 0 && self::can_view_all()) {
            $selected = (object)['id' => 0, 'name' => get_string('allinstitution', 'local_deptdashboard')];
            $departmentkeys = [];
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
        if ($categoryid === 0) {
            $ids = [];
            foreach ($allcategories as $category) {
                if (!self::is_category_descendant_path($category->path, $scopepath)) { continue; }
                $match = $cohortkey === '';
                foreach (array_filter(explode('/', $category->path)) as $ancestorid) {
                    $ancestor = $allcategories[(int)$ancestorid] ?? null;
                    $match = $match || ($ancestor && self::cohort_key($ancestor->name) === $cohortkey);
                }
                if ($match) { $ids[] = (int)$category->id; }
            }
            return [$selected, $ids, []];
        }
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

    /** Build dashboard data for one department or institution across a selected year and optional semester. */
    public static function report(int $categoryid, int $yearid, int $semesterid, int $page = 0,
            int $perpage = self::COURSES_PER_PAGE, array $datebounds = [], ?\DateTimeZone $dailytimezone = null,
            bool $summaryonly = false, string $cohortkey = '', ?array $displaycourseids = null,
            int $onlycourseid = 0): array {
        $includeuserids = false;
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
        if (!$datebounds) {
            [$start, $end] = self::default_bounds($yearid, $semesterid, $start, $end);
            $daterange = self::report_date_range($start, $end);
        }
        if ($datebounds) {
            [$start, $end] = $datebounds;
            $daterange = $start && $end >= $start ? userdate($start, get_string('strftimedate', 'langconfig')) . ' – ' .
                userdate($end, get_string('strftimedate', 'langconfig')) : get_string('datesunknown', 'local_deptdashboard');
        }
        [$coursefiltersql, $coursefilterparams] = $categoryids ?
            self::category_course_filter($categoryids, 'reportcourse') : ['= 0', []];
        if ($onlycourseid) {
            $category = $DB->get_field('course', 'category', ['id'=>$onlycourseid]);
            if (!in_array((int)$category, $categoryids, true) || $onlycourseid === SITEID) {
                throw new \moodle_exception('nopermissions', 'error', '', 'view department course');
            }
        }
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
        if ($summaryonly) { $pagecourseids = []; }
        $displaylookup = array_fill_keys($pagecourseids, true);
        $data = [
            'category' => $selected,
            'years' => $years,
            'year' => $years[$yearid] ?? null,
            'semesters' => $semesters,
            'semester' => $semesters[$semesterid] ?? null,
            'daterange' => $daterange,
            'datebounds' => [$start, $end],
            'daily' => ['visits' => [], 'materials' => []],
            'cohortkey' => $cohortkey,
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
        $departmentusers = $categoryid === 0 ? [] : self::department_users($departmentkeys);
        $departmentuserids = $categoryid === 0 ? null : [];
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
        [$visits, , , $data['daily']['visits']] = self::role_log_counts($courseids, $studentlist, $start, $end, null, '\\core\\event\\course_viewed', null, $dailytimezone);
        [, $activebycourse, $students] = self::role_log_counts($courseids, $studentlist, $start, $end,
            \core\event\base::LEVEL_PARTICIPATING);
        [, , $teachers] = self::role_log_counts($courseids, $teacherlist, $start, $end,
            \core\event\base::LEVEL_TEACHING, null, $departmentuserids);

        if ($categoryid === 0) {
            $lecturers = [];
            foreach ($teacherlist as $list) { $lecturers += $list; }
            $data['totals']['lecturers'] = count($lecturers);
        }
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
            $day = $dailytimezone ? self::day_sql($dailytimezone, $start, $end) : '';
            $dayselect = $day ? ", $day AS localday" : '';
            $daygroup = $day ? ", $day" : '';
            $views = $DB->get_recordset_sql("SELECT l.courseid, l.contextinstanceid $dayselect, COUNT(*) AS viewcount
                    FROM {logstore_standard_log} l
                    WHERE l.courseid $coursefiltersql AND l.contextlevel = :modulecontext
                      AND l.eventname IN (:resourceviewevent, :folderviewevent)
                      AND l.timecreated >= :starttime AND l.timecreated <= :endtime
                    GROUP BY l.courseid, l.contextinstanceid $daygroup", $viewparams);
            foreach ($views as $view) {
                $module = $filemodules[$view->contextinstanceid] ?? null;
                if ($module && (int)$module->course === (int)$view->courseid) {
                    if ($day) {
                        $date = gmdate('Y-m-d', (int)$view->localday);
                        $data['daily']['materials'][$date] = ($data['daily']['materials'][$date] ?? 0) + (int)$view->viewcount;
                    }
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

    /** Aggregate the same log query by course, optionally splitting each count at local midnight. */
    private static function log_counts(string $sql, array $params, string $course, string $count, ?\DateTimeZone $timezone): array {
        global $DB;
        if (!$timezone || !$params['starttime']) {
            return [$DB->get_records_sql_menu("SELECT $course, $count $sql GROUP BY $course", $params), []];
        }
        $start = $params['starttime'];
        $offset = (string) $timezone->getOffset(new \DateTimeImmutable('@' . $start));
        $transitions = array_slice($timezone->getTransitions($start, $params['endtime'] + 1) ?: [], 1);
        if ($transitions) {
            $cases = [];
            foreach (array_reverse($transitions) as $change) {
                $cases[] = 'WHEN l.timecreated >= ' . (int) $change['ts'] . ' THEN ' . (int) $change['offset'];
            }
            $offset = '(CASE ' . implode(' ', $cases) . ' ELSE ' . $offset . ' END)';
        }
        $shifted = "(l.timecreated + $offset)";
        $day = "($shifted - " . $DB->sql_modulo($shifted, (string) DAYSECS) . ')';
        $records = $DB->get_recordset_sql("SELECT $course AS courseid, $day AS localday, $count AS eventcount
                                           $sql GROUP BY $course, $day", $params);
        $bycourse = $byday = [];
        foreach ($records as $row) {
            $date = gmdate('Y-m-d', (int) $row->localday);
            $byday[$date] = ($byday[$date] ?? 0) + (int) $row->eventcount;
            $bycourse[$row->courseid] = ($bycourse[$row->courseid] ?? 0) + (int) $row->eventcount;
        }
        $records->close();
        return [$bycourse, $byday];
    }

    /** Return unique teacher/student activity summaries for CSV export. */
    public static function activity_export_rows(int $categoryid, int $yearid, int $semesterid, string $type,
            array $datebounds = [], string $cohortkey = ''): array {
        global $DB;
        if (!in_array($type, ['teacher', 'student'], true)) {
            throw new \moodle_exception('invalidparameter');
        }
        [$selected, $categoryids, $departmentkeys] = self::department_scope($categoryid, $yearid, $semesterid, $cohortkey);
        $departmentuserids = $categoryid !== 0 && $type === 'teacher' ?
            array_map('intval', array_keys(self::department_users($departmentkeys))) : null;
        if (!$categoryids) {
            return [];
        }
        if ($datebounds) {
            return self::activity_users_for_categories($categoryids, $datebounds[0], $datebounds[1], $type, $departmentuserids);
        }
        [$coursefilter, $courseparams] = self::category_course_filter($categoryids, 'exportdate');
        $bounds = $DB->get_record_sql("SELECT MIN(NULLIF(startdate, 0)) AS startdate,
                MAX(NULLIF(enddate, 0)) AS enddate FROM {course} WHERE id {$coursefilter}", $courseparams);
        $start = (int)($bounds->startdate ?? 0);
        $end = (int)($bounds->enddate ?? 0);
        if (!$start || !$end || $end < $start) {
            return [];
        }
        [$start, $end] = self::default_bounds($yearid, $semesterid, $start, $end);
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
    private static function course_teacher_map(array $categoryids): array {
        global $DB;
        [$coursesql, $params] = self::category_course_filter($categoryids, 'teacherctx');
        $params['contextlevel'] = CONTEXT_COURSE;
        $records = $DB->get_recordset_sql("SELECT ctx.instanceid AS courseid, ra.userid,
                    u.firstname, u.lastname, u.email
                FROM {context} ctx
                JOIN {context} rolectx ON (rolectx.id = ctx.id OR ctx.path LIKE CONCAT(rolectx.path, '/%'))
                JOIN {role_assignments} ra ON ra.contextid = rolectx.id
                JOIN {role} r ON r.id = ra.roleid
                JOIN {user} u ON u.id = ra.userid
                WHERE ctx.contextlevel = :contextlevel AND ctx.instanceid {$coursesql} AND u.deleted = 0 AND u.suspended = 0
                    AND (r.archetype IN ('editingteacher', 'teacher')
                         OR LOWER(r.shortname) LIKE '%teacher%' OR LOWER(r.shortname) LIKE '%lecturer%'
                         OR LOWER(r.shortname) LIKE '%giangvien%' OR LOWER(r.shortname) LIKE '%giang_vien%'
                         OR LOWER(r.name) LIKE N'%giảng viên%')
                ORDER BY u.lastname, u.firstname", $params);
        $result = [];
        foreach ($records as $record) {
            $result[$record->courseid][$record->userid] = fullname($record);
        }
        $records->close();
        return $result;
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
        $users = $DB->get_records_select('user', "department {$insql} AND deleted = 0 AND suspended = 0", $params, '',
            'id, department');
        return array_filter($users, static fn($user) => isset($departmentkeys[self::normalise_department($user->department)]));
    }

    /** Count unique users with substantive teaching or learning events. */
    private static function count_activity_users_for_categories(array $categoryids, int $start, int $end, string $type,
            ?array $departmentuserids = null): int {
        global $DB;
        if (!$categoryids || !in_array($type, ['teacher', 'student'], true)) {
            return 0;
        }
        if ($type === 'teacher' && $departmentuserids === []) {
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
        if ($type === 'teacher' && $departmentuserids !== null) {
            [$useridsql, $useridparams] = $DB->get_in_or_equal($departmentuserids, SQL_PARAMS_NAMED, 'countteacher');
            $useridcondition = " AND l.userid {$useridsql}";
            $params += $useridparams;
        }
        return (int)$DB->count_records_sql("SELECT COUNT(DISTINCT l.userid)
                FROM {logstore_standard_log} l
                JOIN {context} ctx ON ctx.contextlevel = :contextlevel AND ctx.instanceid = l.courseid
                JOIN {role_assignments} ra ON ra.userid = l.userid
                JOIN {context} rolectx ON rolectx.id = ra.contextid
                    AND (rolectx.id = ctx.id OR ctx.path LIKE CONCAT(rolectx.path, '/%'))
                JOIN {role} r ON r.id = ra.roleid AND {$rolecondition}
                JOIN {user} u ON u.id = l.userid AND u.deleted = 0 AND u.suspended = 0
                WHERE l.courseid {$coursefilter} AND l.edulevel = :edulevel AND l.crud <> :readcrud
                    AND l.timecreated >= :starttime AND l.timecreated <= :endtime {$useridcondition}", $params);
    }

    /** Aggregate substantive teaching or learning events by unique user for CSV export. */
    private static function activity_users_for_categories(array $categoryids, int $start, int $end, string $type,
            ?array $departmentuserids = null): array {
        global $DB;
        if (!$categoryids || !$start || $end < $start || !in_array($type, ['teacher','student'], true) ||
                ($type === 'teacher' && $departmentuserids === [])) { return []; }
        [$filter, $params] = self::category_course_filter($categoryids, 'exportcourses');
        $courses = $DB->get_records_select('course', "id $filter", $params, '', 'id,fullname');
        $roles = self::course_role_map(array_map('intval', array_keys($courses)), $type);
        $allowed = $type === 'teacher' && $departmentuserids !== null ? array_fill_keys($departmentuserids, true) : null;
        $users = [];
        foreach (array_chunk(array_keys($courses), 500) as $chunk) {
            [$in, $p] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'exportcourse');
            $rows = $DB->get_recordset_sql("SELECT l.courseid,l.userid,COUNT(*) AS activitycount,
                    MIN(l.timecreated) AS firstactivity,MAX(l.timecreated) AS lastactivity
                FROM {logstore_standard_log} l WHERE l.courseid $in AND l.timecreated>=:start AND l.timecreated<=:end
                    AND l.edulevel=:level AND l.crud<>:readcrud GROUP BY l.courseid,l.userid",
                $p+['start'=>$start,'end'=>$end,'level'=>$type==='teacher'?\core\event\base::LEVEL_TEACHING: \core\event\base::LEVEL_PARTICIPATING,'readcrud'=>'r']);
            foreach ($rows as $row) {
                $uid=(int)$row->userid; $cid=(int)$row->courseid;
                if (!isset($roles[$cid][$uid]) || ($allowed !== null && !isset($allowed[$uid]))) { continue; }
                if (!isset($users[$uid])) {
                    $users[$uid]=['userid'=>$uid,'activitycount'=>0,'courses'=>[],
                        'firstactivity'=>(int)$row->firstactivity,'lastactivity'=>(int)$row->lastactivity];
                }
                $users[$uid]['activitycount']+=(int)$row->activitycount;
                $users[$uid]['courses'][$cid]=$courses[$cid]->fullname;
                $users[$uid]['firstactivity']=min($users[$uid]['firstactivity'],(int)$row->firstactivity);
                $users[$uid]['lastactivity']=max($users[$uid]['lastactivity'],(int)$row->lastactivity);
            }
            $rows->close();
        }
        foreach (array_chunk(array_keys($users),500) as $chunk) {
            [$in,$p]=$DB->get_in_or_equal($chunk,SQL_PARAMS_NAMED,'exportuser');
            foreach ($DB->get_records_select('user',"id $in",$p,'','id,username,firstname,lastname,email,department') as $user) {
                $row=&$users[$user->id]; $row+=['username'=>$user->username,'fullname'=>fullname($user),
                    'email'=>$user->email,'department'=>$user->department];
                $row['coursecount']=count($row['courses']); $row['courses']=implode('; ',$row['courses']); unset($row);
            }
        }
        uasort($users, static fn($a,$b)=>strnatcasecmp($a['fullname'],$b['fullname']));
        return array_values($users);
    }

    /** Normalise category and user profile department names for roster matching. */
    private static function normalise_department(string $department): string {
        $department = \core_text::strtolower(trim($department));
        $department = preg_replace('/^bộ môn\s*/u', '', $department);
        return preg_replace('/[^\p{L}\p{N}]+/u', '', $department);
    }

    private static function has_department_role_in_category(int $categoryid): bool {
        $assignedcategories = self::department_role_category_ids();
        return isset($assignedcategories[$categoryid]);
    }

    private static function department_role_category_ids(): array {
        global $DB, $USER;
        static $byuser = [];
        $userid = (int)($USER->id ?? 0);
        $cache = $byuser[$userid] ?? null;

        if ($cache !== null) {
            return $byuser[$userid] = $cache;
        }
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'deptdashboardhead']);
        if (!$roleid || empty($USER->id)) {
            $cache = [];
            return $byuser[$userid] = $cache;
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
        return $byuser[$userid] = $cache;
    }

    private static function cohort_key(string $name): string {
        if (preg_match('/^(?:kh[oó]a\s*|k)(\d{2,4})$/iu', trim($name), $matches)) {
            return 'k' . $matches[1];
        }
        return '';
    }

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

    private static function role_log_counts(array $courseids, array $roles, int $start, int $end,
            ?int $edulevel = null, ?string $eventname = null, ?array $allowedusers = null, ?\DateTimeZone $timezone = null): array {
        global $DB;
        $events = $counts = $users = $daily = [];
        if (!$courseids || !$roles || !$start || !$end || $allowedusers === []) {
            return [$events, array_map('count', $counts), $users, $daily];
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
            if ($eventname !== null) {
                $condition .= ' AND l.contextlevel = :eventcontext AND l.contextinstanceid = l.courseid';
                $params['eventcontext'] = CONTEXT_COURSE;
            }
            $day = $timezone ? self::day_sql($timezone, $start, $end) : '';
            $dayselect = $day ? ", $day AS localday" : '';
            $daygroup = $day ? ", $day" : '';
            $records = $DB->get_recordset_sql("SELECT l.courseid, l.userid $dayselect, COUNT(*) AS eventcount
                    FROM {logstore_standard_log} l WHERE l.courseid {$coursesql}
                      AND l.timecreated >= :logstart AND l.timecreated <= :logend {$condition}
                    GROUP BY l.courseid, l.userid $daygroup", $params);
            foreach ($records as $record) {
                $courseid = (int)$record->courseid;
                $userid = (int)$record->userid;
                if (!isset($roles[$courseid][$userid]) || ($allowedset !== null && !isset($allowedset[$userid]))) {
                    continue;
                }
                $events[$courseid] = ($events[$courseid] ?? 0) + (int)$record->eventcount;
                $counts[$courseid][$userid] = true;
                if ($day) {
                    $date = gmdate('Y-m-d', (int)$record->localday);
                    $daily[$date] = ($daily[$date] ?? 0) + (int)$record->eventcount;
                }
                $users[$userid] = $userid;
            }
            $records->close();
        }
        return [$events, array_map('count', $counts), $users, $daily];
    }

    private static function day_sql(\DateTimeZone $timezone, int $start, int $end): string {
        global $DB;
        $offset = (string)$timezone->getOffset(new \DateTimeImmutable('@' . $start));
        $changes = array_slice($timezone->getTransitions($start, $end + 1) ?: [], 1);
        if ($changes) {
            $cases = [];
            foreach (array_reverse($changes) as $change) {
                $cases[] = 'WHEN l.timecreated >= ' . (int)$change['ts'] . ' THEN ' . (int)$change['offset'];
            }
            $offset = '(CASE ' . implode(' ', $cases) . ' ELSE ' . $offset . ' END)';
        }
        $shifted = "(l.timecreated + $offset)";
        return '(' . $shifted . ' - ' . $DB->sql_modulo($shifted, (string)DAYSECS) . ')';
    }

    private static function default_bounds(int $yearid, int $semesterid, int $fallbackstart, int $fallbackend): array {
        global $DB;
        $calendar = json_decode((string)get_config('local_deptdashboard', 'mytlu_semester_calendar'), true) ?: [];
        $year = $DB->get_field('course_categories', 'name', ['id' => $yearid]);
        $semester = $semesterid ? $DB->get_field('course_categories', 'name', ['id' => $semesterid]) : '';
        $term = 0;
        if ($semester && preg_match('/(?:học kỳ|hk)\s*(III|II|I|[123])(?=$|[\s_(\-])/iu', $semester, $m)) {
            $term = ['I'=>1,'II'=>2,'III'=>3][$m[1]] ?? (int)$m[1];
        }
        $ranges = [];
        if (preg_match('/(\d{4})\s*[-–]\s*(\d{4})/', (string)$year, $m)) {
            foreach ($calendar as $code => $bounds) {
                if (preg_match('/^([123])_' . $m[1] . '_' . $m[2] . '$/', $code, $t) && (!$term || $term === (int)$t[1])) {
                    $ranges[] = $bounds;
                }
            }
        }
        if ($ranges) {
            return [min(array_column($ranges, 'start')), min(time(), max(array_column($ranges, 'end')) - 1)];
        }
        return [$fallbackstart, $fallbackend ? min(time(), $fallbackend) : 0];
    }
}
