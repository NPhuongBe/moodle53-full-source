<?php
// Administrator-only bulk management of direct department-head assignments.
require('../../../config.php');
require_login();
if (!is_siteadmin()) {
    throw new moodle_exception('nopermissions', 'error', '', 'manage department-head assignments');
}
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/deptdashboard/manageheads.php'));
$PAGE->set_pagelayout('admin');
$PAGE->set_title('Quản lý quyền Head of Department');
$PAGE->set_heading('Quản lý quyền Head of Department');
$PAGE->requires->js(new moodle_url('/local/deptdashboard/heads.js'));

$role = $DB->get_record('role', ['shortname' => 'deptdashboardhead'], '*', MUST_EXIST);
$categories = $DB->get_records('course_categories', null, 'sortorder ASC', 'id, name, parent, path');
$years = $semesters = $departments = $cohorts = $targets = [];
$normalise = static function(string $name): string {
    return preg_replace('/\\s+/u', ' ', \core_text::strtolower(trim($name)));
};
foreach ($categories as $cat) {
    $parent = $categories[$cat->parent] ?? null;
    if (!$parent || !preg_match('/^(?:kh[oó]a\\s*|k)(\\d{2,4})$/iu', trim($parent->name), $match)) {
        continue;
    }
    $year = $semester = null;
    foreach (array_filter(explode('/', $parent->path)) as $ancestorid) {
        $ancestor = $categories[(int)$ancestorid] ?? null;
        if (!$ancestor) {
            continue;
        }
        if (preg_match('/^n[aă]m\\s*h[oọ]c\\b/iu', trim($ancestor->name))) {
            $year = $ancestor;
        }
        if (preg_match('/^h[oọ]c\\s*k[yỳ]\\b/iu', trim($ancestor->name))) {
            $semester = $ancestor;
        }
    }
    if (!$year || !$semester) {
        continue;
    }
    $key = hash('sha256', $normalise($cat->name));
    $cohort = 'k' . $match[1];
    $years[$year->id] = $year->name;
    $semesters[$semester->id] = ['name' => $semester->name, 'year' => (int)$year->id];
    $departments[$key] = $cat->name;
    $cohorts[$cohort] = $parent->name;
    $targets[$year->id][$semester->id][$key][$cohort][] = (int)$cat->id;
}
asort($years, SORT_NATURAL);
asort($departments, SORT_NATURAL);
ksort($cohorts, SORT_NATURAL);
$q = trim(optional_param('q', '', PARAM_TEXT));
$action = optional_param('action', '', PARAM_ALPHA);
$userid = optional_param('userid', 0, PARAM_INT);
$yearid = optional_param('yearid', 0, PARAM_INT);
$semesterid = optional_param('semesterid', 0, PARAM_INT);
$department = optional_param('department', '', PARAM_ALPHANUM);
$selected = array_values(array_unique(optional_param_array('cohorts', [], PARAM_ALPHANUM)));
$operation = optional_param('operation', 'assign', PARAM_ALPHA);
$plan = [];
$error = '';
$user = null;
if ($action !== '') {
    require_sesskey();
    if (!in_array($action, ['preview', 'apply'], true) || !in_array($operation, ['assign', 'remove'], true)) {
        throw new moodle_exception('invalidparameter');
    }
    $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0, 'suspended' => 0], '*', MUST_EXIST);
    if (isguestuser($user)) {
        throw new moodle_exception('invaliduser');
    }
    if (!isset($years[$yearid], $semesters[$semesterid], $departments[$department]) ||
            $semesters[$semesterid]['year'] !== $yearid || !$selected) {
        $error = 'Vui lòng chọn năm học, học kỳ, bộ môn và ít nhất một khóa hợp lệ.';
    } else {
        foreach ($selected as $cohort) {
            $ids = $targets[$yearid][$semesterid][$department][$cohort] ?? [];
            if (count($ids) !== 1) {
                $error = 'Có khóa thiếu danh mục hoặc có nhiều danh mục trùng tên. Hãy kiểm tra cấu trúc trước khi gán.';
                break;
            }
            $categoryid = $ids[0];
            $ctx = context_coursecat::instance($categoryid);
            $existing = $DB->get_records('role_assignments',
                ['roleid' => $role->id, 'userid' => $userid, 'contextid' => $ctx->id]);
            $manual = false;
            foreach ($existing as $assignment) {
                if ($assignment->component === '' && (int)$assignment->itemid === 0) {
                    $manual = true;
                }
            }
            $plan[] = ['categoryid' => $categoryid, 'contextid' => $ctx->id, 'cohort' => $cohort,
                'manual' => $manual, 'any' => (bool)$existing];
        }
    }
}
echo $OUTPUT->header();
echo $OUTPUT->heading('Quản lý quyền Head of Department');
if ($error) {
    echo $OUTPUT->notification($error, 'error');
}
if ($action === 'apply' && !$error) {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !optional_param('confirm', 0, PARAM_BOOL)) {
        throw new moodle_exception('invalidparameter');
    }
    $changed = $skipped = 0;
    $transaction = $DB->start_delegated_transaction();
    foreach ($plan as $item) {
        if ($operation === 'assign' && !$item['any']) {
            role_assign($role->id, $userid, $item['contextid']);
            $changed++;
        } else if ($operation === 'remove' && $item['manual']) {
            role_unassign($role->id, $userid, $item['contextid'], '', 0);
            $changed++;
        } else {
            $skipped++;
        }
    }
    $transaction->allow_commit();
    echo $OUTPUT->notification("Đã cập nhật {$changed} danh mục, bỏ qua {$skipped} danh mục.", 'success');
    echo $OUTPUT->single_button(new moodle_url('/local/deptdashboard/manageheads.php'), 'Quay lại');
    echo $OUTPUT->footer();
    exit;
}
if ($action === 'preview' && !$error) {
    echo $OUTPUT->heading('Xem trước thay đổi', 3);
    echo html_writer::tag('p', s(fullname($user) . ' — ' . $user->email . ' | ' . $departments[$department] .
        ' | ' . $years[$yearid] . ' | ' . $semesters[$semesterid]['name']));
    $table = new html_table();
    $table->head = ['Danh mục', 'Trạng thái', 'Thao tác dự kiến'];
    foreach ($plan as $item) {
        $status = $item['manual'] ? 'Đã gán trực tiếp' : ($item['any'] ? 'Được gán bởi thành phần khác' : 'Chưa gán');
        $change = $operation === 'assign' ? ($item['any'] ? 'Bỏ qua' : 'Gán quyền') :
            ($item['manual'] ? 'Gỡ quyền trực tiếp' : 'Bỏ qua');
        $table->data[] = [s($cohorts[$item['cohort']] . ' / ' . $departments[$department] .
            ' (ID ' . $item['categoryid'] . ')'), $status, $change];
    }
    echo html_writer::table($table);
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => (new moodle_url('/local/deptdashboard/manageheads.php'))->out(false)]);
    foreach (['sesskey' => sesskey(), 'action' => 'apply', 'userid' => $userid, 'yearid' => $yearid,
            'semesterid' => $semesterid, 'department' => $department, 'operation' => $operation] as $name => $value) {
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
    }
    foreach ($selected as $cohort) {
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'cohorts[]', 'value' => $cohort]);
    }
    echo html_writer::tag('label', html_writer::empty_tag('input', ['type' => 'checkbox', 'name' => 'confirm',
        'value' => 1, 'required' => 'required']) . ' Tôi đã kiểm tra phạm vi và xác nhận thay đổi.');
    echo html_writer::empty_tag('input', ['type' => 'submit', 'value' => 'Xác nhận', 'class' => 'btn btn-primary ms-2']);
    echo html_writer::end_tag('form');
    echo $OUTPUT->single_button(new moodle_url('/local/deptdashboard/manageheads.php'), 'Chọn lại', 'get');
    echo $OUTPUT->footer();
    exit;
}
$url = new moodle_url('/local/deptdashboard/manageheads.php');
echo html_writer::start_tag('form', ['method' => 'get', 'action' => $url->out(false), 'class' => 'mb-3']);
echo html_writer::tag('label', 'Tìm tài khoản theo tên, email hoặc tên đăng nhập', ['for' => 'headq']);
echo html_writer::empty_tag('input', ['id' => 'headq', 'name' => 'q', 'value' => $q, 'class' => 'form-control']);
echo html_writer::empty_tag('input', ['type' => 'submit', 'value' => 'Tìm tài khoản', 'class' => 'btn btn-secondary mt-2']);
echo html_writer::end_tag('form');
$users = [];
if (core_text::strlen($q) >= 2) {
    $like = '%' . $DB->sql_like_escape($q) . '%';
    $fullname = $DB->sql_fullname('u.firstname', 'u.lastname');
    $sql = "SELECT u.id, u.firstname, u.lastname, u.email, u.username, u.middlename,
                   u.firstnamephonetic, u.lastnamephonetic, u.alternatename
              FROM {user} u
             WHERE u.deleted = 0 AND u.suspended = 0 AND u.id > 1
               AND (" . $DB->sql_like('u.email', ':email', false) . " OR " .
        $DB->sql_like('u.username', ':username', false) . " OR " .
        $DB->sql_like($fullname, ':fullname', false) . ")
          ORDER BY u.lastname, u.firstname";
    $users = $DB->get_records_sql($sql, ['email' => $like, 'username' => $like, 'fullname' => $like], 0, 30);
    if (!$users) {
        echo $OUTPUT->notification('Không tìm thấy tài khoản phù hợp.', 'info');
    }
    if (count($users) === 30) {
        echo $OUTPUT->notification('Hiển thị tối đa 30 tài khoản. Hãy nhập email cụ thể hơn.', 'info');
    }
}
echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
foreach (['sesskey' => sesskey(), 'action' => 'preview', 'q' => $q] as $name => $value) {
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
}
$useroptions = [0 => 'Chọn tài khoản đã tìm'];
foreach ($users as $u) {
    $useroptions[$u->id] = fullname($u) . ' — ' . $u->email . ' (' . $u->username . ')';
}
$semoptions = [0 => 'Chọn học kỳ'];
foreach ($semesters as $id => $sem) {
    $semoptions[$id] = $years[$sem['year']] . ' / ' . $sem['name'];
}
$fields = [
    ['userid', 'Tài khoản', $useroptions, $userid],
    ['yearid', 'Năm học', [0 => 'Chọn năm học'] + $years, $yearid],
    ['semesterid', 'Học kỳ (kèm năm học)', $semoptions, $semesterid],
    ['department', 'Bộ môn', ['' => 'Chọn bộ môn'] + $departments, $department],
    ['operation', 'Thao tác', ['assign' => 'Gán quyền', 'remove' => 'Gỡ quyền'], $operation],
];
foreach ($fields as [$name, $label, $options, $value]) {
    echo html_writer::tag('label', $label, ['for' => 'head_' . $name]);
    echo html_writer::select($options, $name, $value, false, ['id' => 'head_' . $name, 'class' => 'form-select mb-3']);
}
echo html_writer::tag('p', 'Chọn các khóa cần áp dụng trong năm học và học kỳ đã chọn.');
echo html_writer::tag('button', 'Chọn tất cả khóa phù hợp', ['type' => 'button', 'id' => 'head_selectall',
    'class' => 'btn btn-secondary mb-2']);
foreach ($cohorts as $key => $name) {
    $checkbox = html_writer::empty_tag('input', ['type' => 'checkbox', 'name' => 'cohorts[]',
        'value' => $key, 'checked' => in_array($key, $selected, true) ? 'checked' : null]);
    echo html_writer::tag('label', $checkbox . ' ' . s($name), ['class' => 'me-3', 'data-cohort' => $key]);
}
$availability = [];
foreach ($targets as $y => $sems) {
    foreach ($sems as $sem => $deps) {
        foreach ($deps as $dep => $ks) {
            foreach ($ks as $k => $ids) {
                if (count($ids) === 1) {
                    $availability[$y][$sem][$dep][] = $k;
                }
            }
        }
    }
}
echo html_writer::tag('script', json_encode(['semesters' => $semesters, 'targets' => $availability],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ['type' => 'application/json', 'id' => 'head_catalog']);
echo html_writer::empty_tag('input', ['type' => 'submit', 'value' => 'Xem trước', 'class' => 'btn btn-primary d-block mt-3']);
echo html_writer::end_tag('form');
echo $OUTPUT->footer();
