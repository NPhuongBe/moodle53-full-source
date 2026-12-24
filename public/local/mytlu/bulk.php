<?php
require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_login();
require_capability('moodle/site:config', context_system::instance());
admin_externalpage_setup('local_mytlu_bulk');
$PAGE->set_cacheable(false);
$assetversion = (int)filemtime(__DIR__ . '/bulk.js');
$PAGE->requires->js(new moodle_url('/local/mytlu/bulk.js', ['v' => $assetversion]));
$PAGE->requires->css(new moodle_url('/local/mytlu/bulk.css', ['v' => (int)filemtime(__DIR__ . '/bulk.css')]));

$defaultroot = 0;
$roots = $DB->get_records('course_categories', ['name' => 'Học kỳ I (2026-2027)']);
if (count($roots) === 1) {
    $defaultroot = (int)reset($roots)->id;
}
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('bulkname', 'local_mytlu'));
echo html_writer::tag('p', html_writer::link(new moodle_url('/local/mytlu/schedule.php'), 'Đồng bộ định kỳ') . ' · ' .
    html_writer::link(new moodle_url('/local/mytlu/logs.php'), 'Nhật ký xử lý') . ' · ' .
    html_writer::link(new moodle_url('/local/mytlu/formula.php'), 'Công thức điểm quá trình'));
echo $OUTPUT->notification('Đối chiếu lớp API với khóa học Moodle trong học kỳ đã chọn. Đã khớp với Moodle nghĩa là tìm được duy nhất một khóa học tương ứng theo mã hoặc tên và nhóm lớp. Sau đối chiếu, bảng mặc định chỉ hiển thị các lớp đã khớp và có sinh viên để bạn chọn. Chức năng này giữ nguyên khóa học và ghi danh hiện có.', 'info');
echo html_writer::start_div('', [
    'id' => 'mytlu-bulk', 'data-endpoint' => (new moodle_url('/local/mytlu/bulk_ajax.php'))->out(false),
]);
$field = static function(string $id, string $label, array $attributes): void {
    echo html_writer::start_div('mb-3');
    echo html_writer::tag('label', s($label), ['for' => $id, 'class' => 'form-label']);
    echo html_writer::empty_tag('input', $attributes + ['id' => $id, 'class' => 'form-control']);
    echo html_writer::end_div();
};
echo html_writer::empty_tag('input', ['type' => 'hidden', 'id' => 'bulk-sesskey', 'value' => sesskey()]);
$field('bulk-token', 'Access token', ['type' => 'password', 'value' => '', 'autocomplete' => 'new-password']);
echo html_writer::div('Token chỉ giữ trong ô nhập của trang đang mở để dùng cho các yêu cầu liên tiếp. Máy chủ không lưu token. Không đóng trang khi đang chạy.', 'form-text mb-3');
$field('bulk-semester', 'Mã học kỳ', ['type' => 'text', 'value' => '1_2026_2027', 'maxlength' => 64]);
echo html_writer::start_div('mb-3');
echo html_writer::tag('label', 'Danh mục Moodle của học kỳ cần đối chiếu', ['for' => 'bulk-category', 'class' => 'form-label']);
echo html_writer::select(['0' => 'Chọn đúng danh mục học kỳ'] + \core_course_category::make_categories_list(),
    'bulk-category', $defaultroot, false, ['id' => 'bulk-category', 'class' => 'form-select']);
echo html_writer::end_div();
echo html_writer::start_div('form-check mb-3');
echo html_writer::empty_tag('input', ['id' => 'bulk-createusers', 'type' => 'checkbox', 'class' => 'form-check-input', 'autocomplete' => 'off']);
echo html_writer::tag('label', 'Tạo tài khoản còn thiếu nếu đủ họ tên và email hợp lệ (mặc định chỉ dùng tài khoản đã có)',
    ['for' => 'bulk-createusers', 'class' => 'form-check-label']);
