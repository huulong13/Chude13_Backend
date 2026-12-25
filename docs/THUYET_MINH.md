# Chủ đề 13: Keyset Pagination cho AI Log / Feeds

## Bài toán và phạm vi

AI Log lưu các sự kiện như xử lý hội thoại, sinh embedding, thống kê token. Khi bảng có hàng trăm nghìn hoặc hàng triệu dòng, tải toàn bộ sẽ tốn bộ nhớ và băng thông. Ta chỉ lấy một nhóm bản ghi cho mỗi yêu cầu.

Giáo trình Back-End Web 1, chương 6 giới thiệu LIMIT/OFFSET. Chủ đề 13 mở rộng bằng Keyset/Cursor, đánh giá index và kiểm tra tính đúng khi có dữ liệu mới. Dữ liệu AI trong demo do bộ sinh mẫu tạo ra, không phải kết quả gọi mô hình thật.

## OFFSET hoạt động thế nào?

```sql
SELECT id, created_at, level, model, message, tokens
FROM ai_logs
ORDER BY created_at DESC, id DESC
LIMIT 20 OFFSET 100000;
```

OFFSET 100000 yêu cầu bỏ qua 100000 kết quả trước khi trả nhóm tiếp theo. Với một kế hoạch duyệt index phù hợp, lượng mục cần đi qua thường tăng theo `offset + page_size`. Nếu phải filesort, chi phí có thể cao hơn và phụ thuộc tập ứng viên. Đây là mô hình giải thích, không phải cam kết thời gian chính xác cho mọi truy vấn.

Ưu điểm: đơn giản, nhảy thẳng số trang, dễ ghép với tổng số trang. Hạn chế: trang sâu có thể chậm. Chèn log ở đầu sẽ dịch vị trí các dòng, khiến OFFSET mới có thể trả lại một dòng đã xem. Xóa dòng ở phía trước có thể làm bỏ sót một dòng.

## Keyset và Cursor

Keyset xác định vị trí kế tiếp bằng giá trị khóa của dòng cuối đã đọc. Cursor là cách đóng gói thông tin vị trí để client gửi lại. Base64 chỉ là mã hóa biểu diễn, **không giữ bí mật**. Bộ bài ký HMAC để nhận biết cursor bị sửa.

Thứ tự ổn định:

```sql
ORDER BY created_at DESC, id DESC
```

Nếu dòng cuối là `created_at = '2025-01-01 10:00:00'` và `id = 80`:

```sql
SELECT id, created_at, level, model, message, tokens
FROM ai_logs
WHERE id <= :snapshot
  AND (created_at < :before_time
       OR (created_at = :equal_time AND id < :before_id))
ORDER BY created_at DESC, id DESC
LIMIT :take;
```

`:before_time` và `:equal_time` nhận cùng giá trị nhưng có tên riêng vì PDO native prepare không cho lặp cùng tên placeholder. `:take` nhận page size + 1 và bind bằng PDO::PARAM_INT.

Nếu chỉ dùng `created_at < ...`, những log khác có cùng timestamp với dòng cuối có thể bị bỏ qua. Khóa `id` duy nhất đóng vai trò phân xử. Nếu chỉ dùng `id < ...` trong khi sắp xếp theo thời gian, kết quả có thể sai khi ID và thời gian không cùng thứ tự.

Với index phù hợp, mô hình chi phí mong đợi cho seek và đọc k kết quả xấp xỉ `O(log N + k)`. Điều kiện lọc phụ, dữ liệu lệch, lookup bản ghi và lựa chọn optimizer có thể làm chi phí lớn hơn. Cần đọc EXPLAIN và đo thật, không khẳng định Keyset luôn nhanh hơn.

## Lược đồ và index

`ai_logs(id, created_at, level, model, message, tokens)`.

```sql
CREATE INDEX idx_feed ON ai_logs(created_at, id);
CREATE INDEX idx_level_feed ON ai_logs(level, created_at, id);
```

Index thứ hai đặt cột lọc bằng `level` ở trước, tiếp đến các cột sắp xếp. Cả hai cột sắp xếp có cùng chiều DESC, nên index ASC có thể được duyệt ngược. Các cột message/model/tokens không có trong index, vì vậy truy vấn không mặc nhiên là covering index. Thêm index cũng làm tốn dung lượng và tăng chi phí ghi.

Trong EXPLAIN, quan sát `key` (index chọn), `type` (ví dụ range), `rows` (ước lượng) và `Extra` (có filesort hay không). `rows` của EXPLAIN là **ước lượng**, không phải số dòng thực sự đã đọc. Index có tồn tại chưa đảm bảo optimizer sẽ chọn nó.

