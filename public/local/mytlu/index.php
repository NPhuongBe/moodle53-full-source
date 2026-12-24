<?php
require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

require_login();
require_capability('moodle/site:config', context_system::instance());
admin_externalpage_setup('local_mytlu');
$PAGE->set_cacheable(false);

$component = 'local_mytlu';
$action = optional_param('operation', 'semesters', PARAM_ALPHA);
$semester = optional_param('semester', '1_2026_2027', PARAM_RAW_TRIMMED);
$uuid = optional_param('classuuid', '', PARAM_RAW_TRIMMED);
$page = optional_param('pagenum', 1, PARAM_INT);
$targetcourse = optional_param('targetcourse', 0, PARAM_INT);
$createusers = optional_param('createusers', 0, PARAM_BOOL);
$visible = optional_param('visiblecourse', 0, PARAM_BOOL);
$result = null;
$error = '';
$auditid = 0;
$auditcid = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    // No Moodle form defaults, configuration or session storage for this credential.
    $token = trim((string)($_POST['accesstoken'] ?? ''));
    unset($_POST['accesstoken'], $_REQUEST['accesstoken']);
    try {
        if (!in_array($action, ['semesters', 'classes', 'students', 'syncpreview', 'syncclass'], true) ||
                !preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $semester) || $page < 1 || $page > 100000 ||
                $targetcourse < 0 ||
                (in_array($action, ['students', 'syncpreview', 'syncclass'], true) &&
                    !preg_match('/\A[A-Za-z0-9_-]{1,128}\z/D', $uuid))) {
            throw new moodle_exception('invalidinput', $component);
        }
        $client = new \local_mytlu\api_client($token);
        // API calls are bounded, read-only and never retried automatically.
        \core\session\manager::write_close();
        if (in_array($action, ['syncpreview', 'syncclass'], true)) {
            require_capability('moodle/course:create', context_system::instance());
            if ($createusers) {
                require_capability('moodle/user:create', context_system::instance());
            }
            if ($targetcourse) {
                require_capability('enrol/manual:enrol', context_course::instance($targetcourse));
            }
            $auditcid = $targetcourse;
            $auditid = \local_mytlu\run_log::start('interface', $action === 'syncclass', [
                'semester' => $semester, 'categoryid' => (int)get_config('local_mytlu', 'synccategory'), 'scope' => 'linked',
            ]);
            $DB->set_field('local_mytlu_run', 'classcount', 1, ['id' => $auditid]);
            $payload = $client->students($semester, $uuid, true);
            $synchronizer = new \local_mytlu\synchronizer();
            $result = $action === 'syncpreview' ? $synchronizer->plan($payload, $targetcourse, $createusers) :
                $synchronizer->apply($payload, $targetcourse, $createusers, $visible);
            $auditcid = (int)$result['courseid'];
            if ($action === 'syncpreview') {
                $counts = array_count_values(array_column($result['rows'], 'action'));
                $reasons = [];
                foreach ($result['rows'] as $entry) {
                    if ($entry['action'] === 'skip') {
                        $reasons[$entry['reason']] = ($reasons[$entry['reason']] ?? 0) + 1;
                    }
                }
                $summary = ['enrolled' => ($counts['enrol'] ?? 0) + ($counts['create'] ?? 0),
                    'createdusers' => $counts['create'] ?? 0, 'existing' => $counts['existing'] ?? 0,
                    'skipcount' => $counts['skip'] ?? 0, 'reasons' => $reasons];
            } else {
                $summary = $result;
                $summary['reasons'] = [];
                foreach ($result['skipped'] as $entry) {
                    $summary['reasons'][$entry['reason']] = ($summary['reasons'][$entry['reason']] ?? 0) + 1;
                }
            }
            \local_mytlu\run_log::entry($auditid, $auditcid, $uuid, $summary);
            \local_mytlu\run_log::finish($auditid);
            $auditid = 0;
            unset($payload, $synchronizer);
        } else {
            $result = match ($action) {
                'semesters' => $client->semesters($semester),
                'classes' => $client->classes($semester, $page),
                'students' => $client->students($semester, $uuid),
            };
        }
    } catch (moodle_exception $e) {
        if ($auditid) {
            $code = \local_mytlu\run_log::error($e);
            \local_mytlu\run_log::entry($auditid, $auditcid, $uuid, [], $code);
            \local_mytlu\run_log::finish($auditid, $code);
        }
        $error = $e->module === $component ? $e->getMessage() : get_string('unexpectederror', $component);
    } catch (Throwable $e) {
        if ($auditid) {
            \local_mytlu\run_log::entry($auditid, $auditcid, $uuid, [], 'unexpectederror');
            \local_mytlu\run_log::finish($auditid, 'unexpectederror');
        }
        $error = get_string('unexpectederror', $component);
    } finally {
        unset($token, $client);
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('pluginname', $component));
echo html_writer::tag('p', html_writer::link(new moodle_url('/local/mytlu/schedule.php'), 'Đồng bộ định kỳ') . ' · ' .
    html_writer::link(new moodle_url('/local/mytlu/logs.php'), 'Nhật ký xử lý'));