echo html_writer::end_div();
foreach ([
    'bulk-scan' => ['Đối chiếu toàn học kỳ', 'btn btn-primary me-2 mb-2'],
    'bulk-select' => ['Chọn các lớp đang hiển thị', 'btn btn-outline-secondary me-2 mb-2'],
    'bulk-clear' => ['Bỏ chọn tất cả', 'btn btn-outline-secondary me-2 mb-2'],
    'bulk-preview' => ['Xem trước ghi danh các lớp đã chọn', 'btn btn-outline-primary me-2 mb-2'],
    'bulk-apply' => ['Ghi danh các lớp đã chọn', 'btn btn-success me-2 mb-2'],
    'bulk-stop' => ['Dừng sau lớp đang xử lý', 'btn btn-outline-danger mb-2'],
] as $id => [$text, $class]) {
    $attributes = ['type' => 'button', 'id' => $id, 'class' => $class];
    if ($id !== 'bulk-scan') {
        $attributes['disabled'] = 'disabled';
    }
    echo html_writer::tag('button', $text, $attributes);
}
echo html_writer::div('Chưa đối chiếu.', 'alert alert-secondary mt-3', ['id' => 'bulk-progress', 'role' => 'status', 'aria-live' => 'polite']);
echo html_writer::div('', 'mb-3', ['id' => 'bulk-summary']);
echo html_writer::start_div('mytlu-filters');
echo html_writer::start_div('mb-3');
echo html_writer::tag('label', 'Hiển thị lớp', ['for' => 'bulk-filter', 'class' => 'form-label']);
echo html_writer::select([
    'selectable' => 'Có thể chọn (đã khớp và có sinh viên)',
    'all' => 'Tất cả lớp API',
    'unmatched' => 'Chưa tìm thấy khóa học Moodle',
    'review' => 'Cần kiểm tra lại đối chiếu',
    'empty' => 'Đã khớp nhưng chưa có sinh viên',
    'selected' => 'Các lớp đã chọn',
], 'bulk-filter', 'selectable', false, ['id' => 'bulk-filter', 'class' => 'form-select']);
echo html_writer::end_div();
$field('bulk-search', 'Tìm lớp theo tên, mã hoặc ID Moodle', [
    'type' => 'search', 'value' => '', 'placeholder' => 'Ví dụ: 65ANM hoặc 12472, 12476', 'autocomplete' => 'off',
]);
echo html_writer::end_div();
echo html_writer::div('Chưa có danh sách lớp.', 'mb-2 fw-bold', ['id' => 'bulk-visible-count', 'aria-live' => 'polite']);
echo html_writer::div('Ô chọn chỉ hiện ở lớp đã khớp và có sinh viên. Các lớp đã chọn được giữ khi đổi bộ lọc; chọn mục Các lớp đã chọn để kiểm tra danh sách trước khi ghi danh.', 'form-text mb-3');
echo html_writer::start_div('table-responsive');
echo html_writer::start_tag('table', ['class' => 'table table-striped table-bordered', 'id' => 'bulk-results']);
echo html_writer::start_tag('thead');
echo html_writer::start_tag('tr');
foreach (['Chọn', 'Mã lớp API', 'Tên lớp API', 'Khóa học Moodle / ID', 'Đối chiếu', 'Số mã sinh viên', 'Kết quả ghi danh'] as $title) {
    echo html_writer::tag('th', s($title), ['scope' => 'col']);
}
echo html_writer::end_tag('tr');
echo html_writer::end_tag('thead');
echo html_writer::tag('tbody', '', ['id' => 'bulk-result-body']);
echo html_writer::end_tag('table');
echo html_writer::end_div();
echo html_writer::div('Các lớp chưa tìm thấy khóa học tương ứng có thể được liên kết riêng bằng dtsUuidKey và ID khóa học ở trang kiểm tra từng lớp. Liên kết đã lưu sẽ được dùng ở lần đối chiếu sau.', 'form-text');
echo html_writer::link(new moodle_url('/local/mytlu/index.php'), 'Mở trang đối chiếu từng lớp');
echo html_writer::end_div();
echo $OUTPUT->footer();
