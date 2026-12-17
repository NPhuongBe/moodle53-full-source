# Đăng nhập Microsoft TLU cho Moodle 5.3

Plugin `auth_tlusso` chuyển chức năng đăng nhập Microsoft của plugin WordPress TLU SSO sang Moodle. Cài thư mục `tlusso` vào `public/auth/`, chạy trang Notifications hoặc `php admin/cli/upgrade.php --non-interactive`, sau đó bật **TLU Microsoft SSO** trong **Site administration → Plugins → Authentication → Manage authentication**.

## Cấu hình Microsoft Entra ID

1. Tạo App Registration, chọn **Single tenant** và nền tảng **Web**.
2. Với môi trường local đang có, đặt Redirect URI là `http://localhost:8082/auth/tlusso/callback.php`. Mở Moodle bằng `http://localhost:8082` để cookie phiên và callback cùng hostname. Site dữ liệu mẫu dùng `http://localhost:8083/auth/tlusso/callback.php`, có thể thêm URI này trong cùng ứng dụng.
3. Trong API permissions, thêm **Microsoft Graph → Delegated permissions → User.Read**. Thực hiện consent theo thiết lập của tenant.
4. Tạo client secret. Điền **Value**, Application (client) ID và Directory (tenant) ID vào thiết lập plugin. Secret ID không phải giá trị dùng để đăng nhập.
5. Khi triển khai production, thêm callback HTTPS theo địa chỉ site thật, ví dụ `https://lms.example.edu.vn/auth/tlusso/callback.php`, và dùng thông tin ứng dụng dành cho production.

Plugin sử dụng Authorization Code và PKCE S256. Callback kiểm tra state một lần, hạn 10 phút và gắn với session Moodle. Danh tính được đọc từ Microsoft Graph `/me` qua access token của người dùng. Plugin xác định miền từ `userPrincipalName` và lưu liên kết theo Tenant ID cùng Microsoft Object ID. Token được dùng trong bộ nhớ cho yêu cầu callback.

## Liên kết tài khoản cũ

Mặc định, người dùng đăng nhập Moodle bằng phương thức hiện có, mở `/auth/tlusso/link.php`, rồi xác thực Microsoft để liên kết. Mỗi người có một liên kết cho mỗi tenant. Quản trị viên cũng dùng luồng này.

Quản trị viên có thể bật đối chiếu tự động bằng email duy nhất, hoặc email/mã sinh viên với `mdl_user.idnumber`. Chỉ bật khi đã kiểm tra quyền chỉnh sửa các trường này, tính duy nhất và quyền quản lý tài khoản Microsoft của trường. Nếu email và mã sinh viên trỏ tới hai tài khoản khác nhau, plugin báo xung đột. Tài khoản bị khóa, chưa xác nhận, đã xóa hoặc tắt xác thực sẽ bị từ chối. Tài khoản Moodle đã liên kết giữ nguyên ID và phương thức xác thực cũ.

Tùy chọn tạo mới mặc định tắt. Khi bật, plugin tạo tài khoản có `auth=tlusso` cho danh tính chưa có tài khoản phù hợp, với tên đăng nhập nội bộ từ mã định danh Microsoft. Sinh viên được nhận diện qua miền `e.tlu.edu.vn`, cán bộ qua miền `tlu.edu.vn`. Vai trò giảng dạy và ghi danh khóa học được quản lý bằng cơ chế Moodle. Quyền quản trị cần được gán bởi quản trị viên Moodle.

## Phạm vi chuyển đổi

Chức năng đã triển khai gồm đăng nhập Microsoft, liên kết tài khoản, giới hạn miền, tùy chọn đối chiếu tài khoản/tạo mới và tích hợp xuất/xóa liên kết qua Privacy API của Moodle. Phiên đăng nhập và log đăng nhập do Moodle quản lý. Đăng xuất Moodle kết thúc phiên Moodle, phiên Microsoft có thể vẫn còn trên trình duyệt.

Các màn hình thành viên, phê duyệt, shortcode và WordPress roles trong bản gốc cần được thiết kế riêng nếu đưa vào quy trình quản lý đào tạo. Plugin dùng tài khoản, trạng thái khóa và phân quyền sẵn có của Moodle.

## Kiểm tra local

Kiểm tra liên kết tới đúng user ID cũ, tài khoản bị khóa, miền ngoài TLU, mã sinh viên/email trùng, state sai/hết hạn/dùng lại, PKCE và tạo tài khoản mới. Đăng nhập Microsoft thật cần App Registration và tài khoản của trường. Callback local phải được mở bởi trình duyệt đã khởi tạo đăng nhập, trên cùng máy đang chạy Moodle.

### Chẩn đoán kết nối Microsoft

Lỗi trao đổi token hoặc gọi Graph hiển thị bước xử lý, mã HTTP, mã cURL và mã AADSTS nếu Microsoft trả về. Log máy chủ chỉ ghi các mã chẩn đoán này; không ghi token, client secret hoặc nội dung phản hồi của Microsoft.

Nếu gặp `cURL 60` trên Windows, cấu hình CA bundle tin cậy cho PHP (`curl.cainfo`, `openssl.cafile`) rồi khởi động lại PHP, hoặc dùng tệp CA bundle chuẩn của Moodle tại `$CFG->dataroot/moodleorgca.crt`. Chỉ dùng các chứng chỉ gốc đã được quản trị viên tin cậy. Plugin luôn xác minh chứng chỉ HTTPS khi kết nối Microsoft.

Tham khảo [Microsoft authorization code flow](https://learn.microsoft.com/en-us/entra/identity-platform/v2-oauth2-auth-code-flow) và [Graph Get user](https://learn.microsoft.com/en-us/graph/api/user-get).