echo html_writer::tag('p', html_writer::link(new moodle_url('/local/mytlu/bulk.php'),
    get_string('bulkname', $component), ['class' => 'btn btn-outline-primary']));
echo $OUTPUT->notification(get_string('intro', $component), 'info');
echo html_writer::start_tag('form', ['method' => 'post', 'action' => $PAGE->url->out(false), 'autocomplete' => 'off']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
$input = static function(string $name, string $label, array $attributes, string $help = ''): void {
    echo html_writer::start_div('mb-3');
    echo html_writer::tag('label', s($label), ['for' => 'mytlu-' . $name, 'class' => 'form-label']);
    echo html_writer::empty_tag('input', $attributes + [
        'id' => 'mytlu-' . $name, 'name' => $name, 'class' => 'form-control',
    ]);
    if ($help !== '') {
        echo html_writer::div(s($help), 'form-text');
    }
    echo html_writer::end_div();
};
$input('accesstoken', get_string('token', $component), [
    'type' => 'password', 'value' => '', 'required' => true, 'autocomplete' => 'new-password',
    'spellcheck' => 'false', 'maxlength' => 32768,
], get_string('tokenhelp', $component));
$input('semester', get_string('semester', $component), [
    'type' => 'text', 'value' => $semester, 'required' => true, 'maxlength' => 64,
]);
echo html_writer::start_div('mb-3');
echo html_writer::tag('label', get_string('operation', $component), ['for' => 'mytlu-operation', 'class' => 'form-label']);
echo html_writer::select([
    'semesters' => get_string('semesters', $component),
    'classes' => get_string('classes', $component),
    'students' => get_string('students', $component),
    'syncpreview' => get_string('syncpreview', $component),
    'syncclass' => get_string('syncclass', $component),
], 'operation', $action, false, ['id' => 'mytlu-operation', 'class' => 'form-select']);
echo html_writer::end_div();
$input('classuuid', get_string('classuuid', $component), [
    'type' => 'text', 'value' => $uuid, 'maxlength' => 128,
], get_string('classhelp', $component));
$input('pagenum', get_string('page', $component), [
    'type' => 'number', 'value' => $page, 'min' => 1, 'max' => 100000, 'required' => true,
]);
$input('targetcourse', get_string('targetcourse', $component), [
    'type' => 'number', 'value' => $targetcourse, 'min' => 0,
], get_string('targethelp', $component));
foreach (['createusers' => $createusers, 'visiblecourse' => $visible] as $name => $checked) {
    $attributes = ['type' => 'checkbox', 'id' => 'mytlu-' . $name, 'name' => $name, 'value' => 1,
        'class' => 'form-check-input'];
    if ($checked) {
        $attributes['checked'] = 'checked';
    }
    echo html_writer::start_div('form-check mb-3');
    echo html_writer::empty_tag('input', $attributes);
    echo html_writer::tag('label', get_string($name, $component), [
        'for' => 'mytlu-' . $name, 'class' => 'form-check-label',
    ]);
    echo html_writer::end_div();
}
echo html_writer::div(get_string('syncinfo', $component), 'form-text mb-3');
echo html_writer::tag('button', get_string('submit', $component), ['type' => 'submit', 'class' => 'btn btn-primary']);
echo html_writer::end_tag('form');

if ($error !== '') {
    echo $OUTPUT->notification(s($error), 'error');
} else if ($result !== null) {
    echo $OUTPUT->notification(get_string($action === 'syncclass' ? 'syncsuccess' : 'success', $component), 'success');
    $table = new html_table();
    if ($action === 'semesters') {
        $table->head = ['Mã học kỳ', 'Tên học kỳ', 'Học kỳ hiện tại'];
        foreach ($result['items'] as $item) {
            $table->data[] = [s($item['semesterCode'] ?? ''), s($item['semesterName'] ?? ''),
                !empty($item['isCurrent']) ? 'Có' : 'Không'];
        }
        echo $OUTPUT->notification(get_string('currentwarning', $component), 'info');
    } else if ($action === 'classes') {
        $table->head = ['Khóa dtsUuidKey', 'Mã lớp', 'Tên lớp', 'Mã học phần', 'Sĩ số', 'Số mã sinh viên'];
        foreach ($result['items'] as $item) {
            $table->data[] = [s($item['dtsUuidKey'] ?? ''), s($item['courseClassCode'] ?? ''),
                s($item['displayName'] ?? $item['courseClassName'] ?? ''), s($item['subjectCode'] ?? ''),
                (int)($item['numberStudents'] ?? 0), count($item['studentIds'] ?? [])];
        }
    } else if ($action === 'students') {
        echo $OUTPUT->heading(s($result['course']['displayName'] ?? $uuid), 3);
        $table->head = ['Mã sinh viên', 'Họ tên', 'Có email'];
        foreach ($result['students'] as $student) {
            $table->data[] = [s($student['code']), s($student['name']), $student['hasemail'] ? 'Có' : 'Không'];
        }
        echo html_writer::tag('p', get_string('studentcount', $component, (object)[
            'received' => count($result['students']), 'expected' => $result['expected'],
        ]));
        if (count($result['students']) !== $result['expected'] ||
                (int)($result['course']['numberStudents'] ?? 0) !== $result['expected']) {
            echo $OUTPUT->notification(get_string('countwarning', $component), 'warning');
        }
    } else if ($action === 'syncpreview') {
        echo $OUTPUT->heading(get_string('syncpreview', $component), 3);
        echo html_writer::tag('p', get_string($result['courseid'] ? 'reusecourse' : 'newcourse', $component,
            $result['courseid'] ?: $semester));
        $table->head = ['Mã sinh viên', 'Thao tác dự kiến', 'Chi tiết'];
        foreach ($result['rows'] as $row) {
            $table->data[] = [s($row['student']['code']), get_string('action_' . $row['action'], $component),
                get_string('reason_' . $row['reason'], $component)];
        }
        echo $OUTPUT->notification(get_string('previewonly', $component), 'info');
    } else if ($action === 'syncclass') {
        echo html_writer::tag('p', get_string('syncsummary', $component, (object)[
            'createdusers' => $result['createdusers'], 'enrolled' => $result['enrolled'],
            'existing' => $result['existing'], 'skipped' => count($result['skipped']),
        ]));
        echo html_writer::tag('p', html_writer::link(new moodle_url('/course/view.php', ['id' => $result['courseid']]),
            get_string('opencourse', $component)) . ' · ' .
            html_writer::link(new moodle_url('/user/index.php', ['id' => $result['courseid']]),
            get_string('openparticipants', $component)));
        if (!$result['visible']) {
            echo $OUTPUT->notification(get_string('coursehidden', $component), 'info');
        }
        if ($result['createdusers']) {
            echo $OUTPUT->notification(get_string('newlogininfo', $component), 'info');
        }
        $table->head = ['Mã sinh viên chưa xử lý', 'Lý do'];
        foreach ($result['skipped'] as $row) {
            $table->data[] = [s($row['code']), get_string('reason_' . $row['reason'], $component)];
        }
    }
    if (empty($table->data) && $action !== 'syncclass') {
        echo $OUTPUT->notification(get_string('empty', $component), 'info');
    } else if (!empty($table->data)) {
        echo html_writer::table($table);
    }
    if (in_array($action, ['semesters', 'classes'], true)) {
        echo html_writer::tag('p', get_string('pageinfo', $component, (object)[
            'page' => $action === 'classes' ? $page : 1, 'total' => (int)$result['totalItems'],
        ]));
    }
}
echo $OUTPUT->footer();
