'use strict';
// Tham chiếu giao diện và trạng thái lượt duyệt.
const $ = (id) => document.getElementById(id);
const csrf = JSON.parse($('session').textContent).csrf;
let lastBenchmark = null;
let settings = null,
    history = [''],
    step = 0,
    current = null,
    busy = false;
const nf = (n) => Number(n).toLocaleString('vi-VN');
function status(text, error = false) {
    $('status').textContent = text;
    $('status').className = error ? 'error' : '';
}
// Gọi API PHP và xử lý thông báo lỗi.
async function api(action, data = {}, post = false) {
    const options = post
        ? { method: 'POST', headers: { 'X-CSRF-Token': csrf }, body: new URLSearchParams(data) }
        : {};
    const url = 'api.php?' + new URLSearchParams({ action, ...(post ? {} : data) });
    const response = await fetch(url, options);
    let result;
    try {
        result = await response.json();
    } catch {
        throw new Error('PHP chưa trả JSON. Kiểm tra phiên bản PHP và log lỗi của Wamp.');
    }
    if (!response.ok) throw new Error(result.error || 'Yêu cầu thất bại.');
    return result;
}
function navState() {
    $('prev').disabled =
        busy || !current || (settings.mode === 'keyset' ? step === 0 : settings.page <= 1);
    $('next').disabled = busy || !current?.has_more;
}
// Khóa thao tác trong khi có yêu cầu đang chạy.
async function task(fn) {
    if (busy) return;
    busy = true;
    document.querySelectorAll('button,select,input').forEach((el) => (el.disabled = true));
    try {
        await fn();
    } catch (e) {
        status(e.message, true);
    } finally {
        busy = false;
        document.querySelectorAll('button,select,input').forEach((el) => (el.disabled = false));
        navState();
        $('exportCsv').disabled = !lastBenchmark;
        $('exportJson').disabled = !lastBenchmark;
    }
}
function inputs() {
    return { mode: $('mode').value, level: $('level').value, size: $('size').value, page: 1 };
}
function row(values, parent) {
    const tr = document.createElement('tr');
    values.forEach((value) => {
        const td = document.createElement('td');
        td.textContent = String(value);
        tr.appendChild(td);
    });
    parent.appendChild(tr);
    return tr;
}
async function stats() {
    const s = await api('stats');
    $('count').textContent = nf(s.count) + ' log trong CSDL';
}
// Tải log và cập nhật bảng, thời gian, cursor.
async function load(candidate, candidateStep = 0, candidateHistory = ['']) {
    status('Đang truy vấn...');
    const r = await api('feed', {
        ...candidate,
        cursor: candidate.mode === 'keyset' ? candidateHistory[candidateStep] : '',
    });
    settings = candidate;
    step = candidateStep;
    history = candidateHistory;
    current = r;
    $('logs').replaceChildren();
    r.rows.forEach((log) => {
        const tr = row(
            [log.id, log.created_at, log.level, log.model, log.message, nf(log.tokens)],
            $('logs'),
        );
        const span = document.createElement('span');
        span.className = 'level ' + log.level;
        span.textContent = log.level;
        tr.children[2].replaceChildren(span);
    });
    if (!r.rows.length) {
        const tr = row(['Không có log phù hợp.'], $('logs'));
        tr.firstChild.colSpan = 6;
    }
    $('position').textContent =
        candidate.mode === 'keyset'
            ? `Lượt ${step + 1} · Cursor`
            : `Trang ${candidate.page} · OFFSET`;
    $('time').textContent = `Truy vấn: ${r.ms} ms`;
    $('snapshot').textContent = `Mốc ID: ${nf(r.snapshot)} · ${r.rows.length} dòng`;
    $('sql').textContent = r.sql + '\n\nTham số được bind (không nối vào SQL):\n' + JSON.stringify(r.params, null, 2);
    $('page').value = candidate.page;
    status(r.has_more ? 'Đã tải log. Có thể chuyển tiếp.' : 'Đã đến cuối dữ liệu.');
}
// Bộ lọc và nút chuyển trang.
$('mode').addEventListener('change', () => {
    $('pageLabel').hidden = $('mode').value !== 'offset';
});
$('filters').addEventListener('submit', (e) => {
    e.preventDefault();
    task(async () => {
        const s = inputs();
        if (s.mode === 'offset') s.page = Number($('page').value);
        await load(s);
    });
});
$('next').onclick = () =>
    task(async () => {
        if (settings.mode === 'keyset') {
            const h = history.slice(0, step + 1);
            h.push(current.next_cursor);
            await load({ ...settings }, step + 1, h);
        } else await load({ ...settings, page: settings.page + 1 });
    });
$('prev').onclick = () =>
    task(async () => {
        if (settings.mode === 'keyset') await load({ ...settings }, step - 1, history);
        else await load({ ...settings, page: settings.page - 1 });
    });
