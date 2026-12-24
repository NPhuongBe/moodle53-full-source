<?php
require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_login();
require_capability('moodle/site:config', context_system::instance());
admin_externalpage_setup('local_mytlu_logs');
$PAGE->set_cacheable(false);
$runid = optional_param('runid', 0, PARAM_INT);
$page = max(0, optional_param('page', 0, PARAM_INT));
$courseid = max(0, optional_param('courseid', 0, PARAM_INT));
$status = optional_param('status', '', PARAM_ALPHA);
if (!in_array($status, ['', 'queued', 'running', 'success', 'partial', 'failed', 'interrupted'], true)) {
    $status = '';
}
$labels = ['queued' => 'Đang chờ', 'running' => 'Đang chạy', 'success' => 'Hoàn tất',
    'partial' => 'Có mục chưa xử lý', 'failed' => 'Lỗi', 'interrupted' => 'Bị gián đoạn'];
$reasonlabel = static function(string $code): string {
    if ($code === 'creationdisabled') {
        return 'Chưa có tài khoản tương ứng; không tạo tài khoản mới';
    }
    if (preg_match('/\Ahttperror_(\d{3})\z/', $code, $match)) {
        return 'Gateway trả HTTP ' . $match[1];
    }
    if (preg_match('/\Anetworkerror_(\d+)\z/', $code, $match)) {
        return 'Kết nối HTTPS lỗi cURL ' . $match[1];
    }
    if ($code === '') {
        return '';
    }
    $manager = get_string_manager();
    if ($manager->string_exists('reason_' . $code, 'local_mytlu')) {
        return get_string('reason_' . $code, 'local_mytlu');
    }
    return $manager->string_exists($code, 'local_mytlu') ? get_string($code, 'local_mytlu') : 'Mã xử lý ' . s($code);
};
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('logsname', 'local_mytlu'));
echo html_writer::tag('p', html_writer::link(new moodle_url('/local/mytlu/schedule.php'), 'Cấu hình và lịch đồng bộ') . ' · ' .
    html_writer::link(new moodle_url('/local/mytlu/logs.php'), 'Tất cả lượt xử lý'));
