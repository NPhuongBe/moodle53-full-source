<?php
defined('MOODLE_INTERNAL') || die();

/** Quick access to the department course dashboard from the Moodle user dashboard. */
class block_deptdashboard extends block_base {
    public function init(): void {
        $this->title = get_string('pluginname', 'block_deptdashboard');
    }

    public function applicable_formats(): array {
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
        $page = max(0, optional_param('deptdashboard_page', 0, PARAM_INT));
        $report = \local_deptdashboard\local\dashboard::report($categoryid, $yearid, $semesterid, $page,
            \local_deptdashboard\local\dashboard::COURSES_PER_PAGE);
        $PAGE->requires->css(new moodle_url('/local/deptdashboard/styles.css'));

        $html = html_writer::start_div('block-deptdashboard-content');
        $html .= html_writer::tag('h3', format_string($report['category']->name),
            ['class' => 'local-deptdashboard-heading']);

        $formaction = $PAGE->pagetype === 'site-index' ? '/' : '/my/index.php';
        $html .= html_writer::start_tag('form', [
            'method' => 'get',
            'action' => new moodle_url($formaction),
            'class' => 'local-deptdashboard-filters',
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
                ['value' => 0, 'selected' => $categoryid === 0]);
        }
        foreach ($options as $id => $label) {
            $categoryselect .= html_writer::tag('option', $label,
                ['value' => $id, 'selected' => (int)$id === $categoryid]);
        }
        $html .= html_writer::tag('select', $categoryselect,
            ['id' => 'deptdashboard_categoryid', 'name' => 'deptdashboard_categoryid',
                'onchange' => 'this.form.submit()']);
        $html .= html_writer::end_div();
        }
        $html .= html_writer::start_div('local-deptdashboard-filter-field');
        $html .= html_writer::label(get_string('academicyear', 'local_deptdashboard'), 'deptdashboard_yearid');
        $yearselect = html_writer::tag('option', get_string('chooseyear', 'local_deptdashboard'),
            ['value' => 0, 'selected' => !$yearid]);
        foreach ($years as $year) {
            $yearselect .= html_writer::tag('option', format_string($year->name), [
                'value' => $year->id, 'selected' => (int)$year->id === $yearid,
            ]);
        }
        $html .= html_writer::tag('select', $yearselect,
            ['id' => 'deptdashboard_yearid', 'name' => 'deptdashboard_yearid']);
        $html .= html_writer::end_div();
        $html .= html_writer::start_div('local-deptdashboard-filter-field');
        $html .= html_writer::label(get_string('semester', 'local_deptdashboard'), 'deptdashboard_semesterid');
        $semesterselect = html_writer::tag('option', get_string('allyear', 'local_deptdashboard'),
            ['value' => 0, 'selected' => !$semesterid]);
        $semesterlabels = [];
        foreach ($semesters as $semester) {
            if (!isset($semesterlabels[$semester->id])) {
                $semesterlabels[$semester->id] = \local_deptdashboard\local\dashboard::semester_label($semester);
            }
            $semesterselect .= html_writer::tag('option', $semesterlabels[$semester->id], [
                'value' => $semester->id, 'data-yearid' => $yearid,
                'selected' => (int)$semester->id === $semesterid,
            ]);
        }
        $semesterattrs = ['id' => 'deptdashboard_semesterid'];
        $semesterattrs['name'] = 'deptdashboard_semesterid';
        if (!$yearid) {
            $semesterattrs['disabled'] = 'disabled';
        }
        $html .= html_writer::tag('select', $semesterselect, $semesterattrs);
        $html .= html_writer::end_div();
        $html .= html_writer::empty_tag('input', [
            'type' => 'hidden', 'name' => 'deptdashboard_page', 'value' => 0,
        ]);
        $html .= html_writer::empty_tag('input', [
            'type' => 'submit', 'class' => 'btn btn-primary', 'value' => get_string('filter'),
        ]);
        $html .= html_writer::end_tag('form');
        $html .= html_writer::div($OUTPUT->notification(get_string('chooseyearsemester', 'local_deptdashboard'), 'info'), '', [
            'id' => 'deptdashboard-block-choose-prompt', 'hidden' => (bool)$yearid,
        ]);
        $html .= html_writer::div(get_string('filterpending', 'local_deptdashboard'), 'alert alert-info', [
            'id' => 'deptdashboard-block-filter-pending', 'hidden' => true,
        ]);
        $html .= html_writer::script("(function(){const f=document.querySelector('.block-deptdashboard-content .local-deptdashboard-filters'),y=document.getElementById('deptdashboard_yearid'),s=document.getElementById('deptdashboard_semesterid');if(!f||!y||!s)return;function update(){s.disabled=!y.value;for(const o of s.options){if(o.value!=='0'){o.disabled=o.dataset.yearid!==y.value;o.hidden=o.disabled;}}if(s.selectedOptions[0]&&s.selectedOptions[0].disabled)s.value='0';}y.addEventListener('change',function(){update();if(y.value)f.submit();});update();})();");

        if (!$yearid) {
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
                'categoryid' => $categoryid, 'yearid' => $yearid, 'semesterid' => $semesterid, 'type' => $type,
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
                        'deptdashboard_semesterid' => $semesterid,
                        'deptdashboard_page' => $page - 1,
                    ]), get_string('previouspage', 'local_deptdashboard'), ['class' => 'btn btn-secondary']);
                }
                $html .= html_writer::tag('span', get_string('pageof', 'local_deptdashboard', (object)[
                    'page' => $page + 1, 'total' => $totalpages,
                ]), ['class' => 'local-deptdashboard-pagecount']);
                if ($page + 1 < $totalpages) {
                    $html .= html_writer::link(new moodle_url('/my/index.php', [
                        'deptdashboard_categoryid' => $categoryid, 'deptdashboard_yearid' => $yearid,
                        'deptdashboard_semesterid' => $semesterid,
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
