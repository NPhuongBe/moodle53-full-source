# Bảng quản lý lớp học phần theo bộ môn (staging)

Plugin local cho Moodle 5.3 staging tại `127.0.0.1:8082`.

## Chức năng

- Block quản lý hiển thị trên trang chủ LMS và Dashboard cá nhân. Quản trị viên xem được toàn trường; Trưởng bộ môn được cấp `local/deptdashboard:view` ở danh mục bộ môn chỉ thấy bộ môn đó; lãnh đạo được cấp `local/deptdashboard:viewall` ở ngữ cảnh hệ thống có thể xem toàn trường hoặc chọn từng bộ môn. Giáo viên và sinh viên thông thường không có các quyền này.
- Chọn năm học sẽ tự cập nhật danh sách lớp và KPI trong đúng năm đó; không tải lẫn lớp của các năm khác. Có thể xem cả năm hoặc chọn thêm học kỳ; nhãn học kỳ hiển thị khoảng ngày đọc từ các lớp trong danh mục.
- Phạm vi Trưởng bộ môn được chuẩn hóa theo tên bộ môn và áp dụng cho các danh mục cùng tên ở mọi khóa trong năm đã chọn; các bộ môn/khoa khác không xuất hiện trong lựa chọn hoặc số liệu.
- KPI có tỷ lệ hoạt động/đăng ký hoặc số lớp đủ điều kiện trên tổng số. Bỏ chỉ số online 5 phút.
- Đếm lớp học phần, lớp có role Teacher/Editing teacher, giảng viên khớp trường Bộ môn có sự kiện Teaching và sinh viên có sự kiện Participating trong năm/học kỳ đang chọn. Sự kiện chỉ đọc/xem (CRUD `r`) không tính hoạt động dạy/học.
- Bảng lớp tách tên môn học và mã/lớp học phần; liệt kê giảng viên cùng số sự kiện dạy học của từng người trong kỳ. Xuất CSV danh sách giảng viên và sinh viên hoạt động, kèm số hoạt động, số lớp, tên các lớp và thời điểm hoạt động đầu/cuối.
- Hai thẻ giảng viên có hoạt động dạy học và sinh viên có hoạt động học tập mở danh sách chi tiết; CSV được tải từ trang danh sách tương ứng.
- Danh sách lớp học phần được phân trang 20 lớp/trang; các thẻ tổng hợp vẫn tính trên toàn bộ bộ môn được chọn.
- Thống kê sinh viên có hoạt động trong 5 phút gần nhất dựa trên log Moodle; đây là ước tính hoạt động, không phải trạng thái session trực tiếp.
- Checklist 3 loại tài liệu: bài giảng/slide, tài liệu tham khảo, đề cương chi tiết. Mỗi loại được gắn với một hoạt động/URL trong khóa học; lớp đủ tài liệu khi có đủ cả 3 loại. Tài liệu DSpace có thể gắn qua URL activity.
- Đếm tổng tệp thực trong hoạt động Tệp/Thư mục đang hiển thị của các lớp thuộc phạm vi lọc; ví dụ PDF, Word, PowerPoint. Lượt xem tài liệu tính sự kiện mở hoạt động Tệp/Thư mục trong kỳ. Không gọi lượt xem là lượt tải.

## Giới hạn số liệu cần thống nhất

- Lượt xem trang khóa học và hoạt động lấy từ Moodle standard log store; nếu log bị tắt hoặc đã xóa theo thời hạn lưu thì số liệu thiếu.
- Moodle core standard log không phân biệt đáng tin cậy một file đã được tải xuống hay chỉ được mở/xem. Plugin không hiển thị lượt tải như số đã xác minh. Muốn đếm tải chính xác cần thiết kế luồng tải có tracking được trường duyệt hoặc hệ thống tài liệu cung cấp log.
- Role giảng viên/sinh viên phải dùng archetype Moodle tương ứng (`editingteacher`/`teacher`, `student`) để phép đếm không bỏ sót.
- “Lớp đủ 3 nhóm tài liệu” hiện có nghĩa là cả ba mục checklist đã được gắn. Tổng tệp học liệu chỉ đếm hoạt động Tệp/Thư mục đang hiển thị, không tự phân loại tệp vào ba nhóm. Trường cần duyệt lại danh mục và quy tắc bắt buộc trước khi dùng báo cáo chính thức.

## Cài vào staging

1. Sao lưu database staging và thư mục Moodle trước khi cài plugin.
2. Đăng nhập Moodle bằng tài khoản quản trị, mở `Site administration > Notifications` để cài schema.
3. Cập nhật quyền: gán `local/deptdashboard:view` cho Trưởng bộ môn tại ngữ cảnh một danh mục bộ môn; cấp quyền này sẽ mở dữ liệu các nhánh cùng tên bộ môn trên mọi khóa. Gán `local/deptdashboard:viewall` ở ngữ cảnh hệ thống cho lãnh đạo cần xem số liệu toàn trường. Quản trị viên có sẵn quyền toàn trường.
4. Sau nâng cấp, block được thêm lên trang chủ `/` và Dashboard cá nhân `/my/`; block chỉ xuất hiện với tài khoản đã được cấp một trong các phạm vi trên. Có thể mở `/local/deptdashboard/index.php` trực tiếp.

Việc cài plugin sẽ thêm bảng mapping tài liệu vào database staging. Không cài trực tiếp lên production trước khi kiểm tra phân quyền, quy tắc số liệu và nghiệm thu.
