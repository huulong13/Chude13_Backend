# Chủ đề 13: Phân trang hiệu năng cao cho dữ liệu lớn

**Keyset Pagination / Cursor-based ứng dụng trong luồng dữ liệu AI Log / Feeds**

- Môn học: Lập trình Back-End Web 1
- Tác giả: **Nguyễn Hữu Long**

## 1. Giới thiệu đề tài

Khi một bảng có hàng trăm nghìn hoặc hàng triệu dòng, phân trang bằng `LIMIT / OFFSET` thường chậm dần ở các trang sâu, vì máy chủ phải đi qua và bỏ các dòng phía trước. Đề tài xây dựng ứng dụng **AI Log Explorer** để:

- Duyệt luồng log bằng **Keyset Pagination / Cursor**, dựa trên cặp khóa `(created_at, id)`.
- So sánh trực tiếp với **LIMIT / OFFSET** trên cùng dữ liệu.
- Đo thời gian truy vấn thật và xem kế hoạch truy vấn `EXPLAIN`.

Dữ liệu là **log AI giả lập**. Ứng dụng không gọi dịch vụ AI và không cần API key.

## 2. Các chức năng hiện có

- **Tạo CSDL** và sinh 10.000, 100.000 hoặc 1.000.000 log mẫu ngay trên giao diện.
- **Xem luồng log** theo thứ tự `created_at DESC, id DESC`, chọn 10/20/50/100 dòng mỗi trang.
- **Hai cách phân trang**: Keyset / Cursor và LIMIT / OFFSET.
- **Lọc theo mức log**: INFO, WARN, ERROR.
- **Nhảy thẳng tới số trang** (dùng OFFSET), nút Trước / Tiếp.
- **Chèn một log mới** để quan sát dữ liệu thay đổi trong khi đang duyệt.
- **Benchmark**: lấy trung vị 5 lượt đo sau một lượt khởi động, đối chiếu ID hai phương pháp trả về.
- **Xem câu SQL** cùng tham số bind và kết quả `EXPLAIN`.
- **Xuất kết quả đo** ra CSV hoặc JSON.
- **Bảo vệ đầu vào**: PDO prepared statements, CSRF token cho yêu cầu POST, cursor có chữ ký HMAC, chỉ cho truy cập từ localhost.

## 3. Công nghệ sử dụng

| Thành phần | Công nghệ |
| --- | --- |
| Back-end | PHP 8.0 trở lên (thuần, không framework), PDO |
| Cơ sở dữ liệu | MySQL 8.x, InnoDB, composite index |
| Front-end | HTML, CSS, JavaScript thuần (Fetch API) |
| Môi trường | WAMP Server 64-bit trên Windows |

Không cần Composer, Node.js hay Internet khi chạy.

## 4. Cấu trúc thư mục

```text
chude13/
├── index.php                  Giao diện, khởi tạo session và CSRF token
├── api.php                    Kiểm tra tham số, gọi chức năng, trả JSON
├── config.php                 Cấu hình kết nối MySQL
├── assets/
│   ├── app.js                 Gọi API, điều hướng, hiển thị benchmark
│   └── style.css              Giao diện
├── src/
│   ├── bootstrap.php          Session, giới hạn localhost, hàm dùng chung
│   ├── Database.php           Kết nối PDO
│   ├── Cursor.php             Đóng gói cursor và kiểm tra HMAC
│   └── LogRepository.php      Truy vấn OFFSET/Keyset, sinh log, benchmark
├── database/
│   ├── schema.sql             Tạo database, bảng và index
│   └── sample_data.sql        1.000 log giả lập
├── tools/
│   └── seed.php               Sinh dữ liệu bằng dòng lệnh
├── tests/
│   └── integration.php        Kiểm thử tích hợp với MySQL
└── docs/                      Thuyết minh, kịch bản demo, slide PowerPoint
```

## 5. Hướng dẫn cài đặt trên WAMP

Yêu cầu: WAMP 64-bit, PHP 8.0+ có extension `pdo_mysql`, MySQL 8.x.

