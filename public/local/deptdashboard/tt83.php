<?php
// This file is part of Moodle - https://moodle.org/
require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
use local_deptdashboard\local\tt83;

admin_externalpage_setup('local_deptdashboard_tt83');
tt83::require_access();
$PAGE->set_cacheable(false);
$PAGE->requires->css('/local/deptdashboard/tt83.css');
$courseid = optional_param('courseid', 0, PARAM_INT);
$packid = optional_param('packid', 0, PARAM_INT);
$url = new moodle_url('/local/deptdashboard/tt83.php');
$search = core_text::substr(trim(optional_param('search', '', PARAM_TEXT)), 0, 150);
if (data_submitted()) {
    require_sesskey();
    $action = required_param('action', PARAM_ALPHA);
    if ($action === 'freeze') {
        $packid = tt83::freeze($courseid, required_param('title', PARAM_TEXT));
        redirect(new moodle_url($url, ['packid' => $packid]), 'Đã lưu một bản hồ sơ riêng. Các bản trước được giữ nguyên.');
    } else if ($action === 'review') {
        tt83::review($packid, required_param('reviewnote', PARAM_TEXT));
        redirect(new moodle_url($url, ['packid' => $packid]), 'Đã ghi nhận rà soát nội bộ. Đây không phải nghiệm thu chính thức.');
    }
    throw new invalid_parameter_exception('Invalid action');
}
$record = $packid ? tt83::load($packid) : null;
$snapshot = $record ? json_decode($record->payload, true, 512, JSON_THROW_ON_ERROR) : tt83::collect($courseid);
$courseid = $record ? (int)$record->courseid : $courseid;
$download = optional_param('download', '', PARAM_ALPHA);
$envelope = ['evidence' => $snapshot, 'registry' => $record ? [
    'id' => (int)$record->id, 'title' => $record->title, 'author_id' => (int)$record->userid,
    'created_at' => gmdate(DATE_ATOM, $record->timecreated), 'sha256' => $record->digest,
    'status' => $record->reviewedat ? 'internally_reviewed' : 'draft',
    'reviewer_id' => (int)$record->reviewerid, 'reviewed_at' => $record->reviewedat ? gmdate(DATE_ATOM, $record->reviewedat) : null,
    'review_note' => $record->reviewnote,
] : null];
if ($download !== '') {
    require_sesskey();
    if (!in_array($download, ['json','csv'], true)) { throw new invalid_parameter_exception('Invalid export format'); }
    \local_deptdashboard\event\evidence_exported::create(['context' => context_system::instance(),
        'other' => ['packid' => $packid, 'format' => $download]])->trigger();
    if ($download === 'json') {
        send_file(tt83::json($envelope), 'tt83-' . ($packid ?: 'preview') . '.json', 0, 0, true, true, 'application/json');
        exit;
    }
    if ($download === 'csv') {
        require_once($CFG->libdir . '/csvlib.class.php');
        $writer = new csv_export_writer('semicolon', '"', 'text/csv; charset=utf-8', true);
        $writer->set_filename('tt83-' . ($packid ?: 'preview'));
        $writer->add_data(['evidence_id','course_id','generated_at','criterion','title','technical_state','finding','next_action','source_url']);
        foreach ($snapshot['criteria'] as $row) {
            $writer->add_data(array_map([\local_deptdashboard\local\activity_log::class, 'csv_cell'], [
                (string)$packid, (string)$courseid, $snapshot['generated_at'], (string)$row['criterion'],
                $row['title'], $row['state'], $row['finding'], $row['next_action'], $row['url'],
            ]));
        }
        $writer->download_file(); exit;
    }
    throw new invalid_parameter_exception('Invalid export format');
}
$labels = ['configured' => 'Có cấu hình/chức năng', 'attention' => 'Cần rà soát/cấu hình', 'external' => 'Phụ thuộc bên ngoài'];
echo $OUTPUT->header();
echo $OUTPUT->heading('Rà soát và hồ sơ minh chứng TT83');
echo $OUTPUT->notification('Kết quả kiểm tra kỹ thuật trên bản đang chạy, không tự xác nhận 8/8 đạt hay nghiệm thu. Không gọi API, không tạo tài khoản, ghi danh hoặc gửi điểm ở trang này.', 'info');
echo html_writer::link('https://congbao.chinhphu.vn/van-ban/thong-tu-so-83-2026-tt-bgddt-470630.htm',
    'Căn cứ: Thông tư 83/2026/TT-BGDĐT, Tiêu chí 3.4 và Bảng 3D', ['target' => '_blank', 'rel' => 'noopener']);
