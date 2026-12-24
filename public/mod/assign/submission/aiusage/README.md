# Khai báo, rà soát và minh chứng sử dụng AI — bản local 0.1.0

Hai plugin bổ sung, không sửa lõi Moodle:

- `local_aiusage`: quy định mẫu có phiên bản, áp dụng cho bài tập, lịch sử bản khai, rà soát/giải trình và báo cáo.
- `assignsubmission_aiusage`: biểu mẫu và kiểm tra bắt buộc trong luồng nộp bài Assignment của Moodle 5.3.

## Bài thử đã tạo

- Lớp **Chuỗi khối và công nghệ sổ cái phân tán (65ANM)**, course ID 12393.
- **Bài tập thử khai báo sử dụng AI (local)**: assignment ID 5740, cmid 58771, không chấm điểm, không gửi thông báo email.
- [Mở bài tập](http://127.0.0.1:8082/mod/assign/view.php?id=58771).
- [Quy định áp dụng](http://127.0.0.1:8082/local/aiusage/activity.php?cmid=58771).
- [Rà soát và báo cáo minh chứng](http://127.0.0.1:8082/local/aiusage/report.php?cmid=58771).
- [Quy định mẫu — admin](http://127.0.0.1:8082/local/aiusage/policies.php).

Đã tạo quy định **Quy định AI dùng thử — 65ANM (local)**, phiên bản 1. Nội dung ghi rõ là mẫu thử, chưa thay thế quy định chính thức của trường. Chỉ áp dụng cho một bài tập này. Các bài tập khác không tự bật khai báo AI.

## Cách thử theo vai trò

1. **Admin:** mở Quy định mẫu để xem/tạo mẫu; sửa luôn tạo phiên bản mới. Ngừng cho chọn mới không làm mất phiên bản đã áp dụng. Admin hoặc giảng viên có quyền quản lý hoạt động áp dụng mẫu tại trang quy định của bài tập.
2. **Sinh viên đang ghi danh:** mở bài tập, chọn sửa/thêm bài nộp, nhập nội dung bài làm. Phần Khai báo AI nằm trong cùng biểu mẫu. Chọn có/không dùng AI; nếu có, ghi công cụ, mục đích, phạm vi hỗ trợ và cách tự kiểm chứng. Minh chứng bổ sung là tùy chọn. Xác nhận đã đọc quy định rồi lưu và nộp chính thức.
3. Có thể **lưu nháp khi chưa khai đầy đủ**. Hệ thống chặn nộp chính thức nếu thiếu xác nhận/thông tin bắt buộc, kể cả gọi trực tiếp hàm/API nộp bài. Bản khai AI không được dùng thay cho nội dung bài làm.
4. **Giảng viên:** mở Báo cáo minh chứng, chọn **Xem / rà soát** ở một bản khai đã nộp. Ghi nhận đã rà soát, yêu cầu giải trình hoặc chuyển xử lý. Không tự trừ điểm/kết luận gian lận.
5. **Sinh viên:** nếu nhận yêu cầu giải trình, mở bản khai của mình và bổ sung ở mục riêng. Không sửa bản khai đã chốt. Giảng viên đọc giải trình và lưu kết quả rà soát mới; kết quả cũ vẫn nằm trong lịch sử.
6. **Báo cáo:** lọc theo tự khai AI và trạng thái rà soát; xuất CSV, gói JSON gồm phiên bản/quy định/lịch sử hoặc dùng **In / Lưu PDF** qua chức năng in của trình duyệt. Có thống kê người học trong phạm vi, bản khai đã chốt ở lần nộp hiện tại và danh sách còn chờ.

Khi vừa tạo, bài thử có 67 sinh viên trong phạm vi, chưa có bài nộp/bản khai thật. Kiểm thử phần mềm dùng lớp tạm và tài khoản có sẵn, tất cả dữ liệu thử được hoàn tác; không tạo minh chứng giả cho lớp 65ANM.

## Quyền truy cập và tính toàn vẹn

- Dùng quyền Moodle có sẵn: `mod/assign:view`, `mod/assign:submit`, `mod/assign:grade`, `moodle/course:manageactivities`; thư viện mẫu yêu cầu `moodle/site:config`. Không cấp thêm quyền cho trưởng khoa/bộ môn.
- Sinh viên chỉ đọc bản khai/giải trình của mình trong lớp đang tham gia. Giảng viên xem và xuất báo cáo theo quyền bài tập, nhóm riêng và phạm vi được phép. API/CSV không mở rộng quyền so với màn hình chi tiết.
- Mỗi bản khai gắn submission ID, lần nộp, phiên bản quy định và lịch sử phiên bản. Khi nộp chính thức, observer ghi nhận thời điểm và mã đối chiếu nội dung văn bản/tệp. Nội dung bài làm không được sao chép sang bảng AI.
- Mở lại bài nộp yêu cầu xác nhận mới. Lần nộp mới không tự sao chép xác nhận cũ. Đổi quy định không viết lại phiên bản đã được người học xác nhận khi nộp.
- Gỡ bài nộp đã mở lại đánh dấu bản khai hiện tại đã gỡ, vẫn giữ phiên bản và kết quả rà soát cũ. Xóa/reset dữ liệu bài tập bằng công cụ quản trị có cơ chế dọn dữ liệu tương ứng. Nhật ký có ghi thêm định danh người đăng nhập gốc khi Moodle cung cấp thông tin đăng nhập thay.
- Nhận xét và giải trình là các bản ghi thêm mới. Có kiểm tra phiên bản để tránh ghi đè thao tác đồng thời. CSV xử lý ô bắt đầu bằng ký hiệu công thức để hạn chế thực thi công thức ngoài ý muốn khi mở bằng bảng tính.
- Khai báo mâu thuẫn với mức cho phép chỉ được gắn cờ để con người rà soát; không coi là bằng chứng tự động về gian lận. Số liệu AI là tự khai, không phải kết quả phát hiện bằng AI.
- Không gọi API AI bên ngoài, không lưu token dịch vụ AI, không gửi điểm hay dữ liệu sang hệ thống đào tạo. Bảng điểm và luồng myTLU/gửi thử DQT cũ giữ nguyên.

## Phạm vi thí điểm

Bản đầu dùng **Assignment nộp cá nhân, không chấm ẩn danh**, giao diện web. Chưa áp dụng bài nộp nhóm, quy trình chấm ẩn danh hoặc giao diện riêng trên ứng dụng Moodle di động. Kiểm tra bắt buộc phía máy chủ vẫn áp dụng cho đường nộp bài của Assignment. Chưa có công cụ phát hiện nội dung do AI tạo hoặc nhãn AI cho tất cả loại học liệu.

Quy định áp dụng rộng, lưu giữ/xóa dữ liệu và nghiệm thu cần được trường chốt trước khi đưa lên hệ thống chính thức. Chức năng này cung cấp minh chứng vận hành, không tự xác nhận đáp ứng toàn bộ Thông tư 83.

## Kiểm tra đã chạy

`php local/aiusage/tests/workflow_rollback.php --run-local-rollback` kiểm tra bằng API thật của Assignment: nháp/thiếu khai báo/đủ thông tin, chốt và giữ phiên bản, yêu cầu/đáp lại giải trình, quyền sinh viên/giảng viên, nhóm riêng, quy định đổi, nội dung đổi, mở lại bài và đường nộp khi tắt nháp. Các event được giao dịch thử giữ lại; bài thử gọi trực tiếp observer đã đăng ký để kiểm tra khâu chốt rồi hoàn tác.

`php local/aiusage/tests/ui_rollback.php <policies|form|student|teacher|report|csv|json|csrf|peer|blind>` kiểm tra biểu mẫu Moodle thật, màn hình từng vai trò, CSV/JSON, danh sách còn chờ và chặn truy cập không hợp lệ. Dữ liệu mẫu chỉ ở lớp tạm trong giao dịch hoàn tác; không tạo tài khoản mới, không gửi email.

Đã sao lưu CSDL trước triển khai tại `D:\LMS\Moodle3113Stage\backups\before-aiusage-20261223.bak` và xác minh checksum. Có checkpoint bài thử trong thư mục cùng tên. Các script triển khai/setup là thao tác riêng, không chạy lại tự động.