1. Tải mã nguồn về đúng thư mục `C:\wamp64\www\chude13`:

   ```powershell
   git clone https://github.com/huulong13/Chude13_Backend.git C:\wamp64\www\chude13
   ```

   Nếu tải file ZIP, giải nén và đổi tên thư mục thành `chude13`, sao cho có đường dẫn `C:\wamp64\www\chude13\index.php`.

2. Mở WAMP và chờ biểu tượng chuyển sang màu xanh lá.

3. Mở `config.php` và kiểm tra thông tin kết nối:

   | Khóa | Giá trị mặc định |
   | --- | --- |
   | `host` | `127.0.0.1` |
   | `port` | `3306` (cổng MySQL trên WAMP của bạn có thể khác) |
   | `database` | `chude13_pagination` (giữ nguyên, vì file SQL dùng tên này) |
   | `username` | `root` |
   | `password` | để trống |

   Đây là giá trị mặc định của WAMP trên máy cá nhân. **Nếu MySQL của bạn có mật khẩu, không commit mật khẩu thật lên GitHub.** Chạy lệnh sau để Git bỏ qua thay đổi của bạn trong file này:

   ```powershell
   git update-index --skip-worktree config.php
   ```

## 6. Hướng dẫn import database

Chọn một trong hai cách.

### Cách 1: Dùng giao diện ứng dụng

1. Mở ứng dụng và bấm **Tạo CSDL**.
2. Chọn số lượng log rồi bấm **Sinh dữ liệu mẫu**. Giữ trang mở đến khi chạy xong.

Nên sinh từ 100.000 log để thấy rõ khác biệt khi benchmark. Mỗi lần bấm sẽ **thêm** dữ liệu, không xóa dữ liệu cũ.

### Cách 2: Import bằng phpMyAdmin

1. Mở <http://localhost/phpmyadmin> và đăng nhập, chọn máy chủ **MySQL**.
2. Vào tab **Import**, chọn `database/schema.sql` và thực hiện.
3. Import tiếp `database/sample_data.sql` để có 1.000 log mẫu.

Không cần tạo database trước, vì `schema.sql` tự tạo `chude13_pagination`.

### Sinh thêm dữ liệu bằng dòng lệnh (tùy chọn)

```powershell
php tools/seed.php 1000000
```

Nếu Windows không nhận lệnh `php`, dùng đường dẫn đầy đủ tới `php.exe` trong `C:\wamp64\bin\php\`.

## 7. Đường dẫn chạy localhost

<http://localhost/chude13/>

Nếu Apache dùng cổng khác, ví dụ 8080: `http://localhost:8080/chude13/`.

Ứng dụng phục vụ demo trên localhost, không có đăng nhập và không dành để đưa thẳng lên Internet.

## 8. Kiểm thử

Sau khi đã tạo CSDL, chạy trong thư mục project:

```powershell
php tests/integration.php
```

Bài kiểm thử dùng bảng tạm nên không sửa hoặc xóa dữ liệu thật.

## 9. Lỗi thường gặp

| Hiện tượng | Cách xử lý |
| --- | --- |
| Không vào được localhost | Kiểm tra WAMP đã xanh và cổng Apache |
| Lỗi kết nối dữ liệu | Kiểm tra cổng, tài khoản trong `config.php`, rồi bấm **Tạo CSDL** |
| `could not find driver` | Bật extension `pdo_mysql` trong WAMP và khởi động lại dịch vụ |
| Trình duyệt hiện mã PHP | Mở bằng địa chỉ localhost, không mở trực tiếp file |
| Cursor không hợp lệ | Bấm tải từ đầu; cursor gắn với phiên, bộ lọc và số dòng mỗi trang |
| Sinh dữ liệu bị ngắt | Các lô đã xong vẫn còn; sinh tiếp phần còn thiếu |
| Hai phương pháp chưa chênh lệch nhiều | Tăng số log và xem các vị trí OFFSET lớn |

## 10. Tài liệu kèm theo

- [Thuyết minh lý thuyết](docs/THUYET_MINH.md)
- [Kịch bản demo](docs/KICH_BAN_DEMO.md)
- [Nội dung bổ sung](docs/BO_SUNG_HOAN_CHINH.md)
- [Slide thuyết trình](docs/ChuDe13_PhanTrang.pptx)

## Tác giả

**Nguyễn Hữu Long** · GitHub: [huulong13](https://github.com/huulong13)
