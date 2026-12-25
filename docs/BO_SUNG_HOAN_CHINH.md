# Chủ đề 13 — Phân trang hiệu năng cao cho dữ liệu lớn

## 1. Mục tiêu và tiêu chí hoàn thành

Xây dựng luồng xem AI Log bằng PHP/PDO/MySQL, so sánh LIMIT/OFFSET với Keyset/Cursor. Dữ liệu là giả lập; hệ thống không gọi AI. Mục tiêu là duyệt đúng thứ tự, không mất dòng trùng thời gian và đánh giá chi phí khi đi sâu vào dữ liệu.

Bài hoàn thành về mặt thực nghiệm khi: chạy được ứng dụng trên Wamp; duyệt hết tập kiểm thử không trùng/thiếu; cursor sai bị từ chối; các vị trí benchmark khớp ID; lưu được số đo thật cùng môi trường; giải thích được ưu/nhược điểm. Không đặt tiêu chí Keyset phải nhanh hơn ở mọi vị trí.

## 2. Kiến trúc và dữ liệu

Trình duyệt (index.php + app.js) gửi Fetch đến api.php. API kiểm tra tham số, CSRF và session, gọi LogRepository. Repository dùng PDO prepared statements để truy vấn MySQL. Cursor đóng gói vị trí và kiểm tra chữ ký HMAC. API trả JSON; trình duyệt dùng textContent hiển thị nội dung.

| Cột | Vai trò |
| --- | --- |
| id | Khóa chính tự tăng; phân xử khi trùng thời gian |
| created_at | Thời điểm log; khóa sắp xếp chính |
| level | INFO/WARN/ERROR; lọc bằng |
| model | Tên mô hình giả lập |
| message | Nội dung sự kiện |
| tokens | Số token giả lập |

Index idx_feed(created_at,id) hỗ trợ thứ tự toàn feed. Index idx_level_feed(level,created_at,id) đặt điều kiện bằng ở đầu, rồi đến thứ tự duyệt. Index có chi phí dung lượng và cập nhật khi ghi; không thêm mọi cột chỉ để có nhiều index. Xem schema.sql để biết kiểu cột chính xác.

## 3. Minh họa thuật toán bằng tay

Giả sử dữ liệu đã sắp xếp:

| Thời gian | ID |
| --- | --- |
| 10:00:00 | 105 |
| 10:00:00 | 104 |
| 10:00:00 | 103 |
| 09:59:00 | 102 |

Với k=2, trang đầu là 105,104. Cursor dùng (10:00:00,104). Trang tiếp lấy thời gian nhỏ hơn 10:00:00 HOẶC cùng thời gian nhưng ID <104, nên kết quả là 103,102. Dùng riêng thời gian sẽ bỏ sót 103. Dùng riêng ID chỉ đúng khi thứ tự yêu cầu cũng chỉ theo ID.

API lấy k+1 dòng, hiển thị k dòng và tạo cursor từ dòng thứ k. Dòng dư cho biết has_more; không cần COUNT mỗi lần chuyển trang. Trang cuối đủ đúng k dòng cũng phải báo hết nếu không có dòng k+1.

## 4. SQL để trình bày

Mở src/LogRepository.php, hàm query: đây là nơi dựng truy vấn. Giao diện “Câu SQL đang chạy” hiển thị SQL và giá trị bind riêng, không nối giá trị trực tiếp vào chuỗi SQL.

Ví dụ độc lập để chạy trong phpMyAdmin sau khi chọn CSDL:

```sql
SELECT id, created_at, level, model, message, tokens
FROM ai_logs
ORDER BY created_at DESC, id DESC
LIMIT 20 OFFSET 10000;
```

Để so sánh đúng cùng vị trí, lấy anchor ngay trước đó:

```sql
SELECT created_at, id FROM ai_logs
ORDER BY created_at DESC, id DESC
LIMIT 1 OFFSET 9999;
```

Thay hai giá trị tìm được vào truy vấn Keyset; không tự dùng ID 10000 làm anchor vì vị trí và ID khác nhau. Khi có lọc level hoặc mốc snapshot, cả truy vấn anchor và hai truy vấn đối chiếu phải có cùng điều kiện. Benchmark tích hợp đã xử lý điều này.

