# Chủ đề 13: Phân trang hiệu năng cao cho dữ liệu lớn

**Keyset Pagination / Cursor-based ứng dụng trong luồng dữ liệu AI Log / Feeds.**

Bộ bài gồm ứng dụng PHP/MySQL, slide PowerPoint, kịch bản demo và nội dung giải thích để bảo vệ bài. Dữ liệu là **log AI giả lập**, không gọi dịch vụ AI. Trọng tâm của chủ đề là thuật toán phân trang, không phải tích hợp mô hình AI.

## 1. Chạy bằng Wamp64 trên Windows

Yêu cầu PHP 8.0+ bản 64-bit, extension `pdo_mysql`, MySQL 8.x. Không cần Composer, Node.js hay Internet khi chạy.

1. Giải nén. Copy nguyên thư mục **chude13** vào **C:\wamp64\www\**. Đường dẫn cuối phải là `C:\wamp64\www\chude13\index.php`.
2. Mở Wamp64. Chờ biểu tượng chuyển sang màu xanh lá.
3. Mở thư mục `chude13` bằng VS Code. Mở **config.php**.
4. Kiểm tra `port`: bài đặt sẵn **3306** cho MySQL theo cấu hình của bạn. Cổng MySQL khác với cổng Apache ở URL.
5. Kiểm tra `username` và `password` đúng tài khoản MySQL. Mặc định là `root` và mật khẩu rỗng cho Wamp local. Tài khoản cần quyền tạo database cho bước đầu.
6. Mở Chrome, nhập **http://localhost/chude13/**. Nếu Apache chạy 8080, dùng `http://localhost:8080/chude13/`.
7. Bấm **Tạo CSDL**. Thao tác này tạo database `chude13_pagination`, bảng và index nếu chưa có, không xóa dữ liệu cũ. Giữ nguyên tên database trong cấu hình vì file schema sử dụng tên này.
8. Chọn **100.000 log**, bấm **Sinh dữ liệu mẫu**. Giữ trang đang mở. Chương trình thêm dữ liệu từng lô 5.000 dòng. Bấm lại sẽ **thêm** dữ liệu, không đặt lại từ đầu.
9. Dùng **Tiếp**, **Trước**, bộ lọc và hai phương pháp. Bấm **Chạy benchmark** để xem số đo tại máy.

Nếu tài khoản không có quyền tạo database: nhờ quản trị tạo database rồi import `database/schema.sql` qua phpMyAdmin bằng tài khoản có quyền thích hợp. Với Wamp cá nhân mặc định, nút Tạo CSDL là đủ.

### Sinh một triệu dòng bằng dòng lệnh (tùy chọn)

Sau khi tạo CSDL, mở Terminal trong `C:\wamp64\www\chude13`. Nếu lệnh `php -v` chạy được:

```powershell
php tools/seed.php 1000000
```

