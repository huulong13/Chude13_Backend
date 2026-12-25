# Kịch bản thuyết trình và demo (tối đa 15 phút)

## Chuẩn bị trước giờ báo cáo

- Chạy Wamp, tạo bảng và sinh ít nhất 100.000 log. Nếu máy đủ tài nguyên, dùng 1.000.000 log.
- Thử benchmark một lần để tránh chờ khởi tạo lúc thuyết trình. Không thay dữ liệu trong lúc benchmark.
- Mở slide `ChuDe13_PhanTrang.pptx` và `http://localhost/chude13/`.
- Ghi lại PHP/MySQL version, CPU/RAM, số log và số dòng/trang nếu đưa số đo vào bài báo cáo.
- Tự điền tên thành viên trong trang đầu slide trước khi nộp.

## Lịch trình

| Thời gian | Nội dung |
| --- | --- |
| 0:00–1:00 | Chủ đề và vấn đề feed có nhiều log |
| 1:00–3:00 | OFFSET, cursor, cặp created_at + id |
| 3:00–5:00 | SQL, index, luồng PHP/MySQL |
| 5:00–10:00 | Demo trực tiếp theo các bước dưới đây |
| 10:00–12:30 | Giải thích benchmark và giới hạn |
| 12:30–15:00 | Kết luận và hỏi đáp |

## Demo 1: Duyệt bằng cursor

1. Chọn Keyset, tất cả mức log, 20 dòng. Bấm Tải từ đầu.
2. Đọc ID của dòng cuối, mở Câu SQL đang chạy.
3. Bấm Tiếp. Dòng đầu phải nằm sau dòng cuối trước đó theo thứ tự cặp thời gian/ID.
4. Chỉ ra các dòng có cùng thời gian vẫn xuất hiện đủ nhờ ID.
5. Bấm Trước. Trình duyệt dùng cursor đã lưu để tải lại nhóm trước.
6. Lọc ERROR rồi Tải từ đầu. Tất cả dòng có mức ERROR, lịch sử cũ được đặt lại.

Lời nói gợi ý: “Client không gửi số dòng cần bỏ qua. Client gửi mốc của lần đọc trước; server dùng mốc để lấy các log cũ hơn.”

## Demo 2: Đối chiếu OFFSET ở trang sâu

1. Chọn OFFSET, tất cả mức, 20 dòng. Nhập trang 4000 nếu đã có ít nhất 80000 log.
2. Tải và xem SQL: OFFSET = (4000 - 1) * 20 = 79980.
3. Chạy benchmark. Chỉ vào độ sâu lớn và cột Cùng kết quả.
4. Mở EXPLAIN. So sánh index và kế hoạch. Không đọc `rows` như số thực đo.
5. Giải thích thời gian tìm anchor hiển thị riêng. Trong duyệt Keyset thực, anchor đến từ trang trước.

Kỳ vọng: cột Cùng kết quả đều khớp. Keyset thường có lợi ở độ sâu lớn khi index phù hợp. Không đảm bảo tỷ lệ tốc độ cụ thể.

## Demo 3: Chèn dữ liệu khi đang duyệt

1. Chọn OFFSET, trang 1, 10 dòng, tất cả mức. Ghi ID dòng cuối.
2. Bấm Chèn 1 log mới. Giữ nguyên trang rồi bấm Tiếp.
3. Vì log mới đứng đầu, dòng cuối đã thấy ở trang 1 có thể lặp ở đầu trang 2.
4. Chọn Keyset và Tải từ đầu. Ghi dòng cuối và mốc ID.
5. Chèn thêm 1 log mới rồi bấm Tiếp. Không lặp dòng cuối do chèn ở đầu. Mốc ID giữ nguyên.
6. Bấm Tải từ đầu. Lúc này mới thấy log vừa chèn.

Giải thích: demo kết hợp cursor và giới hạn high-water ID cho feed append-only. Đây không phải snapshot transaction tuyệt đối xuyên request.

## Demo 4: Biên dữ liệu và đầu vào

- Chọn một trang OFFSET vượt số dòng: bảng rỗng và Tiếp bị khóa.
- Trong thanh địa chỉ, mở `api.php?action=feed&size=0`: trả JSON lỗi HTTP 400.
- Mở `api.php?action=feed&mode=keyset&cursor=sai`: trả 400.
- Trở lại ứng dụng và tải từ đầu để tiếp tục.

## Phân công nhóm gợi ý

Một người giải thích lý thuyết và schema; một người demo truy vấn/benchmark; những người còn lại giải thích bảo mật, kiểm thử và giới hạn. Tất cả cần hiểu `LogRepository::query()` và lý do dùng khóa phụ ID.

## Trước khi nộp

Chạy test trên Wamp và ghi kết quả thật. Đẩy source lên GitHub/GitLab, đưa URL repo vào bài nộp. Bộ ZIP chưa tự thực hiện bước đăng bài hay nộp bài cho giảng viên.