```sql
-- Ví dụ giá trị minh họa; thay bằng anchor thực tế, không dùng để báo số đo.
SELECT id, created_at, level, model, message, tokens
FROM ai_logs
WHERE created_at < '2025-01-01 10:00:00'
   OR (created_at = '2025-01-01 10:00:00' AND id < 104)
ORDER BY created_at DESC, id DESC
LIMIT 20;
```

Đặt EXPLAIN trước SELECT để xem kế hoạch. rows là ước lượng; không gọi nó là số dòng thực đọc. LIMIT nhỏ không bảo đảm nhanh nếu còn phải quét nhiều dòng hoặc sắp xếp. Truy vấn dùng index phù hợp có thể tránh sắp xếp riêng [1][2].

## 5. Kế hoạch đo và thu thập bằng chứng

1. Ghi CPU, RAM, hệ điều hành, phiên bản Wamp. JSON xuất ra có PHP, DB, thời điểm, bộ lọc, page size, snapshot và số lần đo.
2. Sinh dữ liệu đến quy mô mong muốn. Nút Sinh dữ liệu luôn THÊM; muốn từ 100.000 lên 1.000.000 cần thêm 900.000, không bấm thêm 1.000.000 rồi ghi tổng là 1.000.000. CLI hỗ trợ số lượng tùy chọn.
3. Thử ít nhất quy mô 10.000 và 100.000; một triệu là phần mở rộng nếu máy đủ khả năng. Ghi tổng thực tế trên trang.
4. Với mỗi quy mô: page size 20 và 100; bộ lọc Tất cả và ERROR. Mỗi cấu hình chạy benchmark ba lần và lưu từng file riêng.
5. Giữ máy ít tải, không sinh/chèn dữ liệu trong lúc đo. Mỗi benchmark có một warm-up, năm mẫu cho mỗi phương pháp, luân phiên thứ tự; bảng hiển thị median.
6. Xuất CSV để lập bảng, JSON để giữ năm mẫu đã sắp xếp và EXPLAIN. Không cộng anchor_setup_ms vào keyset_ms rồi gọi đó là chi phí duyệt tuần tự; cũng không bỏ qua anchor khi bàn về nhảy trực tiếp.
7. Kiểm tra same_rows=true ở mọi vị trí. Nếu sai, dừng kết luận hiệu năng và điều tra tính đúng trước.

| Tổng log | Bộ lọc | k | Độ sâu | OFFSET median ms | Keyset median ms | Anchor ms | Tỉ số | Khớp ID |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Điền từ lần đo thật | | | | | | | | |

Tỉ số = OFFSET median / Keyset median. >1 nghĩa là Keyset nhanh hơn trong lần đo đó. Nếu thời gian Keyset làm tròn về 0, không tính tỉ số. Không suy ra tốc độ toàn ứng dụng từ timer execute+fetchAll: nó chưa gồm prepare, MAX(id), COUNT, mạng và render.

## 6. Kiểm thử chức năng

Chạy `php tests/integration.php` khi đã tạo CSDL. Test dùng bảng tạm, không sửa bảng thật.

| Tình huống | Kết quả cần thấy |
| --- | --- |
| Bảng rỗng | rows rỗng, không có trang tiếp |
| Nhiều log trùng thời gian | Duyệt đủ theo created_at DESC,id DESC |
| ID và thời gian không cùng chiều | Không chỉ seek theo ID |
| Đổi filter/page size với cursor cũ | Từ chối cursor |
| Sửa cursor hoặc đổi secret phiên | Từ chối cursor |
| Chèn log trong lượt Keyset | Trang kế tiếp giữ mốc; tải lại thấy log mới |
| Xóa dòng anchor | Vẫn seek bằng giá trị khóa |
| OFFSET vượt dữ liệu | Trang rỗng |
| Xuất kết quả | CSV/JSON thuộc lần đo gần nhất, kể cả sau khi đổi lựa chọn |

