<?php
defined('MOODLE_INTERNAL') || die();

/** Quick access to the department course dashboard from the Moodle user dashboard. */
class block_deptdashboard extends block_base {
    public function init(): void {
        $this->title = get_string('pluginname', 'block_deptdashboard');
    }

    public function applicable_formats(): array {
        return ['my' => true, 'site-index' => false];
    }

    public function get_content_for_output($output) {
        // Older installations may still have this block placed on the site home.
        if ($this->page->pagetype === 'site-index') {
            return null;
        }
        return parent::get_content_for_output($output);
    }

    public function user_can_addto($page): bool {
        return \local_deptdashboard\local\dashboard::can_access_dashboard() && parent::user_can_addto($page);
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
        if (!$categories && !\local_deptdashboard\local\dashboard::can_view_all()) {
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
        $departmentfilters = $filtercatalog[$categoryid] ?? ['years' => [], 'semesters' => []];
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
        $cohorts = $yearid ? ($departmentfilters['cohorts'][$yearid] ?? []) : [];
        $cohortkey = optional_param('deptdashboard_cohortkey', '', PARAM_ALPHANUMEXT);
        if ($cohortkey !== '' && !isset($cohorts[$cohortkey])) { $cohortkey = ''; }
        $page = max(0, optional_param('deptdashboard_page', 0, PARAM_INT));
        $report = \local_deptdashboard\local\dashboard::report($categoryid, $yearid, $semesterid, $page,
            \local_deptdashboard\local\dashboard::COURSES_PER_PAGE, cohortkey: $cohortkey);
        $PAGE->requires->css(new moodle_url('/local/deptdashboard/styles.css'));

        $html = html_writer::start_div('block-deptdashboard-content') . $facultyoverview;
        if (is_siteadmin()) {
            $html .= html_writer::link(new moodle_url('/local/deptdashboard/managegroups.php'), get_string('managegroups','local_deptdashboard'), ['class'=>'btn btn-outline-primary me-2 mb-3']);
            $html .= html_writer::link(new moodle_url('/local/deptdashboard/manageheads.php'), get_string('manageheads','local_deptdashboard'), ['class'=>'btn btn-outline-primary me-2 mb-3']);
        }
        $html .= html_writer::start_div('local-deptdashboard-filter-heading');
        $html .= html_writer::tag('h3', format_string($report['category']->name),
            ['class' => 'local-deptdashboard-heading']);
        if (\local_deptdashboard\local\activity_log::is_admin()) {
            $html .= html_writer::link(new moodle_url('/local/deptdashboard/records.php'),
                get_string('openevidencedashboard', 'local_deptdashboard'), ['class' => 'btn btn-outline-primary']);
        }
        $html .= html_writer::end_div();

        $html .= html_writer::start_tag('form', [
            'method' => 'get',
            'action' => new moodle_url('/my/index.php'),
            'class' => 'local-deptdashboard-filters', 'id' => 'deptdashboard-block-filters',
        ]);
        $options = [];
        foreach ($categories as $category) {
            $options[$category->id] = format_string($category->name);
        }
        if (count($categories) > 1 || \local_deptdashboard\local\dashboard::can_view_all()) {
        $html .= html_writer::start_div('local-deptdashboard-filter-field');
        $html .= html_writer::label(get_string('choosecategory', 'local_deptdashboard'), 'deptdashboard_categoryid');
        $categoryselect = '';
        if (\local_deptdashboard\local\dashboard::can_view_all()) {
            $categoryselect .= html_writer::tag('option', get_string('allinstitution', 'local_deptdashboard'),
                ['value' => 0, 'selected' => $categoryid === 0 ? 'selected' : null]);
        }
        foreach ($options as $id => $label) {
            $categoryselect .= html_writer::tag('option', $label,
                ['value' => $id, 'selected' => (int)$id === $categoryid ? 'selected' : null]);
        }
        $html .= html_writer::tag('select', $categoryselect,
            ['id' => 'deptdashboard_categoryid', 'name' => 'deptdashboard_categoryid',
                'data-dependent-category' => '1']);
        $html .= html_writer::end_div();
        }
        $html .= html_writer::start_div('local-deptdashboard-filter-field');
        $html .= html_writer::label(get_string('academicyear', 'local_deptdashboard'), 'deptdashboard_yearid');
        $yearselect = html_writer::tag('option', get_string('chooseyear', 'local_deptdashboard'),
            ['value' => 0, 'selected' => !$yearid ? 'selected' : null]);
        foreach ($years as $year) {
            $yearselect .= html_writer::tag('option', format_string($year->name), [
                'value' => $year->id, 'selected' => (int)$year->id === $yearid ? 'selected' : null,
            ]);
        }
        $html .= html_writer::tag('select', $yearselect,
            ['id' => 'deptdashboard_yearid', 'name' => 'deptdashboard_yearid']);
        $html .= html_writer::end_div();
        $html .= html_writer::start_div('local-deptdashboard-filter-field');
        $html .= html_writer::label(get_string('semester', 'local_deptdashboard'), 'deptdashboard_semesterid');
        $semesterselect = html_writer::tag('option', get_string('allyear', 'local_deptdashboard'),
            ['value' => 0, 'selected' => !$semesterid ? 'selected' : null]);
        $semesterlabels = [];
        foreach ($semesters as $semester) {
            if (!isset($semesterlabels[$semester->id])) {
                $semesterlabels[$semester->id] = \local_deptdashboard\local\dashboard::semester_label($semester);
            }
            $semesterselect .= html_writer::tag('option', $semesterlabels[$semester->id], [
                'value' => $semester->id, 'data-yearid' => $yearid,
                'selected' => (int)$semester->id === $semesterid ? 'selected' : null,
            ]);
        }
        $semesterattrs = ['id' => 'deptdashboard_semesterid'];
        $semesterattrs['name'] = 'deptdashboard_semesterid';
        if (!$yearid) {
            $semesterattrs['disabled'] = 'disabled';
        }
        $html .= html_writer::tag('select', $semesterselect, $semesterattrs);
        $html .= html_writer::end_div();
        $html .= html_writer::start_div('local-deptdashboard-filter-field');
        $html .= html_writer::label(get_string('cohort','local_deptdashboard'), 'deptdashboard_cohortkey');
        $html .= html_writer::select([''=>get_string('allcohorts','local_deptdashboard')]+$cohorts, 'deptdashboard_cohortkey', $cohortkey, false, ['id'=>'deptdashboard_cohortkey','disabled'=>!$yearid]);
        $html .= html_writer::end_div();
        $html .= html_writer::empty_tag('input', [
            'type' => 'hidden', 'name' => 'deptdashboard_page', 'value' => 0,
        ]);
        $html .= html_writer::empty_tag('input', [
            'type' => 'submit', 'class' => 'btn btn-primary', 'value' => get_string('filter'),
        ]);
        $html .= html_writer::end_tag('form');
        $html .= html_writer::div($OUTPUT->notification(get_string('chooseyearsemester', 'local_deptdashboard'), 'info'), '', [
            'id' => 'deptdashboard-block-choose-prompt', 'hidden' => $yearid ? 'hidden' : null,
        ]);
        $html .= html_writer::div(get_string('filterpending', 'local_deptdashboard'), 'alert alert-info', [
            'id' => 'deptdashboard-block-filter-pending', 'hidden' => true,
        ]);
        require_once(__DIR__ . '/../../local/deptdashboard/classes/local/filter_controls.php');
        $html .= \local_deptdashboard\local\filter_controls::script('deptdashboard-block-filters', $filtercatalog, $categoryid, true);

        if (!$yearid) {
            $html .= html_writer::end_div();
            $this->content->text = $html;
            return $this->content;
        }
        $html .= html_writer::div(get_string('reportdaterange', 'local_deptdashboard', $report['daterange']),
            'local-deptdashboard-date-range');

        $totals = $report['totals'];
        $html .= \local_deptdashboard\local\dashboard::render_ratio_chart($OUTPUT, $totals);
        $cards = \local_deptdashboard\local\dashboard::summary_cards($totals, [
            'categoryid' => $categoryid, 'yearid' => $yearid, 'semesterid' => $semesterid, 'cohortkey' => $cohortkey,
        ]);
        $html .= html_writer::start_div('local-deptdashboard-cards');
        foreach ($cards as $card) {
            $cardcontent = html_writer::tag('div', $card['value'], ['class' => 'local-deptdashboard-value']) .
                html_writer::tag('div', $card['label'], ['class' => 'local-deptdashboard-label']);
            if ($card['url']) {
                $html .= html_writer::link($card['url'], $cardcontent,
                    ['class' => 'local-deptdashboard-card local-deptdashboard-card-link']);
            } else {
                $html .= html_writer::div($cardcontent, 'local-deptdashboard-card');
            }
        }
        $html .= html_writer::end_div();

        $html .= html_writer::start_div('local-deptdashboard-exports');
        foreach (['teacher' => 'exportteachers', 'student' => 'exportstudents'] as $type => $label) {
            $html .= html_writer::link(new moodle_url('/local/deptdashboard/export.php', [
                'categoryid' => $categoryid, 'yearid' => $yearid, 'semesterid' => $semesterid, 'cohortkey' => $cohortkey, 'type' => $type,
            ]), get_string($label, 'local_deptdashboard'), ['class' => 'btn btn-primary']);
        }
        $html .= html_writer::end_div();
        $html .= $OUTPUT->notification(
            get_string($categoryid === 0 ? 'institutionscopewarning' : 'scopewarning', 'local_deptdashboard'), 'info');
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
}
