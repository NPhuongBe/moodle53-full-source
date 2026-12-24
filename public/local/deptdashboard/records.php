<?php
// This file is part of Moodle - https://moodle.org/

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->libdir . '/completionlib.php');

use local_deptdashboard\local\activity_log;
use local_deptdashboard\local\learning_evidence;

admin_externalpage_setup('local_deptdashboard_learningrecords');
require_capability('moodle/site:config', context_system::instance());
$PAGE->set_cacheable(false);
$url = new moodle_url('/local/deptdashboard/records.php');
$term = core_text::substr(trim(optional_param('search', '', PARAM_TEXT)), 0, 150);
$courseid = optional_param('courseid', 0, PARAM_INT);
$data = ['url' => $url->out(false), 'search' => $term, 'searched' => $term !== ''];
$link = static fn(string $path, array $params, string $key, string $component = 'local_deptdashboard'): array => [
    'url' => (new moodle_url($path, $params))->out(false), 'label' => get_string($key, $component),
];
$data['logs'] = $link('/local/deptdashboard/logs.php', [], 'activitylog');

if ($term !== '') {
    $match = '%' . $DB->sql_like_escape($term) . '%';
    $condition = $DB->sql_like('fullname', ':fullname', false) . ' OR ' . $DB->sql_like('shortname', ':shortname', false) .
        ' OR ' . $DB->sql_equal('idnumber', ':idnumber', false) . ' OR id = :matchid';
    $courses = $DB->get_records_select('course', "id <> :siteid AND ($condition)",
        ['siteid' => SITEID, 'fullname' => $match, 'shortname' => $match, 'idnumber' => $term,
            'matchid' => ctype_digit($term) && strlen($term) <= 10 ? (int) $term : 0],
        'fullname ASC, id ASC', 'id, fullname, shortname', 0, 21);
    $data['more'] = count($courses) > 20;
    $data['courses'] = [];
    foreach (array_slice($courses, 0, 20) as $course) {
        $data['courses'][] = ['name' => $course->fullname, 'code' => $course->shortname, 'id' => $course->id,
            'url' => (new moodle_url($url, ['search' => $term, 'courseid' => $course->id]))->out(false)];
    }
}

