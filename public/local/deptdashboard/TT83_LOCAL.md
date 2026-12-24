# TT83 local, phiên bản 0.12.0

Mở `/local/deptdashboard/tt83.php`, hoặc Quản trị hệ thống → Báo cáo → Rà soát và hồ sơ minh chứng TT83. Chỉ quyền `moodle/site:config`; không mở rộng quyền khoa/bộ môn hoặc giảng viên. Có thể tìm lớp bằng tên/mã, không cần nhập ID.

- Đọc cấu hình được chọn sẵn và chỉ số tổng hợp, không gọi API myTLU, không tạo người dùng, ghi danh hay ghi điểm.
- Trạng thái có chức năng không phải kết luận đáp ứng/biên bản nghiệm thu. Các phụ thuộc API, chính sách, vận hành được trình bày riêng.
- `local_deptdash_tt83` giữ từng bản chốt JSON, mã đối chiếu nội dung, người và thời điểm lập. Không có thao tác sửa payload trên giao diện; chỉ ghi nhận rà soát nội bộ một lần. Khi cần sửa dữ kiện, lập bản mới. API Privacy có thể xử lý dữ liệu tác giả theo yêu cầu được duyệt; mã đối chiếu không phải chữ ký số.
- Xuất JSON, CSV, in/lưu PDF; sự kiện lưu/rà soát/xuất ghi nhật ký chuẩn, không ghi payload hoặc thông tin kết nối vào nhật ký.
- `local_deptdash_notever` lưu lịch sử sửa/gỡ ghi chú giải trình, không sửa sự kiện gốc; dùng khóa và kiểm tra phiên bản tránh ghi đè. Khi nâng cấp, ghi chú hiện có được đưa vào lịch sử.
- Provider Privacy của plugin hỗ trợ metadata, tìm ngữ cảnh/người dùng, xuất và xử lý dữ liệu người lập/rà soát. Nội dung tự do liên quan bên thứ ba vẫn cần rà soát theo quy trình dữ liệu cá nhân. Không tự chạy xóa hay đặt thời hạn lưu.

## Kiểm thử local

Chạy `tests/tt83_rollback.php --run-local-rollback` bằng PHP local với đúng php.ini. Script chỉ chạy CLI tại `http://127.0.0.1:8082`, dùng tài khoản có sẵn, mọi bản ghi thử trong giao dịch được hoàn tác. Không gọi API; kiểm tra quyền, hồ sơ, lịch sử và số lượng dữ liệu nghiệp vụ trước/sau.

Đã kiểm thử thêm qua trình duyệt: tìm 65ANM, lưu một hồ sơ chưa rà soát, tải JSON và CSV. Không tự gán trạng thái hoàn thành cho lớp, tự rà soát bản khai AI hoặc xác nhận nghiệm thu.

Các phụ thuộc cần xử lý tiếp: dữ liệu nối mã cán bộ–email/phân công lớp, API đề cương, API nhận điểm của phần mềm đào tạo, chính sách thời hạn lưu, thử phục hồi, MFA và hoàn thiện Privacy API của các plugin AI/API cũ.
