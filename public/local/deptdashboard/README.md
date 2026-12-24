# Bản local ghép 0.11.0

Bản local hiện giữ giao diện, nhật ký và minh chứng từ bản Git, khôi phục quản lý khoa/bộ môn và phân quyền tường minh của bản trước. Đồng bộ đào tạo tiếp tục dùng module local_mytlu và token mã hóa đã có. [Hướng dẫn và kết quả kiểm tra bản ghép](HYBRID_LOCAL.md).

Các mục dưới đây được giữ làm tài liệu của bản Git gốc. Cơ chế phân quyền và vận hành hiện tại xem tài liệu bản ghép ở trên.

# Bảng quản lý lớp học phần theo bộ môn (staging)

Plugin local cho Moodle 5.3 staging tại `127.0.0.1:8082`.

## Chức năng

- Dashboard tỷ lệ hiển thị trên trang chủ LMS và khối quản lý bộ môn nằm trong Bảng điều khiển cá nhân. Quản trị viên xem được toàn trường. Trưởng bộ môn xem các danh mục được cấp `local/deptdashboard:view`. Lãnh đạo được cấp `local/deptdashboard:viewall` ở ngữ cảnh hệ thống có thể xem toàn trường hoặc chọn từng bộ môn.
- Chọn năm học sẽ tự cập nhật danh sách lớp và KPI trong đúng năm đó; không tải lẫn lớp của các năm khác. Có thể xem cả năm hoặc chọn thêm học kỳ; nhãn học kỳ hiển thị khoảng ngày đọc từ các lớp trong danh mục.
- Chế độ toàn trường lấy lớp trong cây của năm học hoặc học kỳ đã chọn, kể cả lớp nằm trực tiếp dưới khóa, giai đoạn hoặc học kỳ. Danh sách bộ môn vẫn dựa trên các danh mục bộ môn và quyền được cấp. Giảng viên trong báo cáo toàn trường được xác định từ vai trò giảng dạy trong phạm vi lớp đã chọn.
- Phạm vi Trưởng bộ môn được xác định bằng quyền Moodle tại từng danh mục bộ môn được giao. Các danh mục cùng tên nhưng chưa được cấp quyền không bị tự động gộp vào báo cáo.
- KPI có tỷ lệ hoạt động/đăng ký hoặc số lớp đủ điều kiện trên tổng số. Bỏ chỉ số online 5 phút.
- Đếm lớp học phần, lớp có role Teacher/Editing teacher, giảng viên khớp trường Bộ môn có sự kiện Teaching và sinh viên có sự kiện Participating trong năm/học kỳ đang chọn. Sự kiện chỉ đọc/xem (CRUD `r`) không tính hoạt động dạy/học.
- Bảng lớp tách tên môn học và mã/lớp học phần; liệt kê giảng viên cùng số sự kiện và nhóm thao tác theo hoạt động Moodle (ví dụ tạo/cập nhật tài nguyên, bài tập hoặc chấm điểm) trong kỳ. Xuất CSV danh sách giảng viên và sinh viên hoạt động, kèm số hoạt động, số lớp, tên các lớp và thời điểm hoạt động đầu/cuối.
- Hai thẻ giảng viên có hoạt động dạy học và sinh viên có hoạt động học tập mở danh sách chi tiết; CSV được tải từ trang danh sách tương ứng.
- Danh sách lớp học phần được phân trang 20 lớp/trang; các thẻ tổng hợp vẫn tính trên toàn bộ bộ môn được chọn.
- Checklist 3 loại tài liệu: bài giảng/slide, tài liệu tham khảo, đề cương chi tiết. Mỗi loại được gắn với một hoạt động/URL trong khóa học; lớp đủ tài liệu khi có đủ cả 3 loại. Tài liệu DSpace có thể gắn qua URL activity.
- Đếm tổng tệp thực trong hoạt động Tệp/Thư mục đang hiển thị của các lớp thuộc phạm vi lọc; ví dụ PDF, Word, PowerPoint. Lượt xem tài liệu tính sự kiện mở hoạt động Tệp/Thư mục trong kỳ. Không gọi lượt xem là lượt tải.

## Giới hạn số liệu cần thống nhất

- Lượt xem trang khóa học và hoạt động lấy từ Moodle standard log store; nếu log bị tắt hoặc đã xóa theo thời hạn lưu thì số liệu thiếu.
- Moodle core standard log không phân biệt đáng tin cậy một file đã được tải xuống hay chỉ được mở/xem. Plugin không hiển thị lượt tải như số đã xác minh. Muốn đếm tải chính xác cần thiết kế luồng tải có tracking được trường duyệt hoặc hệ thống tài liệu cung cấp log.
- Role giảng viên/sinh viên phải dùng archetype Moodle tương ứng (`editingteacher`/`teacher`, `student`) để phép đếm không bỏ sót.
- “Lớp đủ 3 nhóm tài liệu” hiện có nghĩa là cả ba mục checklist đã được gắn. Tổng tệp học liệu chỉ đếm hoạt động Tệp/Thư mục đang hiển thị, không tự phân loại tệp vào ba nhóm. Trường cần duyệt lại danh mục và quy tắc bắt buộc trước khi dùng báo cáo chính thức.

## Kiểm tra kết nối myTLU

Tài khoản quản trị có thể mở **Quản trị hệ thống → Báo cáo → Kết nối myTLU** để kiểm tra kết nối và xem trước tối đa 50 sinh viên của một lớp. Bảng hiển thị mã sinh viên, họ tên và trạng thái có email. Máy chủ đọc thông tin xác thực từ biến môi trường. Trên môi trường thử nghiệm dùng token tạm thời, có thể đặt `$CFG->local_deptdashboard_mytlu_token_file` trong cấu hình Moodle trỏ tới tệp token ngoài thư mục web.

