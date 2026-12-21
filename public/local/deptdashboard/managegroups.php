<?php
// Manage dashboard-only faculty and department scopes.
require('../../../config.php');

use local_deptdashboard\local\group_scope;

require_login();
if (!is_siteadmin()) {
    throw new moodle_exception('nopermissions', 'error', '', 'manage department groups');
}
$url = new moodle_url('/local/deptdashboard/managegroups.php');
$PAGE->set_context(context_system::instance());
$PAGE->set_url($url);
$PAGE->set_pagelayout('admin');
$PAGE->set_title('Quản lý nhóm Khoa – Bộ môn');
$PAGE->set_heading('Quản lý nhóm Khoa – Bộ môn');

$state = group_scope::state();
$known = group_scope::known_departments();
$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        throw new moodle_exception('invalidparameter');
    }
    require_sesskey();
    if ($action === 'mapping') {
        $mapping = optional_param_array('mapping', [], PARAM_ALPHANUMEXT);
        foreach ($known as $key => $name) {
            $value = $mapping[hash('sha256', $key)] ?? '';
            if ($value !== '' && !isset($state['faculties'][$value])) {
                throw new moodle_exception('invalidparameter');
            }
            if ($value === '') {
                unset($state['departments'][$key], $state['heads'][$key]);
            } else {
                $state['departments'][$key] = $value;
            }
        }
        group_scope::save($state, 'mapping');
    } else if ($action === 'grant' || $action === 'revoke') {
        $target = required_param('target', PARAM_RAW_TRIMMED);
        [$type, $key] = array_pad(explode(':', $target, 2), 2, '');
        $valid = ($type === 'head' && isset($known[$key], $state['departments'][$key])) ||
            ($type === 'dean' && isset($state['faculties'][$key]));
        if (!$valid) {
            throw new moodle_exception('invalidparameter');
        }
        $bucket = $type === 'head' ? 'heads' : 'deans';
        if ($action === 'grant') {
            $email = required_param('email', PARAM_EMAIL);
            if (!validate_email($email)) {
                throw new moodle_exception('invalidemail');
            }
            $users = $DB->get_records_select('user',
                'deleted = 0 AND suspended = 0 AND ' . $DB->sql_equal('email', ':email', false),
                ['email' => $email], 'id ASC', 'id, firstname, lastname, username, email', 0, 2);
            if (count($users) !== 1) {
                throw new moodle_exception('invaliduser');
            }
            $user = reset($users);
            if (isguestuser($user)) {
                throw new moodle_exception('invaliduser');
            }
            $ids = array_map('intval', (array)($state[$bucket][$key] ?? []));
            $ids[] = (int)$user->id;
            $state[$bucket][$key] = array_values(array_unique($ids));
        } else {
            $userid = required_param('userid', PARAM_INT);
            $state[$bucket][$key] = array_values(array_filter(
                array_map('intval', (array)($state[$bucket][$key] ?? [])),
                static fn(int $id): bool => $id !== $userid));
        }
        group_scope::save($state, $action);
    } else {
        throw new moodle_exception('invalidparameter');
    }
    redirect($url, 'Đã lưu thay đổi nhóm quản lý.', null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading('Quản lý nhóm Khoa – Bộ môn');
echo $OUTPUT->notification('Phạm vi nhóm áp dụng cho báo cáo bộ môn ở mọi khóa có cùng tên bộ môn. ' .
    'Quyền gán trực tiếp theo danh mục Moodle trước đây vẫn có hiệu lực. ' .
    'Gỡ nhóm khoa sẽ gỡ cả quyền trưởng bộ môn của nhóm đó trong plugin.', 'info');
echo $OUTPUT->heading('1. Bộ môn thuộc khoa', 3);
$formstart = static function(string $action) use ($url): string {
    return html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]) .
        html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]) .
        html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => $action]);
};
echo $formstart('mapping');
$options = ['' => 'Chưa phân khoa'] + $state['faculties'];
$table = new html_table();
$table->head = ['Bộ môn trên Moodle', 'Khoa'];
foreach ($known as $key => $name) {
    $table->data[] = [s($name), html_writer::select($options, 'mapping[' . hash('sha256', $key) . ']',
        $state['departments'][$key] ?? '', false, ['aria-label' => 'Khoa của ' . $name])];
}
echo html_writer::table($table);
echo html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary', 'value' => 'Lưu phân nhóm']);
echo html_writer::end_tag('form');

echo $OUTPUT->heading('2. Gán phạm vi quản lý', 3);
$targets = [];
foreach ($state['faculties'] as $key => $name) {
    $targets['dean:' . $key] = 'Dean — ' . $name;
}
foreach ($known as $key => $name) {
    if (isset($state['departments'][$key], $state['faculties'][$state['departments'][$key]])) {
        $targets['head:' . $key] = 'Head of Department — ' . $name;
    }
}
echo $formstart('grant');
echo html_writer::tag('label', 'Phạm vi', ['for' => 'group_target']);
echo html_writer::select($targets, 'target', '', ['' => 'Chọn phạm vi'], ['id' => 'group_target', 'class' => 'form-select']);
echo html_writer::tag('label', 'Email tài khoản Moodle', ['for' => 'group_email']);
echo html_writer::empty_tag('input', ['type' => 'email', 'name' => 'email', 'id' => 'group_email',
    'required' => 'required', 'class' => 'form-control']);
echo html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary mt-2', 'value' => 'Gán phạm vi']);
echo html_writer::end_tag('form');

echo $OUTPUT->heading('3. Phạm vi đã gán trong plugin', 3);
$table = new html_table();
$table->head = ['Phạm vi', 'Tài khoản', 'Thao tác'];
foreach (['head' => 'heads', 'dean' => 'deans'] as $type => $bucket) {
    foreach ($state[$bucket] as $key => $ids) {
        $label = $type === 'head' ? ($known[$key] ?? '') : ($state['faculties'][$key] ?? '');
        if ($label === '') {
            continue;
        }
        foreach ((array)$ids as $id) {
            $user = $DB->get_record('user', ['id' => (int)$id], '*', IGNORE_MISSING);
            $remove = $formstart('revoke');
            foreach (['target' => $type . ':' . $key, 'userid' => (int)$id] as $field => $value) {
                $remove .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $field, 'value' => $value]);
            }
            $remove .= html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-secondary',
                'value' => 'Gỡ phạm vi']);
            $remove .= html_writer::end_tag('form');
            $table->data[] = [s(($type === 'head' ? 'Head of Department — ' : 'Dean — ') . $label),
                $user ? s(fullname($user) . ' (' . $user->email . ')') : 'Tài khoản không còn tồn tại', $remove];
        }
    }
}
echo $table->data ? html_writer::table($table) : $OUTPUT->notification('Chưa gán phạm vi nhóm cho tài khoản nào.', 'info');
echo $OUTPUT->footer();
