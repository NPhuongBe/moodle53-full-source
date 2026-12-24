<?php
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
admin_externalpage_setup('local_deptdashboard_calendar');
$PAGE->set_cacheable(false);
$message = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    try {
        $count = \local_deptdashboard\local\mytlu_client::from_server()->refresh_semester_calendar();
        $message = 'Đã đọc lịch của ' . $count . ' học kỳ từ myTLU.';
    } catch (Throwable $e) {
        $error = 'Chưa đọc được lịch học kỳ. Kiểm tra access token tại trang đồng bộ đào tạo và kết nối tới myTLU. Lịch đã lưu được giữ nguyên.';
    }
}
$calendar = json_decode((string)get_config('local_deptdashboard', 'mytlu_semester_calendar'), true) ?: [];
$updated = (int)get_config('local_deptdashboard', 'calendar_refreshed_at');
echo $OUTPUT->header();
echo $OUTPUT->heading('Lịch học kỳ từ hệ thống đào tạo');
echo html_writer::tag('p', 'Lịch được đọc qua API bằng token đã lưu của bộ đồng bộ đào tạo. Không thay đổi dữ liệu myTLU. Tổng quan vẫn chọn được phạm vi Moodle khi chưa có lịch hoặc API tạm thời không sẵn sàng.');
echo html_writer::tag('p', html_writer::link(new moodle_url('/local/mytlu/schedule.php'), 'Cấu hình token và đồng bộ') . ' · ' .
    html_writer::link(new moodle_url('/local/mytlu/bulk.php'), 'Đối chiếu lớp và ghi danh') . ' · ' .
    html_writer::link(new moodle_url('/local/deptdashboard/index.php'), 'Báo cáo bộ môn'));
if ($message) { echo $OUTPUT->notification($message, 'success'); }
if ($error) { echo $OUTPUT->notification($error, 'warning'); }
echo html_writer::tag('p', 'Đọc lịch lần cuối: ' . ($updated ? userdate($updated) : 'Chưa đọc'));
echo html_writer::start_tag('form', ['method'=>'post']);
echo html_writer::empty_tag('input', ['type'=>'hidden','name'=>'sesskey','value'=>sesskey()]);
echo html_writer::tag('button', 'Đọc lại lịch học kỳ từ myTLU', ['type'=>'submit','class'=>'btn btn-primary mb-3']);
echo html_writer::end_tag('form');
$table = new html_table();
$table->head = ['Học kỳ','Bắt đầu','Kết thúc'];
ksort($calendar);
foreach ($calendar as $code=>$dates) { $table->data[] = [s($code),userdate((int)$dates['start']),userdate((int)$dates['end'])]; }
echo html_writer::table($table);
echo $OUTPUT->footer();
