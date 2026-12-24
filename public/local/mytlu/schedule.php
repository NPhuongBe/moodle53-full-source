<?php
require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_login();
require_capability('moodle/site:config', context_system::instance());
admin_externalpage_setup('local_mytlu_schedule');
$PAGE->set_cacheable(false);
$url = new moodle_url('/local/mytlu/schedule.php');
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    $action = required_param('action', PARAM_ALPHA);
    try {
        if ($action === 'save') {
            $semester = required_param('semester', PARAM_RAW_TRIMMED);
            $category = required_param('categoryid', PARAM_INT);
            $scope = required_param('scope', PARAM_ALPHA);
            $days = required_param('retention', PARAM_INT);
            $enabled = optional_param('enabled', 0, PARAM_BOOL);
            $clear = optional_param('cleartoken', 0, PARAM_BOOL);
            $token = trim((string)($_POST['newtoken'] ?? ''));
            unset($_POST['newtoken'], $_REQUEST['newtoken']);
            if (!preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $semester) ||
                    !in_array($scope, ['linked', 'matched'], true) || $days < 1 || $days > 3650 ||
                    !$DB->record_exists('course_categories', ['id' => $category]) || ($clear && $token !== '')) {
                throw new moodle_exception('invalidinput', 'local_mytlu');
            }
            if ($token !== '') {
                new \local_mytlu\api_client($token);
            }
            if ($enabled && ($clear || ($token === '' && !\local_mytlu\credentials::available()))) {
                throw new moodle_exception('schedulednotoken', 'local_mytlu');
            }
            $transaction = $DB->start_delegated_transaction();
            try {
                if ($clear) {
                    \local_mytlu\credentials::clear();
                } else if ($token !== '') {
                    \local_mytlu\credentials::save($token);
                }
                foreach (['syncsemester' => $semester, 'synccategory' => $category, 'syncscope' => $scope,
                        'logretention' => $days, 'syncenabled' => (int)$enabled] as $key => $value) {
                    set_config($key, $value, 'local_mytlu');
                }
                $task = \core\task\manager::get_scheduled_task('\local_mytlu\task\sync_enrolments');
                if ($task) {
                    $enabled ? $task->enable() : $task->disable();
                }
                $transaction->allow_commit();
            } catch (Throwable $e) {
                $transaction->rollback($e);
            } finally {
                unset($token);
            }
            redirect($url, 'Đã lưu cấu hình đồng bộ.');
        } else if ($action === 'preview' || $action === 'syncnow') {
            $id = \local_mytlu\periodic_sync::queue($action === 'syncnow');
            redirect(new moodle_url('/local/mytlu/logs.php', ['runid' => $id]),
                'Đã xếp lượt xử lý. Bộ chạy local kiểm tra hàng đợi mỗi 5 phút.');
        } else {
            throw new moodle_exception('invalidinput', 'local_mytlu');
        }
    } catch (moodle_exception $e) {
        $error = $e->module === 'local_mytlu' ? $e->getMessage() : get_string('unexpectederror', 'local_mytlu');
    } catch (Throwable $e) {
        $error = get_string('unexpectederror', 'local_mytlu');
    } finally {
        unset($token);
    }
}

$config = \local_mytlu\periodic_sync::settings();
$enabled = (bool)get_config('local_mytlu', 'syncenabled');
$available = \local_mytlu\credentials::available();
$expiry = (int)get_config('local_mytlu', 'tokenexpiry');
$heartbeat = (int)get_config('local_mytlu', 'lasttick');
$task = \core\task\manager::get_scheduled_task('\local_mytlu\task\sync_enrolments');
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('schedulename', 'local_mytlu'));
echo html_writer::tag('p', html_writer::link(new moodle_url('/local/mytlu/logs.php'), 'Xem nhật ký xử lý') . ' · ' .
    html_writer::link(new moodle_url('/local/mytlu/bulk.php'), 'Đối chiếu và ghi danh hàng loạt') . ' · ' .
    html_writer::link(new moodle_url('/local/mytlu/formula.php'), 'Công thức điểm quá trình'));
