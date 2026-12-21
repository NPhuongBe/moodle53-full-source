<?php
defined('MOODLE_INTERNAL') || die();

/** Quick access to the department course dashboard from the Moodle user dashboard. */
class block_deptdashboard extends block_base {
    public function init(): void {
        $this->title = get_string('pluginname', 'block_deptdashboard');
    }

    public function applicable_formats(): array {
        // Moodle checks block formats in a CLI context during plugin upgrades.
        // Permit the supported formats there, while get_content() enforces access.
        if (defined('CLI_SCRIPT') && CLI_SCRIPT) {
            return ['my' => true, 'site-index' => true];
        }
        $canaccess = \local_deptdashboard\local\dashboard::can_access_dashboard();
        return ['my' => $canaccess, 'site-index' => $canaccess];
    }

    public function instance_allow_multiple(): bool {
        return false;
    }

    public function get_content(): stdClass {
        global $PAGE, $OUTPUT;
        if ($this->content !== null) {
            return $this->content;
        }

        $this->content = new stdClass();
        $this->content->text = '';
        $this->content->footer = '';

        if (!isloggedin() || isguestuser() || !\local_deptdashboard\local\dashboard::can_access_dashboard()) {
            return $this->content;
        }

        $categories = \local_deptdashboard\local\dashboard::department_categories();
        if (!$categories) {
            $this->content->text = $OUTPUT->notification(
                get_string('nocategories', 'local_deptdashboard'), 'info');
            return $this->content;
        }

        $facultyoverview = '';
        if ($PAGE->pagetype === 'my-index') {
            require_once($GLOBALS['CFG']->dirroot . '/local/deptdashboard/faculty_overview.php');
            $facultyoverview = local_deptdashboard_faculty_overview();
            if ($facultyoverview !== '' && !optional_param('deptdashboard_categoryid', 0, PARAM_INT)) {
                $this->content->text = $facultyoverview;
                return $this->content;
            }
        }

        $categoryid = optional_param('deptdashboard_categoryid', 0, PARAM_INT);
        if ($categoryid === 0 && \local_deptdashboard\local\dashboard::can_view_all()) {
            // Institution-wide view.
        } else if (!isset($categories[$categoryid])) {
            $categoryid = (int)array_key_first($categories);
        }
        $filtercatalog = \local_deptdashboard\local\dashboard::filter_catalog();
        $departmentfilters = $filtercatalog[$categoryid] ?? ['years' => [], 'semesters' => [], 'cohorts' => []];
        $yearid = optional_param('deptdashboard_yearid', 0, PARAM_INT);
        $years = $departmentfilters['years'];
        if ($yearid && !isset($years[$yearid])) {
            $yearid = 0;
        }
        $semesterid = optional_param('deptdashboard_semesterid', 0, PARAM_INT);
        $semesters = $yearid ? ($departmentfilters['semesters'][$yearid] ?? []) : [];
        if ($semesterid && !isset($semesters[$semesterid])) {
            $semesterid = 0;
        }
        $cohortkey = optional_param('deptdashboard_cohortkey', '', PARAM_ALPHANUMEXT);
        $cohorts = $yearid ? ($departmentfilters['cohorts'][$yearid] ?? []) : [];
        if ($cohortkey !== '' && !isset($cohorts[$cohortkey])) {
            $cohortkey = '';
        }
        $page = max(0, optional_param('deptdashboard_page', 0, PARAM_INT));
        $report = \local_deptdashboard\local\dashboard::report_for_view($categoryid, $yearid, $semesterid, $cohortkey, $page,
            \local_deptdashboard\local\dashboard::COURSES_PER_PAGE, array_keys($cohorts));
        $PAGE->requires->css(new moodle_url('/local/deptdashboard/styles.css'));

        $html = html_writer::start_div('block-deptdashboard-content') . $facultyoverview;
        if (is_siteadmin()) {
            $html .= html_writer::link(new moodle_url('/local/deptdashboard/managegroups.php'),
                'Quản lý nhóm Khoa – Bộ môn', ['class' => 'btn btn-primary mb-3 me-2']);
            $html .= html_writer::link(new moodle_url('/local/deptdashboard/manageheads.php'),
                'Quản lý quyền Head of Department', ['class' => 'btn btn-secondary mb-3']);
        }
        $html .= html_writer::tag('h3', format_string($report['category']->name),
            ['class' => 'local-deptdashboard-heading']);

        $formaction = $PAGE->pagetype === 'site-index' ? '/' : '/my/index.php';
        $html .= \local_deptdashboard\local\filters::render($categoryid, $yearid, $semesterid, $cohortkey, $categories,
            $filtercatalog, \local_deptdashboard\local\dashboard::can_view_all(), 'deptdashboard_', new moodle_url($formaction));

        // Show department courses immediately, without waiting for activity statistics to be calculated.
        if ($categoryid && isset($categories[$categoryid])) {
            $cardpage = max(0, optional_param('deptdashboard_cardpage', 0, PARAM_INT));
            $cards = \local_deptdashboard\local\dashboard::department_course_cards(
                $categoryid, $yearid, $semesterid, $cohortkey, $cardpage);
            $html .= $this->render_department_courses($cards, $categories[$categoryid], $formaction,
                $categoryid, $yearid, $semesterid, $cohortkey);
        }

        if (!$yearid) {
            $html .= html_writer::end_div();
            $this->content->text = $html;
            return $this->content;
        }
        if (!empty($report['pending'])) {
            $html .= \local_deptdashboard\local\filters::pending($categoryid, $yearid, $semesterid, $page);
            $html .= html_writer::end_div();
            $this->content->text = $html;
            return $this->content;
        }
        $html .= html_writer::div(get_string('reportdaterange', 'local_deptdashboard', $report['daterange']),
            'local-deptdashboard-date-range');

        $totals = $report['totals'];
        $cards = [
            ['courses', (string)$totals['courses']],
            ['lecturers', (string)$totals['lecturers']],
            ['activelecturers', \local_deptdashboard\local\dashboard::ratio($totals['activelecturers'], $totals['lecturers'])],
            ['courseswithteachers', \local_deptdashboard\local\dashboard::ratio($totals['withteachers'], $totals['courses'])],
            ['courseswithmaterials', \local_deptdashboard\local\dashboard::ratio($totals['completecourses'], $totals['courses'])],
            ['materialcount', (string)$totals['materialcount']],
            ['learningstudents', \local_deptdashboard\local\dashboard::ratio($totals['learningstudents'], $totals['enrolledstudents'])],
            ['studentcourseviews', (string)$totals['studentcourseviews']],
            ['materialviews', (string)$totals['materialviews']],
        ];
        $activitytypes = ['activelecturers' => 'teacher', 'learningstudents' => 'student'];
        $html .= html_writer::start_div('local-deptdashboard-cards');
        foreach ($cards as [$label, $value]) {
            $cardcontent = html_writer::tag('div', (string)$value, ['class' => 'local-deptdashboard-value']) .
                html_writer::tag('div', get_string($label, 'local_deptdashboard'), ['class' => 'local-deptdashboard-label']);
            if (isset($activitytypes[$label])) {
                $url = new moodle_url('/local/deptdashboard/activity.php', [
                    'categoryid' => $categoryid, 'yearid' => $yearid, 'semesterid' => $semesterid,
                    'cohortkey' => $cohortkey,
                    'type' => $activitytypes[$label],
                ]);
                $html .= html_writer::link($url, $cardcontent,
                    ['class' => 'local-deptdashboard-card local-deptdashboard-card-link']);
            } else {
                $html .= html_writer::div($cardcontent, 'local-deptdashboard-card');
            }
        }
        $html .= html_writer::end_div();

        $html .= html_writer::start_div('local-deptdashboard-exports');
        foreach (['teacher' => 'exportteachers', 'student' => 'exportstudents'] as $type => $label) {
            $html .= html_writer::link(new moodle_url('/local/deptdashboard/export.php', [
                'categoryid' => $categoryid, 'yearid' => $yearid, 'semesterid' => $semesterid,
                'cohortkey' => $cohortkey, 'type' => $type,
            ]), get_string($label, 'local_deptdashboard'), ['class' => 'btn btn-primary']);
        }
        $html .= html_writer::end_div();
        $html .= $OUTPUT->notification(get_string('scopewarning', 'local_deptdashboard'), 'info');
        $html .= $OUTPUT->notification(get_string('materialcountnote', 'local_deptdashboard'), 'info');

        if (!$report['courses']) {
            $html .= $OUTPUT->notification(get_string('nocourses', 'local_deptdashboard'), 'info');
        } else {
            $totalpages = (int)ceil($report['totalcourses'] / $report['perpage']);
            $range = (object)[
                'from' => ($page * $report['perpage']) + 1,
                'to' => min(($page + 1) * $report['perpage'], $report['totalcourses']),
                'total' => $report['totalcourses'],
            ];
            $html .= $OUTPUT->notification(
                get_string('showingcourses', 'local_deptdashboard', $range), 'info');
            $html .= html_writer::start_div('local-deptdashboard-table-wrap');
            $table = new html_table();
            $table->attributes['class'] = 'generaltable local-deptdashboard-table';
            $table->head = [get_string('subject', 'local_deptdashboard'), get_string('courseclass', 'local_deptdashboard'),
                get_string('teachers', 'local_deptdashboard'), get_string('teachingactivitydetail', 'local_deptdashboard'),
                get_string('learningstudents', 'local_deptdashboard'), get_string('studentcourseviews', 'local_deptdashboard'),
                get_string('materialchecklist', 'local_deptdashboard'), get_string('details', 'local_deptdashboard')];
            foreach ($report['courses'] as $course) {
                $materials = [html_writer::tag('div', html_writer::tag('strong',
                    get_string('uploadedfiles', 'local_deptdashboard', $course->uploaded_file_count)))];
                foreach (\local_deptdashboard\local\dashboard::material_types() as $type) {
                    $mapping = $course->materials[$type] ?? null;
                    $materials[] = html_writer::tag('div', html_writer::tag('strong', get_string($type, 'local_deptdashboard')) . ': ' .
                        get_string($mapping ? 'linked' : 'notlinked', 'local_deptdashboard'),
                        ['class' => $mapping ? 'local-deptdashboard-ok' : 'local-deptdashboard-missing']);
                }
                $teacherhtml = $course->teachers ? implode(html_writer::empty_tag('br'), array_map('s', array_values($course->teachers))) :
                    html_writer::tag('span', get_string('teacherunassigned', 'local_deptdashboard'), ['class' => 'local-deptdashboard-missing']);
                $teacheractivities = [];
                foreach ($course->teachers as $teacherid => $teachername) {
                    $activity = $course->teacher_activity[$teacherid] ?? ['count' => 0, 'summary' => ''];
                    $eventcount = (int)$activity['count'];
                    $activitylabel = $eventcount ? get_string('teachingeventcount', 'local_deptdashboard', $eventcount) :
                        get_string('noteachingevents', 'local_deptdashboard');
                    if ($eventcount && !empty($activity['summary'])) {
                        $activitylabel .= html_writer::tag('div', s($activity['summary']), ['class' => 'local-deptdashboard-activity-summary']);
                    }
                    $teacheractivities[] = html_writer::tag('div', s($teachername) . ': ' . $activitylabel, [
                        'class' => $eventcount ? 'local-deptdashboard-ok' : 'local-deptdashboard-missing',
                    ]);
                }
                $teacheractivity = $teacheractivities ? implode('', $teacheractivities) :
                    html_writer::tag('span', get_string('teacherunassigned', 'local_deptdashboard'), ['class' => 'local-deptdashboard-missing']);
                $table->data[] = [
                    html_writer::link(new moodle_url('/course/view.php', ['id' => $course->id]),
                        format_string($course->fullname)),
                    format_string($course->shortname),
                    $teacherhtml,
                    $teacheractivity,
                    \local_deptdashboard\local\dashboard::ratio($course->active_students, $course->enrolled_students),
                    (string)$course->student_visits,
                    implode('', $materials),
                    html_writer::link(new moodle_url('/course/view.php', ['id' => $course->id]),
                        get_string('details', 'local_deptdashboard'), ['class' => 'btn btn-secondary']),
                ];
            }
            $html .= html_writer::table($table);
            $html .= html_writer::end_div();
            if ($totalpages > 1) {
                $html .= html_writer::start_div('local-deptdashboard-pagination');
                if ($page > 0) {
                    $html .= html_writer::link(new moodle_url('/my/index.php', [
                        'deptdashboard_categoryid' => $categoryid, 'deptdashboard_yearid' => $yearid,
                        'deptdashboard_semesterid' => $semesterid, 'deptdashboard_cohortkey' => $cohortkey,
                        'deptdashboard_page' => $page - 1,
                    ]), get_string('previouspage', 'local_deptdashboard'), ['class' => 'btn btn-secondary']);
                }
                $html .= html_writer::tag('span', get_string('pageof', 'local_deptdashboard', (object)[
                    'page' => $page + 1, 'total' => $totalpages,
                ]), ['class' => 'local-deptdashboard-pagecount']);
                if ($page + 1 < $totalpages) {
                    $html .= html_writer::link(new moodle_url('/my/index.php', [
                        'deptdashboard_categoryid' => $categoryid, 'deptdashboard_yearid' => $yearid,
                        'deptdashboard_semesterid' => $semesterid, 'deptdashboard_cohortkey' => $cohortkey,
                        'deptdashboard_page' => $page + 1,
                    ]), get_string('nextpage', 'local_deptdashboard'), ['class' => 'btn btn-secondary']);
                }
                $html .= html_writer::end_div();
            }
        }
        $html .= html_writer::end_div();
        $this->content->text = $html;
        return $this->content;
    }