echo '<form method="get" class="card card-body my-3"><label for="tt83-search">Tìm lớp theo tên hoặc mã (ví dụ: 65ANM)</label>';
echo '<div class="d-flex gap-2 mt-2"><input class="form-control" id="tt83-search" type="search" name="search" maxlength="150" value="' . s($search) . '">';
echo '<button class="btn btn-primary" type="submit">Tìm lớp</button>';
echo html_writer::link($url, 'Toàn hệ thống', ['class' => 'btn btn-outline-secondary text-nowrap']);
echo '</div></form>';
if ($search !== '') {
    $match = '%' . $DB->sql_like_escape($search) . '%';
    $courses = $DB->get_records_select('course', 'id <> :site AND (' . $DB->sql_like('fullname', ':fullname', false) .
        ' OR ' . $DB->sql_like('shortname', ':shortname', false) . ')',
        ['site' => SITEID, 'fullname' => $match, 'shortname' => $match], 'fullname ASC, id ASC', 'id,fullname', 0, 21);
    echo '<ul class="list-group mb-3">';
    foreach (array_slice($courses, 0, 20) as $course) {
        echo html_writer::tag('li', html_writer::link(new moodle_url($url, ['courseid' => $course->id]), s($course->fullname)), ['class' => 'list-group-item']);
    }
    echo '</ul>';
    if (!$courses) { echo $OUTPUT->notification('Không tìm thấy lớp phù hợp.', 'info'); }
    if (count($courses) > 20) { echo html_writer::tag('p', 'Hiển thị 20 lớp đầu; nhập tên hoặc mã cụ thể hơn.'); }
}
if ($record) {
    echo $OUTPUT->heading('Hồ sơ #' . $record->id . ': ' . s($record->title), 3);
    echo html_writer::tag('p', 'Lập lúc ' . userdate($record->timecreated) . '; người lập ID ' . (int)$record->userid .
        '. Trạng thái: ' . ($record->reviewedat ? 'Đã rà soát nội bộ' : 'Bản chốt chưa rà soát') . '.');
    echo html_writer::tag('p', 'SHA-256 của nội dung: ' . s($record->digest), ['class' => 'small text-break']);
    echo html_writer::tag('p', 'Mã đối chiếu giúp phát hiện nội dung không khớp; không phải chữ ký số hoặc chứng nhận nguồn gốc.', ['class' => 'small']);
    if ($record->reviewedat) {
        echo html_writer::tag('p', 'Rà soát lúc ' . userdate($record->reviewedat) . '; người rà soát ID ' . (int)$record->reviewerid .
            ($record->reviewerid == $record->userid ? ' (người lập tự rà soát)' : '') . '.');
        echo html_writer::tag('p', nl2br(s($record->reviewnote)));
    }
}
if ($snapshot['course']) {
    echo $OUTPUT->heading(s($snapshot['course']['fullname']) . ' #' . $courseid, 3);
    echo html_writer::link(new moodle_url('/local/deptdashboard/records.php', ['courseid' => $courseid]), 'Hồ sơ học tập và nguồn minh chứng');
}
echo html_writer::tag('p', 'Thời điểm dữ liệu: ' . s($snapshot['generated_at']) . '. ' . s($snapshot['metric_scope']), ['class' => 'mt-3']);
echo '<div class="d-flex flex-wrap gap-2 mb-3">';
echo '<button class="btn btn-outline-secondary" type="button" id="tt83-print">In / Lưu PDF</button>';
$PAGE->requires->js_init_code("document.getElementById('tt83-print').addEventListener('click', function() { window.print(); });");
foreach (['json' => 'Xuất gói minh chứng JSON', 'csv' => 'Xuất bảng đối chiếu CSV'] as $format => $label) {
    echo html_writer::link(new moodle_url($url, ['packid' => $packid, 'courseid' => $courseid, 'download' => $format, 'sesskey' => sesskey()]),
        $label, ['class' => 'btn btn-outline-primary']);
}
echo '</div>';
$table = new html_table();
$table->head = ['Nhóm yêu cầu', 'Dữ kiện trên bản chạy', 'Việc cần thực hiện'];
foreach ($snapshot['criteria'] as $row) {
    $table->data[] = [s($row['criterion'] . '. ' . $row['title']),
        html_writer::tag('strong', s($labels[$row['state']])) . '<br>' . s($row['finding']),
        s($row['next_action']) . '<br>' . html_writer::link($row['url'], 'Mở chức năng')];
}
echo html_writer::div(html_writer::table($table), 'table-responsive');
if ($snapshot['course_audit']) {
    echo $OUTPUT->heading('Các điểm cần rà soát của lớp', 3);
    $table = new html_table(); $table->head = ['Nội dung', 'Trạng thái', 'Chi tiết và xử lý'];
    foreach ($snapshot['course_audit'] as $check) {
        $table->data[] = [s($check['name']), s($labels[$check['state']]),
            s($check['detail']) . '<br>' . html_writer::link($check['url'], 'Mở để kiểm tra')];
    }
    echo html_writer::div(html_writer::table($table), 'table-responsive');
}
echo $OUTPUT->heading('Vướng mắc và đề xuất giải quyết', 3);
$table = new html_table(); $table->head = ['Hạng mục', 'Vướng mắc', 'Đề xuất / đầu mối', 'Điều kiện kiểm chứng'];
foreach ($snapshot['external_dependencies'] as $dep) {
    $table->data[] = [s($dep['area']), s($dep['blocker']), s($dep['proposal']) . '<br><strong>' . s($dep['owner']) . '</strong>', s($dep['acceptance'])];
}
echo html_writer::div(html_writer::table($table), 'table-responsive');
if (!$record) {
    echo '<form method="post" class="card card-body my-4">';
    echo '<h3 class="h5">Chốt một bản hồ sơ riêng</h3><p>Dữ liệu được đọc lại tại thời điểm lưu. Không sửa lại nội dung các bản đã chốt; khi dữ liệu thay đổi, lập bản mới.</p>';
    echo '<input type="hidden" name="sesskey" value="' . sesskey() . '"><input type="hidden" name="action" value="freeze">';
    echo '<input type="hidden" name="courseid" value="' . $courseid . '"><label for="tt83-title">Tên hồ sơ</label>';
    echo '<input class="form-control my-2" id="tt83-title" name="title" maxlength="150" required value="Rà soát TT83 ' . s(userdate(time(), '%Y-%m-%d')) . '">';
    echo '<button class="btn btn-primary align-self-start" type="submit">Lưu bản hồ sơ minh chứng</button></form>';
} else if (!$record->reviewedat) {
    echo '<form method="post" class="card card-body my-4"><h3 class="h5">Ghi nhận rà soát nội bộ</h3>';
    echo '<p>Nhận xét được lưu một lần cho bản này. Muốn bổ sung kết quả mới, lập bản hồ sơ mới. Rà soát nội bộ không thay thế nghiệm thu.</p>';
    echo '<input type="hidden" name="sesskey" value="' . sesskey() . '"><input type="hidden" name="action" value="review">';
    echo '<input type="hidden" name="packid" value="' . $packid . '"><label for="tt83-review">Nhận xét và các việc còn lại</label>';
    echo '<textarea class="form-control my-2" id="tt83-review" name="reviewnote" maxlength="2000" rows="3" required></textarea>';
    echo '<button class="btn btn-primary align-self-start" type="submit">Lưu kết quả rà soát nội bộ</button></form>';
}
echo $OUTPUT->heading('Các bản hồ sơ đã lưu', 3);
$params = $courseid ? ['courseid' => $courseid] : [];
$packs = $DB->get_records('local_deptdash_tt83', $params, 'id DESC', 'id,title,courseid,timecreated,reviewedat', 0, 25);
$table = new html_table(); $table->head = ['Bản hồ sơ', 'Lớp Moodle', 'Lập lúc', 'Rà soát'];
foreach ($packs as $pack) {
    $table->data[] = [html_writer::link(new moodle_url($url, ['packid' => $pack->id]), '#' . $pack->id . ' ' . s($pack->title)),
        (int)$pack->courseid ?: 'Toàn hệ thống', userdate($pack->timecreated), $pack->reviewedat ? 'Đã rà soát nội bộ' : 'Chưa rà soát'];
}
echo html_writer::div(html_writer::table($table), 'table-responsive');
echo html_writer::tag('p', 'Hiển thị tối đa 25 bản gần nhất trong phạm vi đang chọn. Chỉ quản trị viên có quyền cấu hình hệ thống được truy cập.', ['class' => 'small']);
echo $OUTPUT->footer();