## Luồng yêu cầu

```mermaid
flowchart TD
 A[Trình duyệt gửi bộ lọc và cursor] --> B{Cursor hợp lệ?}
 B -->|Không| C[HTTP 400 và thông báo lỗi]
 B -->|Có hoặc trang đầu| D[PHP tạo điều kiện WHERE và bind PDO]
 D --> E[MySQL lấy page size cộng một]
 E --> F{Có dòng dư?}
 F -->|Có| G[Trả page size dòng và next cursor]
 F -->|Không| H[Trả dữ liệu và đánh dấu hết]
 G --> I[Trình duyệt lưu lịch sử cursor]
 H --> I
```

Trang đầu chưa có cursor, PHP đọc MAX(id) làm mốc trên. Trang tiếp kiểm tra chữ ký, scope, mốc thời gian và ID. Query lấy k+1 dòng để phát hiện còn dữ liệu mà không COUNT(*) mỗi lần chuyển trang. Nút Trước dùng cursor đã lưu, không tự suy ra số trang bất kỳ.

## Dữ liệu đang thay đổi

Cursor mang theo `snapshot = MAX(id)` của lượt duyệt. Query thêm `id <= snapshot` để loại các log mới được chèn sau mốc. Phương pháp này phù hợp với demo append-only và dữ liệu đã commit tuần tự. Nó **không phải snapshot giao dịch tuyệt đối xuyên nhiều HTTP request**: giao dịch cũ có ID nhỏ nhưng commit muộn vẫn có thể xuất hiện; xóa dòng hoặc thay created_at/level vẫn thay đổi kết quả. Muốn snapshot nghiêm ngặt cần cơ chế snapshot/version riêng, không chỉ MAX(id).

Keyset tiếp tục từ giá trị mốc nên không cần dòng mốc còn tồn tại. Tuy vậy, sửa khóa sắp xếp có thể khiến dòng chuyển qua mốc, gây bỏ sót hoặc đọc lại. Bộ demo không cung cấp chức năng sửa/xóa để giữ điều kiện append-only dễ hiểu.

## So sánh

| Tiêu chí | OFFSET | Keyset/Cursor |
| --- | --- | --- |
| Vị trí | Số dòng cần bỏ qua | Giá trị khóa ở ranh giới |
| Trang sâu | Chi phí thường tăng theo offset | Có thể seek theo index |
| Nhảy trang 5000 | Dễ | Cần biết cursor trước đó hoặc thiết kế bổ sung |
| Dữ liệu mới ở đầu | Dịch vị trí trang | Mốc giá trị không đổi |
| Tổng số trang | Có thể dùng COUNT(*) | Không cần tính tổng để duyệt tiếp |
| Dùng phù hợp | Danh sách quản trị, nhu cầu nhảy trang | Feed, log, cuộn tiếp liên tục |

## Thiết kế benchmark

1. Chọn cùng bộ lọc và k cho cả hai truy vấn.
2. Giữ REPEATABLE READ trong một transaction chỉ đọc suốt lượt benchmark.
3. Chọn các độ sâu 0, 1000, 10000, 100000 và gần cuối, giới hạn theo dữ liệu có sẵn, bỏ vị trí trùng.
4. Tìm dòng ngay trước vị trí đích bằng OFFSET để đặt anchor. Hiển thị **anchor_setup_ms** riêng, không tính vào keyset_ms.
5. Đo execute + fetchAll. Cùng danh sách cột, cùng LIMIT k+1 và cùng snapshot.
6. Warm-up một lần rồi đo 5 lượt, thay đổi thứ tự OFFSET/Keyset, lấy median.
7. So sánh toàn bộ ID trả về và hiển thị EXPLAIN cả hai.

Chi phí tìm anchor bằng OFFSET chỉ phục vụ so sánh tại cùng vị trí. Trong feed thực, anchor có sẵn từ trang trước. Keyset không hỗ trợ nhảy thẳng vào một trang sâu trong O(log N) nếu chưa có anchor. Timer không tính prepare, tìm MAX(id), tìm anchor, COUNT(*), HTTP, render và mọi chi phí giao diện. Kết quả warm-cache phụ thuộc cấu hình máy, lượng dữ liệu và tải hệ thống. Nên chạy nhiều phiên và báo cáo rõ điều kiện thử nghiệm. Bộ bài không điền sẵn tốc độ hay hệ số tăng tốc giả.