    /** Render course cards for the selected department. */
    private function render_department_courses(array $cards, object $department, string $formaction,
            int $categoryid, int $yearid, int $semesterid, string $cohortkey): string {
        global $OUTPUT;
        $html = html_writer::start_div('deptdashboard-course-list');
        $title = get_string('departmentcourses', 'block_deptdashboard');
        if (str_starts_with($title, '[[')) {
            $title = str_starts_with(current_language(), 'vi') ? 'Lớp học phần do bộ môn quản lý' : 'Courses managed by the department';
        }
        $html .= html_writer::tag('h4', $title);
        if ($cards['year']) {
            $html .= html_writer::div(format_string($cards['year']->name), 'deptdashboard-course-year');
        }
        if (!$cards['courses']) {
            $html .= html_writer::div(get_string('nocourses', 'local_deptdashboard'));
            return $html . html_writer::end_div();
        }
        $html .= html_writer::start_div('deptdashboard-course-grid');
        foreach ($cards['courses'] as $course) {
            $image = \core_course\external\course_summary_exporter::get_course_image($course);
            if (!$image) {
                $image = $OUTPUT->get_generated_image_for_id($course->id);
            }
            $content = html_writer::empty_tag('img', [
                'src' => html_entity_decode($image, ENT_QUOTES, 'UTF-8'), 'alt' => '', 'loading' => 'lazy',
                'class' => 'deptdashboard-course-image',
            ]);
            $content .= html_writer::div(format_string($course->fullname), 'deptdashboard-course-name');
            $content .= html_writer::div(format_string($department->name), 'deptdashboard-course-department');
            if (!$course->visible) {
                $content .= html_writer::div(get_string('hiddenfromstudents'), 'deptdashboard-course-department');
            }
            $url = new moodle_url('/local/deptdashboard/course.php', ['courseid' => $course->id,
                'categoryid' => $categoryid, 'yearid' => $cards['year']->id, 'semesterid' => $semesterid,
                'cohortkey' => $cohortkey]);
            $html .= html_writer::link($url, $content,
                ['class' => 'deptdashboard-course-card']);
        }
        $html .= html_writer::end_div();
        $pages = (int)ceil($cards['total'] / 12);
        if ($pages > 1) {
            $params = ['deptdashboard_categoryid' => $categoryid, 'deptdashboard_yearid' => $yearid,
                'deptdashboard_semesterid' => $semesterid, 'deptdashboard_cohortkey' => $cohortkey];
            $html .= html_writer::start_div('deptdashboard-course-pages');
            if ($cards['page'] > 0) {
                $html .= html_writer::link(new moodle_url($formaction, $params + [
                    'deptdashboard_cardpage' => $cards['page'] - 1]), get_string('previouspage', 'local_deptdashboard'));
            }
            $html .= html_writer::span(($cards['page'] + 1) . ' / ' . $pages);
            if ($cards['page'] + 1 < $pages) {
                $html .= html_writer::link(new moodle_url($formaction, $params + [
                    'deptdashboard_cardpage' => $cards['page'] + 1]), get_string('nextpage', 'local_deptdashboard'));
            }
            $html .= html_writer::end_div();
        }
        return $html . html_writer::end_div();
    }
}
