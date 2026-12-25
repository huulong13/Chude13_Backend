# Trạng thái kiểm tra bộ bài

## Đã thực hiện

- Phân tích cú pháp 9 file PHP bằng php-parser ở chế độ PHP 8.0: không có lỗi cú pháp được phát hiện.
- `node --check` cho JavaScript giao diện: đạt.
- Lấy nguyên điều kiện seek trong mã PHP, thực thi kiểm tra ngữ nghĩa trên SQLite với 103 dòng: 16 lượt duyệt kết hợp các page size 1/7/20/100, các bộ lọc, tập rỗng, nhiều dòng trùng thời gian và ID không đồng biến theo thời gian. Kết quả đúng thứ tự, đủ dòng, không trùng. Đây là kiểm tra logic điều kiện, không thay cho kiểm tra MySQL.
- Kiểm tra DOM bằng jsdom và API giả lập: tải đầu, Tiếp, Trước, khóa Tiếp ở cuối, nhập số trang OFFSET, hiển thị benchmark, gửi CSRF header và đưa chuỗi HTML vào textContent đều đạt. Không sử dụng kết quả giả lập làm số đo hiệu năng.
- PowerPoint: 12 slide đã render và kiểm tra hình ảnh, kiểm tra cấu trúc PPTX, font khai báo, kích thước, hình học bố cục, bảng native, import lại bằng công cụ tạo slide. Sơ đồ có thể chỉnh sửa, mũi tên đi đúng chiều. Chưa mở bằng Microsoft PowerPoint thực tế.

## Cần chạy trên máy Wamp

Môi trường tạo bộ bài không có PHP CLI và máy chủ MySQL/MariaDB. Vì vậy **chưa chạy kiểm thử tích hợp PHP/MySQL, chưa chạy backend live và chưa có benchmark thực**. Trình duyệt để kiểm thử bố cục web cũng không có sẵn; kiểm tra DOM không xác nhận bố cục trình duyệt.

Trên Wamp, làm theo README rồi chạy:

```powershell
php tests/integration.php
```

Test dùng bảng TEMPORARY trên một kết nối riêng, không sửa dữ liệu bảng thật. Để kiểm tra giao diện/backend thật, làm toàn bộ kịch bản ở `KICH_BAN_DEMO.md`, xác nhận các cột “Cùng kết quả” đều khớp và xem EXPLAIN. Chỉ sử dụng số đo xuất hiện trên máy thật khi báo cáo.
