# Kết nối myTLU trên Moodle 5.3 local

Bản thử nghiệm 0.7.0 cung cấp trang quản trị đọc dữ liệu, đồng bộ từng lớp, đối chiếu/ghi danh nhiều lớp, đồng bộ định kỳ, nhật ký xử lý, công thức mẫu áp dụng nhiều lớp, xem trước DQT và gửi thử tới bộ nhận giả lập local. API myTLU luôn dùng GET, Gateway cố định theo tài liệu của trường. Bộ nhận giả lập riêng dùng POST trên 127.0.0.1:8082. Tác vụ định kỳ chỉ bổ sung ghi danh bằng tài khoản và khóa học đã có trong Moodle local.

## Gửi thử DQT tới bộ nhận giả lập trên local

Từ trang công thức của lớp đã lưu ghép cột, bấm **Gửi thử DQT tới bộ nhận local / xem gói điểm**. Với lớp 65ANM có thể mở trực tiếp [Gửi thử local](http://127.0.0.1:8082/local/mytlu/mock.php?courseid=12393).

1. Chọn các sinh viên đủ điểm, tối đa 200 mỗi gói. Sinh viên thiếu điểm, điểm tạm tính, nguồn cần rà soát hoặc mã sinh viên thiếu/trùng không được gửi. Bảng có tìm theo mã/họ tên và ô chọn tất cả các dòng đang hiển thị.
2. Chọn phản hồi giả lập: nhận thành công, tất cả điểm đã khóa, xen kẽ thành công/khóa, hoặc lỗi máy chủ HTTP 503.
3. Bấm **Xem trước gói điểm gửi thử**. Trang lưu bản chụp JSON, chưa gọi bộ nhận. Gói có mã yêu cầu riêng, lớp Moodle, phiên bản công thức, mã sinh viên, định danh Moodle và DQT. Không có token, email, hồ sơ hoặc các điểm nguồn. Trường tham chiếu đào tạo chưa biết để `null`; đây là định dạng mock riêng, chưa phải hợp đồng API nhận điểm chính thức.
4. Kiểm tra JSON rồi bấm **Gửi thử tới bộ nhận local**. Trình duyệt POST tới địa chỉ cố định `http://127.0.0.1:8082/local/mytlu/mock_receive.php`, dùng phiên đăng nhập Moodle và sesskey. Không có ô cấu hình URL và không thực hiện yêu cầu mạng tới máy chủ đào tạo.
5. Xem mã HTTP, số chấp nhận/từ chối và JSON phản hồi. Bấm **Tải lại nhật ký gói này** để xem kết quả từng sinh viên và lịch sử gọi. Có thể bấm **Gửi lại cùng gói để kiểm tra chống trùng**: trả lại đúng phản hồi cũ, không ghi lại dữ liệu nhận.

Trước lần nhận đầu, máy chủ kiểm tra lại nguồn điểm, công thức và phạm vi danh sách. Nếu đổi sau khi xem JSON, gói bị từ chối HTTP 409 và cần tạo gói mới. HTTP 200 có thể gồm các sinh viên bị từ chối do khóa điểm giả lập; xem kết quả theo từng người.

Chỉ người có quyền xem và quản lý bảng điểm của lớp được thao tác. Người gửi xem các gói của mình, admin xem các gói của lớp; chi tiết gói còn kiểm tra lại phạm vi nhóm, ghi danh và quyền xem điểm ẩn của giảng viên. Bộ nhận chỉ cho kết nối loopback, từ chối thiếu phiên đăng nhập, thiếu sesskey hoặc sửa JSON sau khi xem trước.

Ba bảng `local_mytlu_mockrun`, `local_mytlu_mockmark`, `local_mytlu_mocktry` lưu bản chụp, điểm đã nhận giả lập và nhật ký phản hồi riêng trong CSDL local. **Không ghi vào bảng điểm Moodle, không tạo tài khoản/ghi danh và không gửi điểm tới hệ thống đào tạo thật.** Nhật ký có mã sinh viên và DQT, chỉ hiển thị cho người được phép. Kiểm thử giả lập không xác nhận khả năng nhận điểm của phần mềm đào tạo; cần API kiểm thử thật cho bước đó.

Kiểm tra bằng `php local_mytlu/tests/mock_rollback.php --run-local-rollback`, `php local_mytlu/tests/mock_ui_rollback.php <candidates|payload|receiver|csrf|external|student|method>` và `node local_mytlu/tests/mock_ui_smoke.cjs`. Dữ liệu lớp/điểm của fixture nằm trong giao dịch hoàn tác, dùng tài khoản có sẵn; bài thử JavaScript dùng DOM/fetch giả và không có kết nối mạng thật.

## Admin cấu hình công thức mẫu và áp dụng nhiều lớp

1. Mở [Quản lý công thức mẫu](http://127.0.0.1:8082/local/mytlu/templates.php), bấm **Tạo công thức mẫu**. Nhập tên, các thành phần và trọng số tổng đúng 100%, thang kết quả, cách làm tròn và xử lý điểm trống. Lưu mẫu theo quy định của đơn vị đào tạo; hệ thống không tự đặt trọng số cho lớp thật.
2. Mở [Áp dụng mẫu cho nhiều lớp](http://127.0.0.1:8082/local/mytlu/template_apply.php). Lọc theo danh mục (gồm danh mục con), tên/mã lớp hoặc ID. Chọn mẫu và các lớp, có ô chọn tất cả trên trang, tối đa 100 lớp/trang.
3. Bấm **Xem trước danh sách áp dụng**, kiểm tra tên mẫu/phiên bản và từng lớp rồi **Xác nhận áp dụng**. Chỉ lưu mẫu cho lớp, chưa tự chọn nguồn điểm. Áp dụng lại cùng phiên bản giữ nguyên ghép cột và không tạo nhật ký trùng. Nếu lớp thay đổi giữa hai bước, hệ thống yêu cầu xem trước lại thay vì áp dụng một phần.
4. Giảng viên mở [Công thức điểm quá trình](http://127.0.0.1:8082/local/mytlu/formula.php), chọn lớp, ghép mỗi thành phần với cột điểm Moodle rồi **Xem trước** hoặc **Lưu ghép cột theo mẫu**. Trọng số, thành phần, thang điểm và cách tính do mẫu quyết định, được kiểm tra cả phía máy chủ.

Mẫu đã được admin áp dụng cho lớp sẽ cố định lựa chọn của lớp đó. Lớp chưa được admin áp dụng có thể để giảng viên chọn một mẫu đang hoạt động. Giảng viên phải có quyền quản lý bảng điểm tại lớp để lưu ghép cột; người chỉ có quyền xem không được thay đổi cấu hình. Không cấp thêm quyền cho khoa/bộ môn.

Chỉnh mẫu luôn tạo phiên bản mới, không tự đổi các lớp đang dùng phiên bản trước. Muốn nâng phiên bản, admin xem trước và áp dụng lại cho các lớp cần đổi; ghép cột cũ được giữ để đối chiếu nhưng phải ghép/lưu theo phiên bản mới trước khi tính tiếp. Ngừng cho chọn mới một mẫu vẫn giữ các phiên bản đang dùng cho những lớp đã áp dụng hoặc đã lưu ghép cột.

Lịch sử chỉnh mẫu và nhật ký áp dụng có trên hai trang quản trị. Các bảng `local_mytlu_tpl`, `local_mytlu_tplver`, `local_mytlu_tplcourse`, `local_mytlu_tplaudit` chỉ chứa quy tắc, liên kết lớp và người/thời điểm xử lý, không chứa điểm sinh viên. **Không tạo tài khoản, ghi danh, ghi điểm vào bảng điểm hay gửi điểm về hệ thống đào tạo trong chức năng công thức mẫu.**

## Công thức và xem trước điểm quá trình

Mở [Công thức điểm quá trình](http://127.0.0.1:8082/local/mytlu/formula.php). Có liên kết từ trang đồng bộ, trang quản trị bộ môn và menu quản trị của lớp có quyền xem bảng điểm.

1. Tìm lớp theo tên, mã khóa học hoặc ID Moodle. Khi chưa tìm kiếm, quản trị viên thấy các lớp đã liên kết API hoặc có công thức; giảng viên thấy các lớp mình có quyền xem bảng điểm.
2. Giảng viên chọn mẫu và ghép nguồn cho từng thành phần. Admin còn có thể thiết lập riêng trọng số cho lớp chưa được áp dụng mẫu. Mỗi công thức tối đa 20 thành phần, tổng đúng 100%. Không dùng tổng điểm toàn khóa học hoặc chọn trùng nguồn. Tổng nhóm điểm không được chọn cùng cột con; nguồn tổng nhóm chỉ dành cho người có quyền xem điểm ẩn để tránh suy ra điểm ngoài quyền xem.
3. Thang kết quả 10 hoặc 100, số chữ số thập phân 0–4 và cách xử lý điểm trống lấy từ mẫu; admin có thể chỉnh khi cấu hình riêng cho lớp chưa áp dụng mẫu. Mặc định chưa trả kết quả khi thiếu điểm; hai lựa chọn tạm tính là coi trống bằng 0 hoặc phân bổ lại trọng số cho phần đã có. Điểm 0 khác điểm trống.
4. Bấm **Xem trước điểm quá trình** để thử cấu hình chưa lưu. Bấm **Lưu công thức cho lớp** để lưu phiên bản cấu hình, người lưu và thời điểm. Khi mở lại, trang tính từ điểm hiện tại. Không tự đặt trọng số cho bất kỳ lớp thật nào.

Mỗi nguồn được quy đổi: `(điểm − điểm tối thiểu) / (điểm tối đa − điểm tối thiểu) × thang kết quả`. Cộng theo trọng số và chỉ làm tròn kết quả cuối. Điểm tính từ `grade_grades.finalgrade` nên sử dụng giá trị cuối hiện có, kể cả điểm đã được giảng viên ghi đè hợp lệ trên Moodle.

Chỉ lấy sinh viên có vai trò trong bảng điểm và ghi danh đang có hiệu lực; tài khoản bị dừng và ghi danh hết hạn/bị dừng không được đưa vào. Lớp dùng nhóm riêng được giới hạn theo nhóm của người xem nếu người đó không có quyền xem tất cả nhóm. Mỗi trang tối đa 50 sinh viên. Điểm bị miễn/loại khỏi cột, bị ẩn ngoài quyền xem, vượt thang hoặc nguồn đang chờ Moodle tính lại sẽ bị đánh dấu **Cần rà soát**, không âm thầm quy về 0. Đổi thang hoặc xóa nguồn khiến công thức cũ cần được kiểm tra/lưu lại.

Quyền xem dùng `moodle/grade:viewall`; lưu còn cần `moodle/grade:manage` tại lớp. Không cấp thêm quyền cho trưởng khoa/trưởng bộ môn. Cấu hình lưu tại `local_mytlu_formula`, lịch sử tại `local_mytlu_formver`, không lưu bản sao điểm sinh viên. Khóa theo lớp và kiểm tra phiên bản ngăn ghi đè cấu hình đã được người khác cập nhật.

**Phần này không gọi myTLU, không ghi cột điểm/điểm sinh viên, không tính lại bảng điểm và không gửi điểm về hệ thống đào tạo.** Công thức này tính DQT nội bộ từ hoạt động Moodle; tỷ lệ DQT trong điểm tổng kết học phần là quy định khác của đơn vị đào tạo. Nếu chưa có cột chuyên cần/bài tập/kiểm tra, cần chuẩn bị chúng qua cấu trúc bảng điểm Moodle trước.

## Đồng bộ định kỳ trên local

Mở [Cấu hình đồng bộ định kỳ](http://127.0.0.1:8082/local/mytlu/schedule.php) bằng tài khoản quản trị. Có liên kết từ trang kiểm tra từng lớp và trang hàng loạt.

- Đã bật lịch mỗi giờ, phút 0, học kỳ `1_2026_2027`, danh mục Moodle 127 và các danh mục con. Mặc định chỉ xử lý các lớp đã lưu liên kết, hiện có 8 lớp. Muốn mở rộng, quản trị viên có thể đổi phạm vi sang các lớp đối chiếu được duy nhất trong danh mục.
- Lịch cụ thể sửa tại liên kết `Chỉnh lịch trong Tác vụ theo lịch của Moodle`. Trạng thái bật/tắt quản lý tại trang cấu hình của plugin.
- Có nút xếp lượt xem trước và nút xếp lượt đồng bộ ngay. Bộ chạy Windows nhận hàng đợi trong vòng khoảng 5 phút khi máy hoạt động. Có thể đóng trình duyệt sau khi xếp lượt.
- Tác vụ chỉ lấy danh sách mã sinh viên từ lớp học phần, không gọi API hồ sơ Student. Không tạo tài khoản hoặc khóa học, không hủy ghi danh và không kích hoạt lại ghi danh đã bị dừng. Tài khoản chưa tồn tại được bỏ qua và ghi số lượng cùng lý do.
- Token dùng cho chạy nền được mã hóa bằng `core\encryption` của Moodle và lưu phía máy chủ. Ô cập nhật token luôn trống. Để trống khi lưu cấu hình sẽ giữ token đã lưu. Có thể xóa token sau khi tắt định kỳ. Cần bảo vệ cả CSDL và khóa mã hóa trong Moodledata.
- Chưa tự gia hạn token vì không có client secret. Khi token hết hạn hoặc bị thu hồi, lấy access token mới từ quản trị viên rồi cập nhật trên trang cấu hình. Thời hạn đọc từ JWT chỉ để hiển thị/kiểm tra sớm; Gateway xác thực quyền truy cập thật.

Windows Scheduled Task `Moodle53-myTLU-sync-local` gọi `D:\LMS\Moodle3113Stage\Run-Mytlu-Scheduled.ps1` mỗi 5 phút và khi đăng nhập Windows. Script chỉ kiểm tra hàng đợi và lịch của plugin myTLU, không chạy cron chung hay các tác vụ Moodle khác. Lịch đồng bộ thực tế vẫn là mỗi giờ theo Moodle. Máy cần bật, người dùng Windows đã đăng nhập, SQL Server và mạng hoạt động. Không lưu mật khẩu Windows và không tự đánh thức máy đang ngủ.

Các tệp triển khai:

- `Run-Mytlu-Scheduled.ps1`: chạy `local/mytlu/cli/tick.php` bằng PHP 8.3 với đúng php.ini. Nhật ký kỹ thuật tại `D:\LMS\Moodle3113Stage\logs\mytlu-runner.log`, xoay tệp khi vượt khoảng 1 MB.
- `Install-Mytlu-Schedule.ps1`: đăng ký tác vụ Windows cho người dùng đang đăng nhập. Chỉ chạy bản đã chép cạnh runner trong thư mục staging.
- Muốn dừng lịch tự động: bỏ chọn `Bật đồng bộ định kỳ` rồi lưu trên giao diện. Muốn dừng cả bộ nhận hàng đợi: tắt task Windows bằng Task Scheduler. Tắt lịch tự động không hủy những lượt đã xếp hàng thủ công.

## Nhật ký xử lý

Mở [Nhật ký xử lý](http://127.0.0.1:8082/local/mytlu/logs.php). Lọc theo trạng thái hoặc ID khóa học, bấm số lượt để xem kết quả từng lớp. Các lượt định kỳ/theo yêu cầu ghi một bản tổng; thao tác xem trước hoặc ghi danh từng lớp trên giao diện ghi theo từng lớp.

Nhật ký có chế độ xem trước/đồng bộ, thời gian, trạng thái, số lớp, ghi danh mới hoặc dự kiến, đã có, tài khoản mới hoặc dự kiến, số chưa xử lý và lý do tổng hợp. Hai chế độ được phân biệt rõ để không hiểu số dự kiến là số đã ghi danh thật. Tác vụ định kỳ luôn có số tài khoản mới bằng 0. Các bảng nhật ký riêng không lưu token, email, hồ sơ hoặc mã sinh viên. Thông tin nghiệp vụ lớp và ID khóa học được lưu để đối chiếu.

Mặc định giữ nhật ký 30 ngày, có thể đổi trên trang cấu hình. Bản ghi đã hoàn tất quá hạn được dọn bởi bộ chạy local. Lượt chạy bị gián đoạn quá một ngày được đánh dấu riêng. Moodle vẫn có nhật ký và bộ nhớ đệm tiêu chuẩn.

## Đối chiếu và ghi danh hàng loạt

Mở `http://127.0.0.1:8082/local/mytlu/bulk.php` hoặc bấm nút hàng loạt từ trang kiểm tra từng lớp.

1. Dán token, chọn mã học kỳ và đúng danh mục học kỳ trên Moodle. Mặc định là học kỳ I năm học 2026–2027 nếu tìm thấy danh mục tương ứng duy nhất.
2. Bấm `Đối chiếu toàn học kỳ`. Trình duyệt đọc từng trang API, kiểm tra đủ tổng bản ghi rồi mới ghép với Moodle trong danh mục đã chọn và các danh mục con.
3. Bảng mặc định chỉ hiện lớp `Đã khớp với Moodle` và có sinh viên, đưa các lớp chọn được lên trước. Dùng bộ lọc để xem lớp chưa khớp hoặc cần kiểm tra. Tìm theo tên/mã lớp hoặc nhập danh sách ID Moodle cách nhau bằng dấu phẩy. Bấm `Chọn các lớp đang hiển thị` hoặc tích ô riêng. Bộ đếm hiển thị số lớp đã chọn, kể cả các lớp đang nằm ngoài bộ lọc. Có nút bỏ chọn tất cả và bộ lọc chỉ xem lớp đã chọn.
4. Có thể bấm `Xem trước ghi danh các lớp đã chọn` để xem tổng sinh viên còn thiếu, đã có và chưa xử lý theo từng lớp.
5. Bấm `Ghi danh các lớp đã chọn` để bổ sung. Nút chỉ bật khi đã chọn ít nhất một lớp, và nhãn nút hiển thị số lớp đã chọn. Quá trình chạy lần lượt từng lớp và hiển thị tiến độ. Dừng sau lớp đang xử lý khi gặp lỗi hoặc khi người dùng bấm dừng. Các lớp hoàn tất được giữ nguyên, có thể chạy lại mà không nhân đôi ghi danh.

Chế độ hàng loạt luôn yêu cầu khóa học đích đã tồn tại, không tạo khóa học mới. Mặc định chỉ dùng tài khoản Moodle đã có. Chỉ tạo tài khoản còn thiếu nếu người quản trị chủ động bật tùy chọn đó. Không gửi email tự động, không hủy ghi danh và không khôi phục ghi danh đã bị dừng.

### Cách ghép

- Ưu tiên liên kết `dtsUuidKey` đã lưu trong phạm vi học kỳ được chọn.
- Dùng mã lớp khớp duy nhất với shortname hoặc idnumber của Moodle.
- Dùng tên và nhóm lớp khớp duy nhất sau khi chuẩn hóa Unicode, khoảng trắng, dấu cộng, dấu gạch ngang kiểu chữ và bỏ đúng ký hiệu học kỳ như `-1-26` ở cuối tên trước nhóm lớp. Không bỏ dấu tiếng Việt, nhóm lớp hoặc tên ngành để tìm gần đúng.
- Đọc toàn bộ danh mục nguồn để phát hiện mã/tên trùng. Trường hợp mã trùng vẫn có thể ghép nếu tên đầy đủ xác định được duy nhất một cặp và không có khóa học cạnh tranh.
- Chặn nhiều lớp API cùng nhận một khóa Moodle, khóa đã liên kết với lớp khác, và liên kết nằm ngoài phạm vi đã chọn.
- Các lớp chưa ghép hoặc có nhiều ứng viên cần đối chiếu riêng. Không tự chọn theo tên gần giống hoặc chỉ theo mã học phần.

Bảng ghép chỉ lưu tạm thông tin lớp/khóa học trong phiên Moodle, được thay thế khi chạy đối chiếu mới. Token dán trên trang hàng loạt chỉ dùng cho yêu cầu của trang, không lưu vào phiên máy chủ, CSDL hoặc browser storage. Token được lưu riêng cho chạy nền chỉ khi cấu hình đồng bộ định kỳ, theo cơ chế mã hóa nêu trên. Không lưu hồ sơ sinh viên trong bảng ghép. Trước khi ghi danh mỗi lớp, plugin đọc lại lớp và danh sách sinh viên, kiểm tra thông tin lớp/khóa học chưa thay đổi và phạm vi vẫn đúng.

Giới hạn kỹ thuật của trang là 20.000 lớp mỗi lần đối chiếu, 100 lớp trên một trang API. Nếu API lỗi ở giữa quá trình đọc, chưa tạo bảng ghép mới. Nếu lỗi trong quá trình áp dụng, dừng ở lớp lỗi và giữ các lớp đã hoàn tất.

## Sử dụng

1. Đăng nhập Moodle bằng tài khoản quản trị tại `http://127.0.0.1:8082`.
2. Mở `http://127.0.0.1:8082/local/mytlu/index.php`, hoặc vào Quản trị hệ thống > Plugin > Plugin cục bộ > Kết nối đào tạo myTLU.
3. Dán access token vào ô mật khẩu. Chọn học kỳ và nội dung kiểm tra.
4. Đọc lớp học phần để lấy `dtsUuidKey`. Sau đó chọn đọc sinh viên, nhập khóa này và dán token lại.
5. Mỗi trang lớp học phần tối đa 100 bản ghi. Thay số trang và gửi lại để đọc trang tiếp theo.

## Tạo lớp và ghi danh

1. Điền học kỳ và khóa `dtsUuidKey` của lớp.
2. Nếu lớp đã có trong Moodle, điền ID khóa học vào ô tương ứng. Nếu chưa có, giữ giá trị 0. Không tự liên kết theo mã lớp vì mã có thể trùng.
3. Chọn `Xem trước tạo lớp và ghi danh` để kiểm tra tài khoản nào được tái sử dụng, tạo mới hoặc chưa xử lý.
4. Chọn `Đồng bộ lớp và ghi danh vào Moodle`, nhập lại token và bấm `Thực hiện` để áp dụng.
5. Mở liên kết khóa học hoặc danh sách người tham gia trong kết quả.

Khóa học mới được đặt trong danh mục `Đồng bộ myTLU / <học kỳ>`, mặc định ẩn. Có thể bật ô hiển thị khóa mới trước khi đồng bộ. Khóa có sẵn được giữ nguyên nội dung và trạng thái hiển thị.

Đối chiếu tài khoản bằng mã sinh viên qua username hoặc idnumber trên Moodle local. Mã có chữ được so sánh không phân biệt hoa/thường, phù hợp quy tắc username viết thường của Moodle. Mã khác ký tự hoặc khác chữ số vẫn bị coi là mâu thuẫn. Mâu thuẫn định danh sẽ dừng lượt đồng bộ. Tài khoản chưa đủ họ tên hoặc email để tạo mới được liệt kê trong kết quả. Tài khoản đã khóa, ghi danh hết hạn hoặc bị dừng được giữ nguyên. Không xóa tài khoản, lớp hoặc hủy ghi danh.

Tài khoản mới dùng xác thực manual, tên đăng nhập là mã sinh viên, mật khẩu ngẫu nhiên riêng và buộc đổi khi đăng nhập. Plugin không gửi mật khẩu hoặc email. Quản trị viên cần thiết lập mật khẩu hoặc quy trình khôi phục/SSO trước khi bàn giao tài khoản mới. Tài khoản đã có giữ nguyên xác thực và mật khẩu.

Một bảng ánh xạ khóa lớp với courseid và ràng buộc duy nhất ngăn tạo trùng khi chạy lại. Các thay đổi một lớp nằm trong cùng giao dịch CSDL. Khóa đồng bộ ngăn hai lượt của plugin chạy đồng thời. Ghi danh sử dụng API chuẩn và vai trò student của Moodle.

Token nhập trên trang kiểm tra từng lớp chỉ dùng cho yêu cầu đó. Token chạy nền lưu mã hóa riêng theo cấu hình định kỳ. Hai chế độ đọc và xem trước không ghi vào các bảng nghiệp vụ, có thể ghi nhật ký tổng hợp. Chế độ đồng bộ thủ công có chức năng tạo tài khoản/khóa học khi được chọn, còn tác vụ định kỳ luôn chỉ dùng tài khoản/khóa đã có. Moodle có nhật ký, bộ nhớ đệm và phiên đăng nhập tiêu chuẩn. Không bật ghi nội dung POST tại web server hoặc proxy.

API Student trả toàn bộ hồ sơ. Chế độ xem danh sách chỉ giữ mã sinh viên, họ tên và trạng thái có email. Chế độ đồng bộ thủ công lấy thêm email và thành phần họ tên để tạo tài khoản nếu cần. Các trường hồ sơ còn lại bị loại bỏ. Tác vụ định kỳ không lấy hồ sơ này. Nội dung quản trị chỉ dành cho quyền `moodle/site:config`; thao tác đồng bộ còn kiểm tra quyền Moodle tương ứng. Không tự nhận diện client secret và không xin token mới. Máy chủ API quyết định token có hợp lệ và đủ quyền hay không.

Trên Windows, plugin dùng kho chứng chỉ đáng tin cậy của hệ điều hành khi libcurl hỗ trợ `CURLSSLOPT_NATIVE_CA`. Xác minh chứng chỉ và tên máy chủ luôn được bật. Cấu hình TLS toàn cục của Moodle không bị thay đổi.

## Các giới hạn

- Học kỳ mặc định `1_2026_2027` lấy từ tài liệu tích hợp. Có thể đổi trên biểu mẫu.
- Cờ `isCurrent` chưa nhất quán khi người dùng kiểm tra API. Plugin lọc học kỳ theo mã và hiển thị cờ nguồn.
- Sinh viên được truy vấn theo nhóm tối đa 100 mã. Phản hồi có mã ngoài lớp hoặc bản ghi trùng sẽ bị từ chối.
- Chưa đồng bộ lớp con, giảng viên, đề cương hoặc công thức điểm từ phần mềm đào tạo. Công thức nội bộ, xem trước DQT và gửi thử tới bộ nhận giả lập local đã có; chưa có chức năng ghi/gửi điểm về phần mềm đào tạo thật.
- Đã có đối chiếu toàn học kỳ, ghi danh các lớp đã chọn, đồng bộ định kỳ và nhật ký tổng hợp. Đồng bộ tự động đang giới hạn ở các liên kết đã lưu.
- Chưa tự gia hạn token và chưa có dịch vụ chạy 24/7. Bản local phụ thuộc vào phiên Windows, máy chủ CSDL và kết nối mạng.

## Kiểm tra

Chạy `php local_mytlu/tests/client_smoke.php` để kiểm tra truy vấn, chia nhóm mã sinh viên, thiếu hồ sơ, khóa lớp không khớp và loại bỏ trường nhạy cảm bằng dữ liệu giả. Không gọi API và không cần CSDL.

Chạy `php local_mytlu/tests/bulk_matcher_smoke.php` để kiểm tra ghép lớp. Chạy `node local_mytlu/tests/bulk_ui_smoke.cjs` để kiểm tra phân trang, lựa chọn và dừng khi lỗi trong môi trường HTTP giả. Kiểm thử `sync_rollback.php --run-local-rollback` chỉ dùng cho local đã chỉ định, tạo dữ liệu giả trong một giao dịch và hoàn tác sau khi kiểm tra.

Kiểm tra ô chọn bằng trình duyệt Chromium sẵn có với `node local_mytlu/tests/bulk_browser_smoke.cjs <đường-dẫn-chrome.exe>`. Phép thử dùng hồ sơ trình duyệt riêng, dữ liệu lớp giả và HTTP giả, kiểm tra kích thước/vị trí ô chọn, thao tác bấm, tìm kiếm, chọn nhiều lớp và xem trước. Không dùng phiên đăng nhập thật và không gọi thao tác ghi danh.

Kiểm thử định kỳ `public/local/mytlu/tests/periodic_rollback.php --run-local-rollback` chạy trên đúng bản Moodle local đã chỉ định. Dùng hai tài khoản sinh viên đã tồn tại, tạo khóa/mapping thử trong giao dịch rồi hoàn tác toàn bộ. Kiểm tra xem trước, ghi danh chỉ tài khoản có sẵn, chạy lại không trùng, lỗi Gateway, mã hóa token, hàng đợi và dọn nhật ký. Không gọi myTLU trong bài thử này.

## Gỡ bỏ

Trước khi gỡ, tắt đồng bộ trên giao diện và tắt/xóa Windows Scheduled Task `Moodle53-myTLU-sync-local`. Gỡ plugin `local_mytlu` qua trang quản lý plugin Moodle rồi xóa đúng thư mục `public/local/mytlu`. Bảng ánh xạ, nhật ký và cấu hình/lịch sử công thức của plugin sẽ bị gỡ. Tài khoản, khóa học và ghi danh đã tạo qua API chuẩn vẫn tồn tại. Nếu cài lại, cần liên kết khóa học cũ bằng ID để tránh tạo lại.

Kiểm tra phần DQT: `php local_mytlu/tests/formula_smoke.php` (24 phép kiểm tra số học), `node local_mytlu/tests/formula_browser_smoke.cjs <chrome.exe>` (9 thao tác giao diện trên dữ liệu giả), và `php local_mytlu/tests/formula_rollback.php --run-local-rollback` (25 kiểm tra tích hợp trên đúng local, dùng tài khoản có sẵn, hoàn tác toàn bộ dữ liệu thử). Không gọi API trong các bài thử này. Cột thủ công mới, không có công thức tính và chưa có bất kỳ điểm nguồn/điểm cuối nào được xem là thiếu điểm, kể cả khi Moodle đánh dấu chờ tính lại; chức năng không tự xóa cờ hay tính lại bảng điểm. Nguồn đang chờ tính lại có điểm vẫn bị chặn để rà soát.

Kiểm tra mẫu: `php local_mytlu/tests/templates_rollback.php --run-local-rollback`, `php local_mytlu/tests/templates_ui_rollback.php <mapping|editor|plan|picker>`, `node local_mytlu/tests/templates_browser_smoke.cjs <chrome.exe>`. Các thử nghiệm dùng lớp giả trong giao dịch hoàn tác, tái sử dụng tài khoản giảng viên; không tạo tài khoản và không gọi API đào tạo. Chạy kiểm tra giao diện giảng viên sau khi tắt chế độ bảo trì để kiểm tra đúng luồng đăng nhập lớp. Bộ thử có kiểm tra hoàn tác và phát hiện việc thoát sớm chưa hoàn tất.