// Tạo CSDL, sinh mẫu và chèn log mới.
$('init').onclick = () =>
    task(async () => {
        await api('init', {}, true);
        await stats();
        status('Đã tạo CSDL. Bấm Sinh dữ liệu mẫu.');
    });
$('seed').onclick = () =>
    task(async () => {
        const total = Number($('seedCount').value);
        $('progress').hidden = false;
        try {
            for (let done = 0; done < total;) {
                const batch = Math.min(5000, total - done);
                await api('seed', { count: batch }, true);
                done += batch;
                $('progress').value = (100 * done) / total;
                status(`Đã sinh ${nf(done)} / ${nf(total)} log. Giữ trang đang mở.`);
            }
            await stats();
            await load(inputs());
        } finally {
            $('progress').hidden = true;
        }
    });
$('insert').onclick = () =>
    task(async () => {
        const r = await api('insert', {}, true);
        await stats();
        status(`Đã chèn log #${r.id}. Chuyển tiếp hoặc tải từ đầu để so sánh.`);
    });
// Đo và hiển thị kết quả benchmark.
$('benchmark').onclick = () =>
    task(async () => {
        status('Đang benchmark. Với dữ liệu lớn có thể mất vài chục giây...');
        const r = await api('benchmark', { size: $('size').value, level: $('level').value }, true);
        lastBenchmark = r;
        $('benchMeta').textContent = `Lần đo: ${r.metadata.measured_at} · PHP ${r.metadata.php_version} · DB ${r.metadata.database_version} · Lọc: ${r.metadata.level || 'Tất cả'} · ${r.metadata.page_size} dòng/trang`;
        $('benchRows').replaceChildren();
        r.results.forEach((x) =>
            row(
                [
                    nf(x.offset),
                    x.offset_ms,
                    x.keyset_ms,
                    x.anchor_setup_ms,
                    x.keyset_ms > 0 ? (x.offset_ms / x.keyset_ms).toFixed(2) + '×' : 'Chưa đủ độ phân giải',
                    x.same_rows ? '✓ Khớp ID' : 'Không khớp',
                ],
                $('benchRows'),
            ),
        );
        $('explain').textContent = JSON.stringify(
            r.results.map((x) => ({
                offset: x.offset,
                OFFSET: x.explain_offset,
                Keyset: x.explain_keyset,
            })),
            null,
            2,
        );
        status(`Đã đo trên ${nf(r.total)} log phù hợp. Đọc EXPLAIN cùng thời gian để đánh giá.`);
    });
// Tải dữ liệu khi vừa mở trang.
task(async () => {
    try {
        await stats();
        await load(inputs());
    } catch {
        status('Bước đầu: kiểm tra config.php rồi bấm Tạo CSDL.');
    }
});

// Nhảy trang: giữ bộ lọc hiện tại và dùng OFFSET.
$('jumpForm').addEventListener('submit', function (e) {
    e.preventDefault();
    task(async function () {
        const pageNumber = Number($('jumpPage').value);
        if (!Number.isInteger(pageNumber) || pageNumber < 1 || pageNumber > 1000000) {
            throw new Error('Hãy nhập số trang từ 1 đến 1.000.000.');
        }
        const selected = inputs();
        selected.mode = 'offset';
        selected.page = pageNumber;
        await load(selected);
        $('mode').value = 'offset';
        $('pageLabel').hidden = false;
    });
});

// Xuất chính lần đo gần nhất; đổi bộ lọc không làm thay đổi dữ liệu đã đo.
function downloadResult(text, type, name) {
    const url = URL.createObjectURL(new Blob([text], {type}));
    const a = document.createElement('a');
    a.href = url; a.download = name; a.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}
$('exportJson').onclick = () => {
    if (lastBenchmark) downloadResult(JSON.stringify(lastBenchmark, null, 2), 'application/json', 'chude13-benchmark.json');
};
$('exportCsv').onclick = () => {
    if (!lastBenchmark) return;
    const m = lastBenchmark.metadata;
    const cells = [['measured_at','database_version','php_version','total','level','page_size','offset','offset_ms','keyset_ms','anchor_ms','ratio_offset_keyset','same_rows']];
    lastBenchmark.results.forEach(x => cells.push([m.measured_at,m.database_version,m.php_version,lastBenchmark.total,m.level || 'ALL',m.page_size,x.offset,x.offset_ms,x.keyset_ms,x.anchor_setup_ms,x.keyset_ms > 0 ? x.offset_ms / x.keyset_ms : '',x.same_rows]));
    const csv = cells.map(r => r.map(v => '"' + String(v).replace(/"/g, '""') + '"').join(',')).join('\r\n');
    downloadResult('\uFEFF' + csv, 'text/csv;charset=utf-8', 'chude13-benchmark.csv');
};
