<?php

require __DIR__ . '/src/bootstrap.php';

?>
<!doctype html>
<html lang="vi">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>Chủ đề 13 · AI Log Explorer</title>
        <link rel="stylesheet" href="assets/style.css" />
    </head>
    <body>
        <main>
            <!-- Tiêu đề trang -->
            <header>
                <div class="eyebrow">BACK-END WEB 1 / CHỦ ĐỀ 13</div>
                <h1>
                    AI Log Explorer
                    <span>Phân trang dữ liệu lớn</span>
                </h1>
                <p>Thực hành Keyset / Cursor và so sánh trực tiếp với LIMIT / OFFSET.</p>
                <div class="notice">Dữ liệu AI Log giả lập · PHP + MySQL · Không cần API key</div>
            </header>
            <!-- 01. Tạo bảng và sinh dữ liệu mẫu -->
            <section class="setup">
                <div>
                    <h2>01. Chuẩn bị dữ liệu</h2>
                    <p>Tạo bảng một lần, sau đó sinh dữ liệu theo từng lô 5.000 dòng.</p>
                </div>
                <div class="controls">
                    <button id="init">Tạo CSDL</button>
                    <select id="seedCount" aria-label="Số log cần sinh">
                        <option value="10000">10.000 log</option>
                        <option value="100000" selected>100.000 log</option>
                        <option value="1000000">1.000.000 log</option>
                    </select>
                    <button id="seed">Sinh dữ liệu mẫu</button>
                    <strong id="count">Chưa tải dữ liệu</strong>
                </div>
                <progress id="progress" value="0" max="100" hidden></progress>
            </section>
            <!-- 02. Bộ lọc, danh sách log và phân trang -->
            <section>
                <div class="section-title">
                    <div>
                        <h2>02. Khám phá luồng log</h2>
                        <p>Thứ tự: thời gian giảm dần, sau đó ID giảm dần.</p>
                    </div>
                    <button id="insert" class="quiet">+ Chèn 1 log mới</button>
                </div>
                <form id="filters" class="controls">
                    <label>
                        Phương pháp
                        <select id="mode">
                            <option value="keyset">Keyset / Cursor</option>
                            <option value="offset">LIMIT / OFFSET</option>
                        </select>
                    </label>
                    <label>
                        Mức log
                        <select id="level">
                            <option value="">Tất cả</option>
                            <option>INFO</option>
                            <option>WARN</option>
                            <option>ERROR</option>
                        </select>
                    </label>
                    <label>
                        Số dòng
                        <select id="size">
                            <option>10</option>
                            <option selected>20</option>
                            <option>50</option>
                            <option>100</option>
                        </select>
                    </label>
                    <label id="pageLabel" hidden>
                        Trang
                        <input id="page" type="number" min="1" max="1000000" value="1" />
                    </label>
                    <button type="submit">Tải từ đầu / Áp dụng</button>
                </form>
                <!-- Nhảy trực tiếp tới số trang bằng OFFSET -->
                <form id="jumpForm" class="controls">
                    <label>
                        Nhập số trang
                        <input
                            id="jumpPage"
                            type="number"
                            min="1"
                            max="1000000"
                            step="1"
                            value="1"
                            required
                        />
                    </label>
                    <button type="submit">Tìm</button>
                </form>
                <div class="metrics">
                    <span id="position">Lượt 1</span>
                    <span id="time">Thời gian truy vấn: —</span>
                    <span id="snapshot">Snapshot: —</span>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Thời gian</th>
                                <th>Mức</th>
                                <th>Model</th>
                                <th>Nội dung</th>
                                <th>Token</th>
                            </tr>
                        </thead>
                        <tbody id="logs">
                            <tr>
                                <td colspan="6">Bấm “Tạo CSDL”, sinh dữ liệu rồi tải từ đầu.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <nav>
                    <button id="prev" class="quiet" disabled>← Trước</button>
                    <button id="next" disabled>Tiếp →</button>
                </nav>
                <details>
                    <summary>Câu SQL đang chạy</summary>
                    <pre id="sql">Chưa có truy vấn.</pre>
                </details>
                <p class="hint">
                    Keyset giữ mốc ID tối đa khi bắt đầu lượt duyệt. Bấm tải từ đầu để thấy log mới.
                    Nút Trước dùng lịch sử cursor trong trình duyệt.
                </p>
            </section>
            <!-- 03. Benchmark và kế hoạch truy vấn -->
            <section>
                <div class="section-title">
                    <div>
                        <h2>03. Đo hiệu năng</h2>
                        <p>Cùng bộ lọc, cùng dữ liệu trả về. Median 5 lần sau warm-up.</p>
                    </div>
                    <button id="benchmark">Chạy benchmark</button>
                </div>
                <p class="hint">
                    Đo thời gian execute + fetch tại PHP, không gồm mạng hay hiển thị. Anchor chuẩn
                    bị riêng bằng OFFSET để đặt hai truy vấn ở cùng vị trí. Không dùng cách này
                    trong luồng Keyset thông thường.
                </p>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Độ sâu OFFSET</th>
                                <th>OFFSET (ms)</th>
                                <th>Keyset (ms)</th>
                                <th>Tìm anchor (ms)</th>
                                <th>OFFSET / Keyset</th>
                                <th>Cùng kết quả</th>
                            </tr>
                        </thead>
                        <tbody id="benchRows">
                            <tr>
                                <td colspan="6">
                                    Kết quả sẽ lấy từ máy đang chạy, không điền số giả.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p id="benchMeta" class="hint">Chưa có lần đo.</p>
                <div class="controls"><button id="exportCsv" disabled>Xuất CSV</button><button id="exportJson" disabled>Xuất JSON + EXPLAIN</button></div>
                <p class="hint">Tỉ số lớn hơn 1: Keyset nhanh hơn trong lần đo này; nhỏ hơn 1: OFFSET nhanh hơn. Không tính chi phí tìm anchor.</p>
                <details>
                    <summary>Kế hoạch truy vấn EXPLAIN</summary>
                    <pre id="explain">Chạy benchmark để xem index, type, rows và Extra.</pre>
                </details>
            </section>
            <div id="status" role="status" aria-live="polite">Sẵn sàng.</div>
            <footer>Chủ đề 13 · Keyset Pagination cho AI Log / Feeds</footer>
        </main>
        <script id="session" type="application/json">
            <?= json_encode(
    ['csrf' => $_SESSION['csrf']],
    JSON_HEX_TAG | JSON_HEX_AMP,
) ?>
        </script>
        <script src="assets/app.js"></script>
    </body>
</html>