Từ thư mục mã nguồn Moodle, dùng PHP của máy chủ để chạy lệnh kiểm tra. Lưu thông tin xác thực ở tệp riêng bên ngoài thư mục web và Git, mỗi tệp chứa một giá trị trên một dòng.

```powershell
php public/local/deptdashboard/cli/mytlu_check.php --secret-file="C:\Private\mytlu-client-secret.txt"
```

`--secret-file` dùng `client_secret` của `lms-integration`. Nếu chỉ có access token tạm thời, dùng `--token-file` với tệp chứa token. Máy chủ cũng có thể cấp thông tin xác thực qua biến môi trường `MYTLU_CLIENT_SECRET` hoặc `MYTLU_ACCESS_TOKEN`.

Mặc định lệnh lấy học kỳ hiện tại và kiểm tra quyền đọc `CourseClass` bằng trang đầu tiên. Dùng `--semester=1_2026_2027` để kiểm tra một học kỳ cụ thể. Kết quả chỉ in tổng số lớp từ API. Lệnh kiểm tra giữ nguyên dữ liệu ghi danh của Moodle.

Thêm `--refresh-calendar` để tải lịch học kỳ có ngày bắt đầu và kết thúc từ myTLU. Danh mục Moodle dùng lịch đã tải để tự chọn học kỳ theo ngày hiện tại. Cập nhật lịch khi phòng Đào tạo bổ sung hoặc đổi ngày học kỳ.

Để cập nhật bộ lọc ngành theo các mã lớp quản lý trong tên lớp Moodle, chạy `php public/local/deptdashboard/cli/mytlu_catalog_majors.php --yearid=126` với ID danh mục năm học cần kiểm tra. Bản thử nghiệm năm 2026–2027 dùng ID `126`. Lệnh chỉ lưu mã lớp quản lý và tên ngành đã đối chiếu từ myTLU. Trường ngành `nganhhoc` đã nhập trong Moodle được ưu tiên.

## Nhật ký hoạt động

Trang **Quản trị hệ thống → Báo cáo → Nhật ký hoạt động** lọc log chuẩn Moodle theo năm dương lịch và mã sinh viên, tên tài khoản hoặc email chính xác. Giảng viên mở cùng trang từ menu LMS và xem được hoạt động của chính mình cùng hoạt động trong lớp của sinh viên đang ghi danh vào lớp họ được phân công. Quản trị viên có thể tạo, đọc, cập nhật và xóa ghi chú đi kèm sự kiện. Các ghi chú được lưu riêng với log chuẩn Moodle.

Nhật ký còn nhận khoảng ngày trong năm đã chọn, nhóm sự kiện, ID lớp và ID hoạt động. Quản trị viên có thể xuất tối đa 10.000 sự kiện theo bộ lọc mỗi lần. CSV gồm ID sự kiện gốc và thời gian ISO 8601 kèm độ lệch múi giờ. Hồ sơ học tập trong menu Báo cáo gom các đường dẫn Moodle theo từng lớp để mở báo cáo hoàn thành, bài nộp, lượt thi, điểm, phản hồi và lịch sử thay đổi điểm. Các mục xuất bảng điểm và tải lịch sử điểm dùng chức năng xuất của Moodle.

Dashboard trong Hồ sơ học tập tổng hợp sáu nhóm minh chứng theo lớp. Chỉ số tham gia dùng sự kiện học tập trong 30 ngày gần nhất của sinh viên đang ghi danh. Điểm, phản hồi và hoàn thành cũng tính trên nhóm này. Số bài nộp và lượt thi lấy từ hồ sơ còn lưu trong lớp. CSV minh chứng gồm chỉ số tổng hợp, số liệu theo từng hoạt động và đường dẫn mở báo cáo nguồn.

Tổng hợp khi lọc tài khoản cộng các khoảng cách tối đa 30 phút giữa sự kiện trình duyệt hoặc ứng dụng liên tiếp của cùng một người. Thời lượng theo lớp chỉ cộng giữa hai sự kiện liên tiếp trong cùng lớp. Nhãn công cụ tích hợp dựa trên thành phần Moodle phát sinh sự kiện, ví dụ LTI, BigBlueButton hoặc Zoom.

## Cài vào staging

1. Sao lưu database staging và thư mục Moodle trước khi cài plugin.
2. Đăng nhập Moodle bằng tài khoản quản trị, mở `Site administration > Notifications` để cài schema.
3. Plugin tự tạo vai trò `Trưởng bộ môn` khi nâng cấp. Gán vai trò này ở ngữ cảnh danh mục bộ môn cần giám sát; không gán tại ngữ cảnh hệ thống. Nếu các năm/khóa có các danh mục bộ môn riêng biệt, hãy gán vai trò tại từng danh mục tương ứng. Quyền chỉ áp dụng xuống các danh mục con của vị trí được giao.
4. Quản trị viên xem được toàn trường. Nếu cần cấp báo cáo toàn trường cho tài khoản lãnh đạo không phải quản trị viên, chỉ cấp `local/deptdashboard:viewall` ở ngữ cảnh hệ thống cho nhóm được duyệt.
5. Trang chủ hiển thị tổng quan học kỳ cho tài khoản có quyền. Khối bộ môn có thể đặt trong Bảng điều khiển cá nhân `/my/`. Có thể mở `/local/deptdashboard/index.php` trực tiếp.

Việc cài plugin sẽ thêm bảng mapping tài liệu vào database staging. Không cài trực tiếp lên production trước khi kiểm tra phân quyền, quy tắc số liệu và nghiệm thu.