Kiểm thử xuất file và thao tác giao diện cần làm trên trình duyệt Wamp. Trạng thái kiểm tra của bản đóng gói xem KIEM_TRA_BO_SUNG.md.

## 7. Kịch bản trình bày 12–15 phút

- 0–2 phút: bài toán dữ liệu lớn, mục tiêu và phạm vi AI giả lập.
- 2–4 phút: ví dụ bốn dòng, giải thích tie-breaker và k+1.
- 4–6 phút: kiến trúc, schema, hai index và vị trí câu truy vấn trong code.
- 6–10 phút: demo chuyển trang, lọc, chèn log, benchmark, mở EXPLAIN và xuất file.
- 10–12 phút: trình bày bảng số đo đã lưu, điều kiện thực nghiệm và nguyên nhân khác biệt.
- 12–15 phút: giới hạn, lựa chọn thuật toán, hướng phát triển và câu hỏi.

Ảnh nên chụp để nộp: giao diện có dữ liệu; SQL cùng tham số; benchmark trang sâu; EXPLAIN; test PASS trên máy. Không dùng ảnh trống hoặc số liệu minh họa làm bằng chứng đã chạy.

## 8. Các câu hỏi bổ sung

**Tại sao không thêm đăng nhập/CRUD cho đầy đủ?** Trọng tâm đề tài là phân trang. Hoàn chỉnh ở đây là chứng minh thuật toán, thực nghiệm và giới hạn. Đăng nhập/CRUD là mở rộng khi yêu cầu môn học có nêu.

**So sánh chèn log có công bằng không?** Benchmark dùng cùng dữ liệu và transaction. Demo duyệt lại có khác biệt thiết kế: Keyset giữ mốc ID, OFFSET lấy mốc mới ở mỗi yêu cầu. Vì vậy không quy toàn bộ tính ổn định cho thuật toán Keyset; cần nói rõ cả chính sách dữ liệu.

**Mốc MAX(id) có giữ nguyên mọi dữ liệu không?** Không. Nó không chống xóa/sửa hoặc giao dịch lấy ID sớm nhưng commit muộn. Muốn nhất quán nghiêm ngặt cần thiết kế version/snapshot phù hợp.

**Tại sao chưa so index với không index?** Bản hiện tại so hai thuật toán trên schema có index. Muốn chứng minh riêng hiệu quả index phải làm thí nghiệm bổ sung trên bản sao, giữ nguyên dữ liệu, query và điều kiện đo; không được kết luận từ thí nghiệm chưa làm.

**Có thể triển khai thật ngay không?** Đây là demo localhost. Cần bổ sung xác thực, phân quyền dữ liệu, quản lý khóa, giới hạn tài nguyên, giám sát và benchmark dữ liệu thật.

## 9. Kết luận và hướng phát triển

Thiết kế hỗ trợ duyệt tuần tự bằng cursor với thứ tự xác định và đo đối chiếu OFFSET tại cùng vị trí. Kết luận về nhanh/chậm phải dựa vào CSV/JSON trên máy thực tế. Chọn OFFSET khi cần nhảy trang; chọn Keyset khi chủ yếu duyệt tiếp luồng dữ liệu lớn và có index phù hợp. Phát triển tiếp: cursor hai chiều trực tiếp, checkpoint cho các mốc truy cập, chính sách snapshot rõ ràng, kiểm thử tải đồng thời và phân bố log không đều.

PowerPoint đã cập nhật thành 17 slide, dùng MySQL cổng 3306. Khi có số đo thật, bổ sung kết quả thực nghiệm trước khi nộp.

## Tài liệu tham khảo

[1] MySQL 8.0, LIMIT Query Optimization: https://dev.mysql.com/doc/refman/8.0/en/limit-optimization.html

[2] MySQL 8.0, ORDER BY Optimization: https://dev.mysql.com/doc/refman/8.0/en/order-by-optimization.html

Ngày đối chiếu tài liệu: 12/11/2026. Nội dung bổ sung dựa trên mã nguồn ZIP được gửi; chưa có nhận xét chi tiết mới của giảng viên nên chưa thể khẳng định đáp ứng mọi yêu cầu chấm điểm.