echo $OUTPUT->notification('Tác vụ chỉ đọc myTLU và bổ sung ghi danh trong Moodle bằng tài khoản đã có. Không tạo tài khoản hoặc khóa học mới, không hủy ghi danh và không khôi phục ghi danh bị dừng. Mặc định chạy mỗi giờ trên các lớp đã lưu liên kết.', 'info');
if ($error !== '') {
    echo $OUTPUT->notification(s($error), 'error');
}
$table = new html_table();
$table->head = ['Nội dung', 'Trạng thái'];
$table->data = [
    ['Đồng bộ tự động', $enabled ? 'Đang bật' : 'Đang tắt'],
    ['Token phía máy chủ', $available ? 'Đã lưu mã hóa, không hiển thị lại' : 'Chưa có'],
    ['Thời hạn ghi trong token', $expiry ? userdate($expiry) : 'Chưa xác định'],
    ['Bộ chạy local kiểm tra lần cuối', $heartbeat ? userdate($heartbeat) : 'Chưa nhận tín hiệu'],
    ['Lần định kỳ tiếp theo', $enabled && $task && !$task->get_disabled() ? userdate($task->get_next_run_time()) : 'Chưa bật'],
];
echo html_writer::table($table);
if ($expiry && $expiry <= time()) {
    echo $OUTPUT->notification('Token đã đến thời hạn ghi trong JWT. Hãy cập nhật token để tiếp tục. Gateway sẽ xác thực khi gọi API.', 'warning');
}
echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'autocomplete' => 'off']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'save']);
$field = static function(string $name, string $label, array $attributes): void {
    echo html_writer::start_div('mb-3');
    echo html_writer::tag('label', s($label), ['for' => 'mytlu-' . $name, 'class' => 'form-label']);
    echo html_writer::empty_tag('input', $attributes + ['name' => $name, 'id' => 'mytlu-' . $name, 'class' => 'form-control']);
    echo html_writer::end_div();
};
$field('semester', 'Mã học kỳ', ['type' => 'text', 'value' => $config['semester'], 'required' => true, 'maxlength' => 64]);
echo html_writer::tag('label', 'Danh mục Moodle của học kỳ', ['for' => 'mytlu-categoryid', 'class' => 'form-label']);
echo html_writer::select(\core_course_category::make_categories_list(), 'categoryid', $config['categoryid'], false,
    ['id' => 'mytlu-categoryid', 'class' => 'form-select mb-3']);
echo html_writer::tag('label', 'Phạm vi đồng bộ', ['for' => 'mytlu-scope', 'class' => 'form-label']);
echo html_writer::select(['linked' => 'Chỉ các lớp đã lưu liên kết với Moodle',
    'matched' => 'Tất cả lớp đối chiếu được duy nhất trong danh mục'], 'scope', $config['scope'], false,
    ['id' => 'mytlu-scope', 'class' => 'form-select mb-3']);
$field('newtoken', 'Cập nhật access token (để trống để giữ token đã lưu)', [
    'type' => 'password', 'value' => '', 'autocomplete' => 'new-password', 'maxlength' => 32768,
]);
$field('retention', 'Giữ nhật ký trong bao nhiêu ngày', [
    'type' => 'number', 'value' => $config['retention'], 'min' => 1, 'max' => 3650, 'required' => true,
]);
foreach (['enabled' => ['Bật đồng bộ định kỳ', $enabled], 'cleartoken' => ['Xóa token đã lưu (cần tắt định kỳ)', false]] as $name => [$label, $checked]) {
    $attrs = ['type' => 'checkbox', 'id' => 'mytlu-' . $name, 'name' => $name, 'value' => 1, 'class' => 'form-check-input'];
    if ($checked) {
        $attrs['checked'] = 'checked';
    }
    echo html_writer::start_div('form-check mb-3');
    echo html_writer::empty_tag('input', $attrs);
    echo html_writer::tag('label', $label, ['for' => 'mytlu-' . $name, 'class' => 'form-check-label']);
    echo html_writer::end_div();
}
echo html_writer::tag('button', 'Lưu cấu hình', ['type' => 'submit', 'class' => 'btn btn-primary']);
echo html_writer::end_tag('form');
echo html_writer::tag('p', html_writer::link(new moodle_url('/admin/tool/task/scheduledtasks.php'),
    'Chỉnh lịch trong Tác vụ theo lịch của Moodle'), ['class' => 'mt-3']);
echo $OUTPUT->heading('Chạy theo cấu hình đã lưu', 3);
echo html_writer::tag('p', 'Các nút dưới xếp lượt vào hàng đợi. Không cần giữ trình duyệt mở. Nhật ký lưu tổng số và lý do theo từng lớp, không lưu token, email hoặc hồ sơ sinh viên.');
foreach (['preview' => 'Xếp lượt xem trước, chưa ghi danh', 'syncnow' => 'Xếp lượt đồng bộ ngay, chỉ tài khoản đã có'] as $action => $label) {
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'd-inline-block me-2']);
    foreach (['sesskey' => sesskey(), 'action' => $action] as $name => $value) {
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
    }
    $attrs = ['type' => 'submit', 'class' => 'btn btn-outline-primary mb-2'];
    if (!$available) {
        $attrs['disabled'] = 'disabled';
    }
    echo html_writer::tag('button', $label, $attrs);
    echo html_writer::end_tag('form');
}
echo html_writer::div('Bộ chạy local cần máy đang bật, SQL Server hoạt động và phiên Windows đã đăng nhập. Bộ chạy chỉ thực thi tác vụ myTLU, không chạy các tác vụ Moodle khác.', 'form-text');
echo $OUTPUT->footer();