if ($runid) {
    $run = $DB->get_record('local_mytlu_run', ['id' => $runid], '*', MUST_EXIST);
    echo $OUTPUT->heading('Lượt #' . $runid . ' — ' . ($run->mode === 'preview' ? 'Xem trước' : 'Đồng bộ'), 3);
    echo html_writer::tag('p', 'Trạng thái ' . ($labels[$run->status] ?? s($run->status)) .
        ' · Học kỳ ' . s($run->semester) . ' · Đã xử lý ' . $run->processed . '/' . $run->classcount . ' lớp');
    if ($run->errorcode !== '') {
        echo $OUTPUT->notification(s($reasonlabel($run->errorcode)), 'warning');
    }
    if ($run->status === 'queued') {
        echo $OUTPUT->notification('Bộ chạy local kiểm tra hàng đợi mỗi 5 phút. Tải lại trang để xem trạng thái mới.', 'info');
    }
    $total = $DB->count_records('local_mytlu_entry', ['runid' => $runid]);
    $entries = $DB->get_records_sql('SELECT e.*,c.fullname AS coursename FROM {local_mytlu_entry} e
        LEFT JOIN {course} c ON c.id=e.courseid WHERE e.runid=:rid ORDER BY e.id ASC', ['rid' => $runid], $page * 50, 50);
    $table = new html_table();
    $table->head = ['Khóa học Moodle', 'Trạng thái', $run->mode === 'preview' ? 'Dự kiến ghi danh' : 'Ghi danh mới',
        'Đã có', 'Tài khoản mới / dự kiến', 'Chưa xử lý', 'Lý do'];
    foreach ($entries as $entry) {
        $reasons = json_decode($entry->reasons ?: '{}', true) ?: [];
        $lines = [];
        foreach ($reasons as $reason => $count) {
            $lines[] = s($reasonlabel($reason)) . ' (' . (int)$count . ')';
        }
        if ($entry->errorcode !== '') {
            $lines[] = s($reasonlabel($entry->errorcode));
        }
        $course = $entry->coursename ? html_writer::link(new moodle_url('/user/index.php', ['id' => $entry->courseid]),
            s($entry->coursename) . ' / ID ' . $entry->courseid) : 'ID ' . $entry->courseid;
        $table->data[] = [$course, $entry->status === 'error' ? 'Lỗi' : ($labels[$entry->status] ?? s($entry->status)), (int)$entry->enrolled,
            (int)$entry->already, (int)$entry->createdusers, (int)$entry->skipped, implode('<br>', $lines)];
    }
    echo html_writer::table($table);
    echo $OUTPUT->paging_bar($total, $page, 50, new moodle_url('/local/mytlu/logs.php', ['runid' => $runid]));
} else {
    echo html_writer::start_tag('form', ['method' => 'get', 'class' => 'mb-3']);
    echo html_writer::select(['' => 'Tất cả trạng thái'] + $labels, 'status', $status, false, ['aria-label' => 'Trạng thái']);
    echo html_writer::empty_tag('input', ['type' => 'number', 'name' => 'courseid', 'value' => $courseid ?: '',
        'placeholder' => 'ID khóa học', 'aria-label' => 'ID khóa học', 'min' => 1]);
    echo html_writer::tag('button', 'Lọc nhật ký', ['type' => 'submit', 'class' => 'btn btn-outline-primary']);
    echo html_writer::end_tag('form');
    $where = []; $params = [];
    if ($status !== '') {
        $where[] = 'r.status=:status'; $params['status'] = $status;
    }
    if ($courseid) {
        $where[] = 'EXISTS (SELECT 1 FROM {local_mytlu_entry} e WHERE e.runid=r.id AND e.courseid=:cid)';
        $params['cid'] = $courseid;
    }
    $filter = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $total = $DB->count_records_sql('SELECT COUNT(r.id) FROM {local_mytlu_run} r' . $filter, $params);
    $runs = $DB->get_records_sql('SELECT r.* FROM {local_mytlu_run} r' . $filter . ' ORDER BY r.id DESC', $params, $page * 25, 25);
    $table = new html_table();
    $table->head = ['Lượt / thời gian', 'Nguồn', 'Chế độ', 'Trạng thái', 'Lớp đã xử lý', 'Ghi danh / dự kiến', 'Đã có', 'Tài khoản mới / dự kiến', 'Chưa xử lý', 'Lỗi'];
    foreach ($runs as $run) {
        $table->data[] = [html_writer::link(new moodle_url('/local/mytlu/logs.php', ['runid' => $run->id]),
            '#' . $run->id . ' · ' . userdate($run->timestarted)),
            $run->origin === 'scheduled' ? 'Định kỳ' : ($run->origin === 'interface' ? 'Giao diện từng lớp' : 'Chạy theo yêu cầu'),
            $run->mode === 'preview' ? 'Xem trước' : 'Đồng bộ', $labels[$run->status] ?? s($run->status),
            $run->processed . '/' . $run->classcount, (int)$run->enrolled, (int)$run->already, (int)$run->createdusers,
            (int)$run->skipped, (int)$run->errors];
    }
    echo html_writer::table($table);
    if (!$runs) {
        echo $OUTPUT->notification('Chưa có lượt xử lý phù hợp.', 'info');
    }
    echo $OUTPUT->paging_bar($total, $page, 25, new moodle_url('/local/mytlu/logs.php', ['status' => $status, 'courseid' => $courseid]));
}
echo html_writer::div('Nhật ký lưu số lượng và lý do theo từng lớp, không lưu hồ sơ hay mã sinh viên. Thời gian giữ nhật ký được cấu hình tại trang đồng bộ định kỳ.', 'form-text');
echo $OUTPUT->footer();
