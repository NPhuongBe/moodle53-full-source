<?php
// Manage dashboard-only faculty and department scopes.
require_once(__DIR__ . '/../../config.php');

use local_deptdashboard\local\group_scope;

require_login();
if (!is_siteadmin()) {
    throw new moodle_exception('nopermissions', 'error', '', 'manage department groups');
}
$url = new moodle_url('/local/deptdashboard/managegroups.php');
$PAGE->set_context(context_system::instance());
$PAGE->set_url($url);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('managegroups', 'local_deptdashboard'));
$PAGE->set_heading(get_string('managegroups', 'local_deptdashboard'));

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
    redirect($url, get_string('groupssaved', 'local_deptdashboard'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('managegroups', 'local_deptdashboard'));
echo $OUTPUT->notification(get_string('groupinfo', 'local_deptdashboard'), 'info');
echo $OUTPUT->heading(get_string('departmentsoffaculty', 'local_deptdashboard'), 3);
$formstart = static function(string $action) use ($url): string {
    return html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]) .
        html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]) .
        html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => $action]);
};
echo $formstart('mapping');
$options = ['' => get_string('unassignedfaculty', 'local_deptdashboard')] + array_map([\local_deptdashboard\local\group_scope::class, 'display_name'], $state['faculties']);
$table = new html_table();
$table->head = [get_string('moodledepartment', 'local_deptdashboard'), get_string('faculty', 'local_deptdashboard')];
foreach ($known as $key => $name) {
    $table->data[] = [\local_deptdashboard\local\group_scope::display_name($name), html_writer::select($options, 'mapping[' . hash('sha256', $key) . ']',
        $state['departments'][$key] ?? '', false, ['aria-label' => get_string('facultyof', 'local_deptdashboard') . $name])];
}
echo html_writer::table($table);
echo html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary', 'value' => get_string('savegroups', 'local_deptdashboard')]);
echo html_writer::end_tag('form');

echo $OUTPUT->heading(get_string('assignscope', 'local_deptdashboard'), 3);
$targets = [];
foreach ($state['faculties'] as $key => $name) {
    $targets['dean:' . $key] = get_string('deanlabel', 'local_deptdashboard') . ' — ' . \local_deptdashboard\local\group_scope::display_name($name);
}
foreach ($known as $key => $name) {
    if (isset($state['departments'][$key], $state['faculties'][$state['departments'][$key]])) {
        $targets['head:' . $key] = get_string('headlabel', 'local_deptdashboard') . ' — ' . \local_deptdashboard\local\group_scope::display_name($name);
    }
}
echo $formstart('grant');
echo html_writer::tag('label', get_string('scope', 'local_deptdashboard'), ['for' => 'group_target']);
echo html_writer::select($targets, 'target', '', ['' => get_string('choosescope', 'local_deptdashboard')], ['id' => 'group_target', 'class' => 'form-select']);
echo html_writer::tag('label', get_string('moodleemail', 'local_deptdashboard'), ['for' => 'group_email']);
echo html_writer::empty_tag('input', ['type' => 'email', 'name' => 'email', 'id' => 'group_email',
    'required' => 'required', 'class' => 'form-control']);
echo html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary mt-2', 'value' => get_string('grantscope', 'local_deptdashboard')]);
echo html_writer::end_tag('form');

echo $OUTPUT->heading(get_string('assignedscopes', 'local_deptdashboard'), 3);
$table = new html_table();
$table->head = [get_string('scope', 'local_deptdashboard'), get_string('account', 'local_deptdashboard'), get_string('action', 'local_deptdashboard')];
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
                'value' => get_string('revokescope', 'local_deptdashboard')]);
            $remove .= html_writer::end_tag('form');
            $table->data[] = [s(($type === 'head' ? get_string('headlabel', 'local_deptdashboard') . ' — ' : get_string('deanlabel', 'local_deptdashboard') . ' — ') . \local_deptdashboard\local\group_scope::display_name($label)),
                $user ? s(fullname($user) . ' (' . $user->email . ')') : get_string('missingaccount', 'local_deptdashboard'), $remove];
        }
    }
}
echo $table->data ? html_writer::table($table) : $OUTPUT->notification(get_string('noscopes', 'local_deptdashboard'), 'info');
echo $OUTPUT->footer();