if ($courseid && $courseid !== SITEID) {
    $course = get_course($courseid);
    $context = context_course::instance($courseid);
    $completion = new completion_info($course);
    $data['selectedcourse'] = $course->fullname;
    $data['selectedid'] = $courseid;
    $data['courselinks'] = [
        $link('/local/deptdashboard/logs.php', ['courseid' => $courseid], 'activitylog'),
        $link('/grade/report/grader/index.php', ['id' => $courseid], 'learninggradebook'),
        $link('/grade/report/user/index.php', ['id' => $courseid], 'learningfeedback'),
        $link('/grade/export/index.php', ['id' => $courseid], 'learninggradeexport'),
    ];
    if (core_plugin_manager::instance()->get_plugin_info('gradereport_history') &&
            has_capability('gradereport/history:view', $context)) {
        $data['courselinks'][] = $link('/grade/report/history/index.php', ['id' => $courseid], 'learninggradehistory');
    }
    if ($completion->is_enabled()) {
        $data['courselinks'][] = $link('/report/progress/index.php', ['course' => $courseid], 'learningcompletion');
    }
    $data['completiondisabled'] = !$completion->is_enabled();
    $data['gradehistorydisabled'] = !empty($CFG->disablegradehistory);
    $modules = array_filter(get_fast_modinfo($course)->get_cms(), static fn(cm_info $cm): bool =>
        !$cm->deletioninprogress && $cm->has_view());
    $collectedat = time();
    $evidence = learning_evidence::collect($course, $completion, $modules, $collectedat);
    $data['evidencetime'] = get_string('evidencetime', 'local_deptdashboard', userdate($collectedat));
    $data['evidenceexport'] = (new moodle_url($url, ['courseid' => $courseid, 'search' => $term]))->out(false);
    $data['sesskey'] = sesskey();
    $sources = [
        'organisation' => $link('/course/view.php', ['id' => $courseid], 'evidenceopencourse'),
        'participation' => $link('/local/deptdashboard/logs.php', ['courseid' => $courseid], 'activitylog'),
        'assessment' => ['url' => '#learning-activities-title', 'label' => get_string('learningactivities', 'local_deptdashboard')],
        'feedback' => $link('/grade/report/user/index.php', ['id' => $courseid], 'learningfeedback'),
        'results' => $link('/grade/report/grader/index.php', ['id' => $courseid], 'learninggradebook'),
    ];
    if ($completion->is_enabled()) {
        $sources['completion'] = $link('/report/progress/index.php', ['course' => $courseid], 'learningcompletion');
    }
    $data['evidencecards'] = [];
    foreach ($evidence['metrics'] as $group => $values) {
        $metrics = [];
        foreach ($values as $key => $value) {
            $metrics[] = ['label' => get_string('evidencemetric' . $group . $key, 'local_deptdashboard'),
                'value' => $value ?? '—'];
        }
        $data['evidencecards'][] = ['title' => get_string('evidencegroup' . $group, 'local_deptdashboard'),
            'metrics' => $metrics, 'link' => $sources[$group] ?? null];
    }
    $data['activities'] = [];
    foreach ($modules as $cm) {
        $links = [$link('/local/deptdashboard/logs.php', ['courseid' => $courseid, 'cmid' => $cm->id], 'activitylog')];
        $assessmentlabel = '';
        if ($cm->modname === 'assign') {
            $links[] = $link('/mod/assign/view.php', ['id' => $cm->id, 'action' => 'grading'], 'learningsubmissions');
            $assessmentlabel = get_string('evidencemetricassessmentsubmissions', 'local_deptdashboard');
        } else if ($cm->modname === 'quiz') {
            $links[] = $link('/mod/quiz/report.php', ['id' => $cm->id, 'mode' => 'overview'], 'learningattempts');
            $assessmentlabel = get_string('evidencemetricassessmentattempts', 'local_deptdashboard');
        }
        $counts = $evidence['activities'][$cm->id];
        $data['activities'][] = ['name' => $cm->name, 'id' => $cm->id, 'type' => $cm->modplural,
            'tracked' => $counts['completed'] !== null, 'completed' => $counts['completed'] ?? '—',
            'assessment' => $counts['assessment'] ?? '—', 'assessmentlabel' => $assessmentlabel, 'links' => $links];
    }
    if (optional_param('exportevidence', false, PARAM_BOOL)) {
        require_sesskey();
        require_once($CFG->libdir . '/csvlib.class.php');
        $writer = new csv_export_writer('semicolon', '"', 'text/csv; charset=utf-8', true);
        $writer->set_filename('lms-evidence-' . $courseid);
        $stamp = (new DateTimeImmutable('@' . $collectedat))->setTimezone(core_date::get_user_timezone_object())->format(DATE_ATOM);
        $base = [(string) $courseid, $course->fullname, $stamp];
        $writer->add_data(['course_id', 'course', 'generated_at', 'group', 'activity_id', 'activity', 'indicator', 'value', 'report_url']);
        foreach ($data['evidencecards'] as $card) {
            $reporturl = $card['link']['url'] ?? '';
            if (str_starts_with($reporturl, '#')) {
                $reporturl = $data['evidenceexport'] . $reporturl;
            }
            foreach ($card['metrics'] as $metric) {
                $writer->add_data(array_map([activity_log::class, 'csv_cell'], [...$base, $card['title'], '', '', $metric['label'],
                    $metric['value'], $reporturl]));
            }
        }
        foreach ($data['activities'] as $activity) {
            $activitybase = [...$base, get_string('learningactivities', 'local_deptdashboard'), (string) $activity['id'], $activity['name']];
            if ($activity['assessmentlabel'] !== '') {
                $writer->add_data(array_map([activity_log::class, 'csv_cell'], [...$activitybase, $activity['assessmentlabel'],
                    $activity['assessment'], $activity['links'][1]['url']]));
            }
            if ($activity['tracked']) {
                $writer->add_data(array_map([activity_log::class, 'csv_cell'], [...$activitybase,
                    get_string('learningcompletion', 'local_deptdashboard'), $activity['completed'],
                    $sources['completion']['url'] ?? '']));
            }
        }
        $writer->download_file();
        exit;
    }
}

echo $OUTPUT->header();
echo html_writer::link(new moodle_url('/local/deptdashboard/tt83.php', ['courseid' => $courseid]),
    'Rà soát TT83 và lưu hồ sơ minh chứng', ['class' => 'btn btn-outline-primary mb-3']);
echo $OUTPUT->render_from_template('local_deptdashboard/learning_records', $data);
echo $OUTPUT->footer();
