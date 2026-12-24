# Bản ghép quản lý và báo cáo Moodle local

Phiên bản `local_deptdashboard` và `block_deptdashboard`: `2026122300` (0.11.0).

## Phạm vi đã ghép

- Giữ giao diện Academi, biểu đồ, trang nhật ký hoạt động và hồ sơ minh chứng từ bản Git `cc014201b`.
- Khôi phục ánh xạ khoa–bộ môn, cấp/thu hồi phân công Trưởng khoa và Trưởng bộ môn, bộ lọc khóa sinh viên và tổng quan khoa trên Bảng điều khiển.
- Báo cáo quản lý dùng phân công tường minh và phạm vi khoa của bản cũ. Capability `view` ở cấp hệ thống của vai trò khác không thay thế cho phân công bộ môn. Admin và tài khoản được cấp `viewall` vẫn có phạm vi toàn trường.
- Giữ nguyên quyền của các trang nhật ký hoạt động/minh chứng do bản Git đặt ra: minh chứng dành cho quản trị; nhật ký có phạm vi giảng viên theo code hiện có. Không cấp thêm quyền sửa điểm, sửa khóa học hoặc quản trị hệ thống cho các vai trò quản lý khoa/bộ môn.
- Giữ nguyên module `local_mytlu` 0.4.0, Windows runner và cấu hình token mã hóa. Không tạo tài khoản mới.

## Tổng quan và hiệu năng

- Token đã lưu được dùng để gọi GET đọc lịch học kỳ. Đã đọc được 16 học kỳ. Không ghi lên myTLU và không xin token bằng client secret trong lượt triển khai này.
- Học kỳ I năm 2026–2027 theo API: 31/08/2026–17/01/2027. Học kỳ II: 18/01/2027–27/06/2027.
- Khoảng ngày nhập tay được giữ nguyên; từ 01/08 đến 31/10/2026 vẫn được truy vấn đầy đủ. Tổng quan chọn phạm vi năm học khi xem khoảng ngày, thay vì bị cố định vào học kỳ hiện tại.
- Nếu chưa có lịch API, vẫn chọn được phạm vi năm học Moodle được phép xem. Trang tổng quan không gọi API trong mỗi lần tải.
- Nhãn học kỳ ưu tiên lịch đào tạo đã lưu. Khoảng mặc định chỉ tính tới thời điểm hiện tại, tránh kéo theo ngày kết thúc khóa học sai lệch tới cuối năm 2027.
- Tra vai trò theo các context trước rồi tổng hợp log bằng danh sách lớp, chia nhóm tối đa 500. Không nối điều kiện kế thừa context vào từng dòng của bảng log hơn 53 triệu bản ghi. Chi tiết hoạt động giảng viên chỉ tính cho các lớp trên trang đang xem.
- Đếm người duy nhất qua nhiều lớp/ngày, tổng lượt xem và chuỗi theo ngày dùng cùng phạm vi. Xuất danh sách hoạt động dùng cùng bản đồ vai trò, không còn dùng truy vấn log/role/path nặng cũ.
- Cache tổng quan tách theo người xem và dấu vết phạm vi được phép, tránh dùng chung số liệu giữa hai người có quyền khác nhau.

## Điểm vào

| Chức năng | URL |
|---|---|
| Quản lý khoa và bộ môn | http://127.0.0.1:8082/local/deptdashboard/managegroups.php |
| Phân công Trưởng bộ môn | http://127.0.0.1:8082/local/deptdashboard/manageheads.php |
| Báo cáo bộ môn | http://127.0.0.1:8082/local/deptdashboard/index.php |
| Lịch học kỳ đào tạo | http://127.0.0.1:8082/local/deptdashboard/calendar.php |
| Nhật ký hoạt động của bản Git | http://127.0.0.1:8082/local/deptdashboard/logs.php |
| Hồ sơ học tập và minh chứng | http://127.0.0.1:8082/local/deptdashboard/records.php |
| Đối chiếu và ghi danh API | http://127.0.0.1:8082/local/mytlu/bulk.php |
| Cấu hình đồng bộ định kỳ | http://127.0.0.1:8082/local/mytlu/schedule.php |
| Nhật ký xử lý đồng bộ | http://127.0.0.1:8082/local/mytlu/logs.php |

Mục Kết nối myTLU trong menu Báo cáo dẫn về module đồng bộ đã có, dùng chung đầu mối vận hành. Trang Lịch học kỳ cho quản trị đọc lại lịch bằng token mã hóa sẵn có.

## Kiểm tra

- 11 kiểm tra hồi quy trên dữ liệu giả đạt: phạm vi lớp/giảng viên, người học duy nhất, loại lượt xem của giảng viên khỏi KPI sinh viên, phân ngày qua nửa đêm, tổng biểu đồ, CSV, từ chối lớp ngoài phạm vi, không tạo tài khoản và hoàn tác dữ liệu thử.
- Kiểm tra ba tài khoản Trưởng khoa trả về đúng 6, 6 và 7 bộ môn. Sáu tài khoản Trưởng bộ môn trả về đúng 2, 1, 1, 1, 1 và 1 bộ môn, khớp logic cũ.
- Bảng điều khiển Trưởng khoa dựng được tổng quan riêng. Các trang quản lý, lịch học kỳ, nhật ký và sáu thẻ minh chứng dựng được trong ngữ cảnh quyền phù hợp.
- Báo cáo Mác–Lênin 130 lớp đo khoảng 11 giây trên local; khoảng tháng 8–10/2026 đo khoảng 6 giây. Tổng quan toàn học kỳ 2.564 lớp cho khoảng tháng 8–10 đo khoảng 20–28 giây ở lần tính đầu. Khoảng mặc định tới ngày hiện tại đo khoảng 36 giây ở lần tính đầu. Đây là thời gian đo tại máy local, không phải cam kết tốc độ cho mọi phạm vi dữ liệu.
- Không tăng ngưỡng timeout Apache/PHP để che lỗi.
- Kiểm tra trang bằng PHP/Moodle và HTTP. Công cụ điều khiển giao diện Windows không khởi chạy được do lỗi `CreateProcessWithLogonW failed: 3`.

## Mã nguồn và sao lưu

- Nguồn ghép: `D:\LMS\moodle53-update-20261222`, nhánh local `codex/hybrid-management-20261223`.
- Bản chạy: `D:\LMS\Moodle3113Stage\moodle-5.3-release\public`.
- Sao lưu trước ghép: `D:\LMS\Moodle3113Stage\backups\before-hybrid-20261223`.
- Bản sao lưu CSDL nén đã kiểm tra checksum: `D:\LMS\Moodle3113Stage\backups\before-hybrid-20261223.bak`.
- Khi triển khai, đã đối chiếu giữ nguyên 40.629 tài khoản, 11.069 khóa học, 191.172 ghi danh, 191.229 gán vai trò và 8 liên kết lớp myTLU. Nội dung phân công khoa/bộ môn và token mã hóa được kiểm tra không đổi.
- Chưa triển khai các phần API đề cương, công thức điểm hoặc gửi điểm về đào tạo.

Lượt xem trước sau triển khai #21 thành công: 8/8 lớp, 427 lượt đã có, 0 ghi danh dự kiến mới, 0 tài khoản mới, 0 mục bỏ qua và 0 lỗi. Lịch Windows đã bật lại. Kiểm tra cuối xác nhận số lượng nghiệp vụ, nội dung phân công và token mã hóa giữ nguyên; code module API cũ không đổi tệp nào.
