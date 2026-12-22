# LMS Đại học Thủy lợi · Moodle 5.3

Kho mã nguồn này chứa các tùy chỉnh LMS TLU trên Moodle 5.3. Bản thử nghiệm mở tại `http://localhost:8082/` và dùng thư mục `public/` làm web root. Mở `/?redirect=0` để xem trang chủ LMS khi Moodle đang chuyển người dùng đăng nhập sang Bảng điều khiển.

Tác giả các cập nhật LMS trong đợt này là **Nguyễn Hồng Sơn** ([@troll9x](https://github.com/troll9x)).

## Các thay đổi đã triển khai

| Phần | Nội dung |
| --- | --- |
| Nhận diện và điều hướng | Màu xanh, đỏ theo logo TLU. Logo song ngữ mới ở bên trái trang đăng nhập, bên cạnh biểu mẫu. Căn lề trang chủ, danh mục, trang lớp và điều hướng. Dùng chung footer xanh xám cho các trang LMS. Chữ menu vẫn đọc rõ khi rê chuột, bấm giữ rồi kéo ra ngoài, hoặc dùng phím Tab. Giao diện hỗ trợ màn hình nhỏ và chế độ sáng, tối. |
| Trang công khai và tiếng Việt | Trang chủ khách chưa đăng nhập giữ thông tin công khai và đường dẫn đăng nhập. Danh mục và các lớp nổi bật chỉ xuất hiện trong phạm vi đã cấp quyền. Bổ sung chuỗi tiếng Việt cho Moodle, Academi và plugin nội bộ. Tiêu đề mặc định `Topic` hiển thị là `Chủ đề` trong giao diện tiếng Việt. |
| Danh mục khóa học | Thay cây danh mục trên trang chủ và trang danh mục bằng bộ lọc năm học, học kỳ, khóa sinh viên, ngành học và môn học. Mặc định chọn kỳ hiện tại theo lịch myTLU đã tải. Sinh viên thấy lớp đang học và giảng viên thấy lớp được phân công. Có thể tìm môn cũ theo kỳ. Lượt ghi danh hết hạn xuất hiện trong lịch sử với trạng thái tương ứng. Danh mục, tìm kiếm và mở lớp trực tiếp áp dụng phạm vi Moodle. |
| Tổng quan theo bộ môn | Báo cáo theo bộ môn, năm học, học kỳ và khoảng ngày. Có tỷ lệ giảng viên hoạt động, sinh viên tham gia, lớp có giảng viên, lớp đủ ba nhóm tài liệu, tổng lớp, tổng giảng viên, số tệp học liệu, lượt vào lớp và lượt xem tài liệu. Danh sách lớp tự đổi bố cục theo màn hình và mở chi tiết hoạt động, checklist tài liệu tại từng dòng. Có xuất CSV. Trưởng bộ môn xem các danh mục được cấp quyền. Quản trị viên và lãnh đạo được cấp quyền toàn trường có thể xem tổng hợp toàn trường. |
| Dashboard trang chủ và báo cáo bộ môn | Hai trang dùng chung ba thẻ tổng số, hai biểu đồ vành khuyên cho giảng viên và sinh viên có hoạt động, hai thanh tiến độ về phân công và học liệu, cùng hai biểu đồ đường theo thời gian. Trang chủ mặc định dùng học kỳ hiện tại và có bộ lọc `dd/mm/yyyy`. Báo cáo bộ môn dùng phạm vi bộ môn, năm học và học kỳ đã chọn. Khoảng ngày áp dụng cho hoạt động và lượt truy cập. Tổng lớp, phân công và học liệu phản ánh hiện trạng trong phạm vi học kỳ. |
| Nhật ký hoạt động | Tra cứu theo tài khoản, mã sinh viên, email, năm, khoảng ngày, lớp, hoạt động và nhóm sự kiện. Quản trị viên xuất CSV có ID sự kiện và thời điểm kèm múi giờ, đồng thời có thể thêm, sửa và xóa ghi chú riêng. Giảng viên xem hoạt động của mình và hoạt động của sinh viên trong các lớp mình dạy. Thời lượng trên LMS và thời lượng theo lớp là ước tính từ các sự kiện đã ghi nhận. |
| Hồ sơ học tập và minh chứng | Tìm lớp theo tên, mã hoặc ID. Xem sáu nhóm minh chứng về tổ chức dạy học, tham gia của sinh viên, đánh giá, phản hồi, kết quả và hoàn thành. Có báo cáo nguồn cho bài nộp, lượt thi, tiến độ, điểm, phản hồi và lịch sử điểm. CSV minh chứng gồm số liệu theo lớp, theo hoạt động và liên kết để đối chiếu. |
| Microsoft TLU | Plugin `auth_tlusso` hỗ trợ đăng nhập bằng Microsoft Entra cho trường và liên kết với tài khoản Moodle hiện có. Cấu hình OAuth được cấp riêng cho từng môi trường. |
| myTLU | Trang **Kết nối myTLU** cho quản trị viên kiểm tra API, tìm lớp và xem trước danh sách sinh viên kèm lớp quản lý, ngành và trạng thái có email. Moodle dùng lịch học kỳ đã tải và đối chiếu ngành theo các mã lớp quản lý xác nhận được từ myTLU. Kết nối đang ở chế độ đọc và đối soát. Tự động ghi danh, phân công giảng viên và gửi điểm cần thực hiện trong giai đoạn sau. |

## Điểm vào và vận hành

| Trang | Đường dẫn |
| --- | --- |
| Trang chủ | `/?redirect=0` |
| Danh mục khóa học | `/course/index.php` |
| Tổng quan theo bộ môn | `/local/deptdashboard/index.php` |
| Nhật ký hoạt động | `/local/deptdashboard/logs.php` |
| Hồ sơ học tập | `/local/deptdashboard/records.php` |
| Kết nối myTLU | `/local/deptdashboard/mytlu.php` |

- Kiểm thử bản nâng cấp với dữ liệu đã ẩn danh trên staging trước khi triển khai. Sao lưu cơ sở dữ liệu và dữ liệu Moodle, sau đó chạy `php admin/cli/upgrade.php --non-interactive` và `php admin/cli/purge_caches.php` ở môi trường đích.
- Cấu hình riêng `config.php` ở thư mục gốc, cơ sở dữ liệu và `moodledata`. Loader `public/config.php` dẫn vào cấu hình của môi trường từ web root.
- Cấp thông tin xác thực Microsoft và myTLU qua cấu hình riêng trên máy chủ. Lưu token bên ngoài thư mục web và Git. Các công cụ CLI myTLU hỗ trợ kiểm tra kết nối, cập nhật lịch học kỳ và đối chiếu ngành theo danh mục năm học. [Hướng dẫn plugin quản lý và đồng bộ](public/local/deptdashboard/README.md)
- Cài phần bổ sung tiếng Việt vào `vi_local`, gộp các khóa đã tùy chỉnh ở môi trường đích và làm mới bộ nhớ đệm ngôn ngữ. [Hướng dẫn bản dịch tiếng Việt](localization/README.md)
- Dữ liệu minh chứng và lịch sử điểm phụ thuộc vào hoạt động đã ghi nhận, cấu hình theo dõi và thời hạn lưu trữ của Moodle.

## Giới thiệu Moodle

<p align="center"><a href="https://moodle.org" target="_blank" title="Moodle Website">
  <img src="https://raw.githubusercontent.com/moodle/moodle/main/.github/moodlelogo.svg" alt="The Moodle Logo">
</a></p>

[Moodle][1] is the World's Open Source Learning Platform, widely used around the world by countless universities, schools, companies, and all manner of organisations and individuals.

Moodle is designed to allow educators, administrators and learners to create personalised learning environments with a single robust, secure and integrated system.

## Documentation

- Read our [User documentation][3]
- Discover our [developer documentation][5]
- Take a look at our [demo site][4]

## Community

[moodle.org][1] is the central hub for the Moodle Community, with spaces for educators, administrators and developers to meet and work together.

You may also be interested in:

- attending a [Moodle Moot][6]
- our regular series of [developer meetings][7]
- the [Moodle User Association][8]

## Installation and hosting

Moodle is Free, and Open Source software. You can easily [download Moodle][9] and run it on your own web server, however you may prefer to work with one of our experienced [Moodle Partners][10].

Moodle also offers hosting through both [MoodleCloud][11], and our [partner network][10].

## License

Moodle is provided freely as open source software, under version 3 of the GNU General Public License. See our [license page][12] for more information.

[1]: https://moodle.org
[2]: https://moodle.com
[3]: https://docs.moodle.org/
[4]: https://sandbox.moodledemo.net/
[5]: https://moodledev.io
[6]: https://moodle.com/events/mootglobal/
[7]: https://moodledev.io/general/community/meetings
[8]: https://moodleassociation.org/
[9]: https://download.moodle.org
[10]: https://moodle.com/partners
[11]: https://moodle.com/cloud
[12]: https://moodledev.io/general/license
