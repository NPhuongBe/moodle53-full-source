# Bản dịch tiếng Việt của LMS TLU

Thư mục `vi_local` bổ sung chuỗi còn thiếu cho gói ngôn ngữ tiếng Việt của Moodle. Cài cùng gói tiếng Việt chính thức bằng cách chép các tệp này vào thư mục `vi_local` trong thư mục ngôn ngữ của Moodle (`$CFG->langlocalroot`). Nếu môi trường đích đã có bản dịch riêng, gộp từng khóa trước khi chép để giữ các tùy chỉnh hiện có. Sau đó làm mới bộ nhớ đệm ngôn ngữ bằng `php admin/cli/purge_caches.php --lang`.

Các chuỗi riêng của giao diện Academi và plugin TLU vẫn nằm trong thư mục `lang` tương ứng. Tên thương hiệu, tên người dùng và nội dung do giảng viên nhập giữ theo dữ liệu nguồn. Giao diện tiếng Việt chuyển các tiêu đề mặc định cũ dạng `Topic 1` thành `Chủ đề 1` khi xem khóa học.