Nếu Windows không nhận lệnh `php`, dùng đường dẫn đầy đủ đến `php.exe` trong thư mục phiên bản PHP đang cài dưới `C:\wamp64\bin\php\`. Có thể dùng nút trên giao diện thay cho CLI.

## 2. Chức năng

- Feed log sắp xếp `created_at DESC, id DESC`.
- OFFSET có nhập số trang trực tiếp. Keyset có cursor và lịch sử để quay lại.
- Chọn 10/20/50/100 dòng và lọc INFO/WARN/ERROR.
- Sinh 10.000, 100.000 hoặc 1.000.000 log, gồm các log trùng timestamp.
- Chèn một log mới để kiểm tra feed thay đổi khi đang duyệt.
- Đo median 5 lượt sau warm-up, hiển thị thời gian tìm anchor riêng.
- Kiểm tra kết quả hai phương pháp trùng ID và hiển thị EXPLAIN.
- Cursor HMAC ràng buộc với phiên, mức log, page size. Dữ liệu đầu vào kiểm tra chặt và SQL dùng PDO prepared statements.

## 3. Mã nguồn nằm ở đâu?

| Tệp | Vai trò |
| --- | --- |
| `index.php` | Giao diện, khởi tạo session và CSRF token |
| `assets/app.js` | Fetch API, điều hướng, lịch sử cursor, hiển thị benchmark |
| `api.php` | Kiểm tra tham số, gọi chức năng, trả JSON |
| `src/Database.php` | Kết nối PDO và tắt prepared statement giả lập |
| `src/LogRepository.php` | Query OFFSET/Keyset, sinh log và đo hiệu năng |
| `src/Cursor.php` | Đóng gói cursor và kiểm tra HMAC |
| `src/bootstrap.php` | Cấu hình session, giới hạn localhost, hàm dùng chung |
| `database/schema.sql` | Bảng và hai composite index |
| `docs/THUYET_MINH.md` | Lý thuyết, SQL, luồng xử lý và câu hỏi bảo vệ |
| `docs/KICH_BAN_DEMO.md` | Trình tự demo, kết quả cần quan sát |
| `docs/ChuDe13_PhanTrang.pptx` | Slide thuyết trình có ghi chú người nói |
| `tests/integration.php` | Kiểm tra truy vấn trên bảng tạm MySQL |

## 4. Kiểm tra trên Wamp

```powershell
php tests/integration.php
```

Test tạo **TEMPORARY TABLE** cùng tên `ai_logs` trên một kết nối, che bảng thật chỉ trong kết nối đó. Không sửa hoặc xóa dữ liệu bài demo. Cần quyền tạo bảng tạm. Kiểm tra duyệt đủ log trùng thời gian, bộ lọc, trang rỗng, cursor bị sửa, thay page size, log mới và benchmark cùng kết quả.

Trạng thái kiểm tra trước khi đóng gói nằm trong `docs/KIEM_TRA.md`. Máy tạo bộ bài không có PHP/MySQL, vì vậy không coi kiểm tra tĩnh là bằng chứng ứng dụng đã chạy trên Wamp.

## 5. Lỗi thường gặp

| Hiện tượng | Cách xử lý |
| --- | --- |
| Không vào localhost | Kiểm tra Wamp xanh, Apache đang chạy và cổng Apache |
| Lỗi kết nối dữ liệu | Xem `config.php`: cổng MySQL, tài khoản, mật khẩu; bấm Tạo CSDL |
| `could not find driver` trong PHP error log | Bật extension `pdo_mysql` ở Wamp rồi restart services |
| Mở ra mã PHP hoặc tải file về | Phải mở bằng URL localhost, không double-click file trong Explorer |
| Cursor sai phiên | Tải từ đầu. Cursor của tab khác phiên, hoặc bị đổi bộ lọc/page size sẽ không dùng lại được |
| Seed bị ngắt | Các lô đã hoàn tất vẫn còn. Chọn số lượng cần thêm rồi sinh tiếp |
| Benchmark không khác nhiều | Tăng lượng dữ liệu, xem độ sâu lớn và EXPLAIN; kiểm tra index, cache và tải máy |

Ứng dụng chỉ phục vụ demo localhost, không có tài khoản đăng nhập và không dành để đưa thẳng lên Internet. Không có endpoint sửa thời gian hay xóa log. Quy ước dữ liệu là append-only.

## 6. Nộp bài

Đề yêu cầu source code trên GitHub/GitLab, README, slide tối đa 15 phút và demo live. Bộ ZIP này đã có các tệp cần thiết, **chưa được đẩy lên GitHub/GitLab**. Tạo repository rồi upload thư mục mã nguồn hoặc dùng Git. Không đưa mật khẩu thật trong `config.php` lên repository.

Nguồn yêu cầu: https://docs.google.com/document/d/1C5reTiW3kWk95MGHsG2ukZskDlBr4bqqLnBatKBytYs/mobilebasic

Nguồn kiến thức: hai PDF môn học bạn cung cấp, chương 5 và 6; tài liệu MySQL LIMIT/ORDER BY và PHP PDO liệt kê trong thuyết minh.

## 7. Bản bổ sung 12/11/2026

- SQL đang chạy có giá trị tham số bind riêng để giải thích lúc demo.
- Benchmark thêm tỉ số thời gian, metadata môi trường và năm mẫu của mỗi phương pháp.
- Xuất CSV và JSON + EXPLAIN của lần đo gần nhất; tự đổi tên các file tải về để phân biệt cấu hình.
- Đọc `docs/BO_SUNG_HOAN_CHINH.md` để có mục tiêu, minh họa, bảng thu số liệu, kịch bản 12–15 phút và câu hỏi bảo vệ bổ sung.

## Cập nhật PowerPoint

PowerPoint trong docs/ChuDe13_PhanTrang.pptx có 17 slide, nền navy xanh ngọc, dùng MySQL cổng 3306. Đã bỏ mục 04 giải thích và bảo vệ khỏi giao diện web.