## API chính

| Yêu cầu | Ý nghĩa |
| --- | --- |
| GET api.php?action=feed&mode=keyset&size=20 | Trang đầu |
| GET api.php?action=feed&mode=keyset&size=20&cursor=... | Trang tiếp cùng phiên |
| GET api.php?action=feed&mode=offset&size=20&page=500 | OFFSET |
| GET api.php?action=stats | Tổng số log, chỉ dùng giao diện chuẩn bị |
| POST api.php?action=benchmark | Đo, có CSRF header |
| POST api.php?action=init/seed/insert | Chuẩn bị demo, có CSRF header |

Các API chỉ cho localhost. Trang đầu tạo session; JavaScript gửi token bằng header X-CSRF-Token cho POST. Cursor bị sửa trả 400, lỗi kết nối trả 500 với hướng dẫn kiểm tra. SQL dùng prepared statement, các lựa chọn mode/level theo danh sách cho phép. Nội dung log đưa vào DOM bằng textContent để tránh XSS.

## Câu hỏi bảo vệ

**1. Cursor khác ID như thế nào?** Cursor là gói trạng thái gồm thời gian, ID, snapshot, scope và version. ID chỉ là một thành phần.

**2. Vì sao cần hai khóa?** Để duy trì thứ tự xác định khi timestamp trùng nhau. ID là duy nhất.

**3. Vì sao lấy 21 khi mỗi trang chỉ hiển thị 20?** Dòng thứ 21 cho biết còn trang tiếp. Chỉ trả 20 dòng và tạo cursor từ dòng thứ 20.

**4. Có phải Keyset O(1)?** Không. Seek vào B-tree thường có thành phần log N và còn chi phí đọc k dòng, lọc, lookup, I/O.

**5. Có thể dùng WHERE id < last_id không?** Có nếu toàn bộ thứ tự là id DESC. Khi sắp xếp bằng created_at DESC, id DESC phải dùng cả cặp tương ứng.

**6. Tại sao không COUNT(*) mỗi trang?** Duyệt feed chỉ cần biết còn dữ liệu. COUNT có thể tạo chi phí không cần thiết. Trang chuẩn bị và benchmark vẫn có thể COUNT riêng.

**7. Nhảy tới trang 10000 bằng Keyset thế nào?** Phải có anchor ở vị trí đó, lưu checkpoint hoặc chấp nhận cơ chế tìm vị trí riêng. Không dùng OFFSET để tìm anchor mỗi lần rồi gọi đó là feed Keyset hiệu năng cao.

**8. Cursor có bảo mật không?** HMAC giúp kiểm tra tính toàn vẹn trong phiên. Base64 không mã hóa bí mật. Ứng dụng thực còn cần xác thực người dùng, phân quyền, giới hạn tốc độ và quản lý khóa bền vững.

**9. Vì sao giữ snapshot?** Để không đưa log mới có ID lớn hơn mốc vào giữa lượt duyệt. Đây là giới hạn theo high-water mark, không phải MVCC snapshot qua nhiều request.

**10. Vì sao benchmark Keyset có thể chưa nhanh?** Trang đầu không có độ sâu cần bỏ qua, tập dữ liệu nhỏ, cache nóng, optimizer chọn index khác, hoặc có lọc khó. Hãy xem EXPLAIN và dữ liệu thật.

## Tài liệu

- Danh sách chủ đề và rubric: https://docs.google.com/document/d/1C5reTiW3kWk95MGHsG2ukZskDlBr4bqqLnBatKBytYs/mobilebasic
- `BE1 - GTDT 2026.pdf`, chương 5 (PDO/MySQL) và chương 6 (tìm kiếm, phân trang; trang in 69–79).
- `26_II2_5_CNC107453_Lập trình Back-End Web 1.pdf`, chương 5 và mục 6.2 về LIMIT/OFFSET, kiểm tra page và đánh giá hiệu năng.
- MySQL 8.4 LIMIT Query Optimization: https://dev.mysql.com/doc/refman/8.4/en/limit-optimization.html
- MySQL 8.4 ORDER BY Optimization: https://dev.mysql.com/doc/refman/8.4/en/order-by-optimization.html
- PHP PDO::prepare: https://www.php.net/manual/en/pdo.prepare.php

Mã nguồn do trợ lý AI hỗ trợ tạo. Người học cần chạy, kiểm tra kết quả và hiểu các câu truy vấn trước khi báo cáo theo yêu cầu môn học.
