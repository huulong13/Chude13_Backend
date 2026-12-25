<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit();
}
require dirname(__DIR__) . '/src/bootstrap.php';
function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    echo 'PASS: ' . $message . PHP_EOL;
}
function rejects(callable $fn, string $message): void
{
    try {
        $fn();
    } catch (InvalidArgumentException $e) {
        check(true, $message);
        return;
    }
    check(false, $message);
}
$pdo = db();
// Bảng tạm chỉ trên kết nối test; bảng thật không bị tác động.
$pdo->exec('CREATE TEMPORARY TABLE ai_logs (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, created_at DATETIME NOT NULL,
 level VARCHAR(10) NOT NULL, model VARCHAR(50) NOT NULL, message VARCHAR(255) NOT NULL,
 tokens INT UNSIGNED NOT NULL, INDEX idx_feed(created_at,id),
 INDEX idx_level_feed(level,created_at,id)) ENGINE=InnoDB');
$repo = new LogRepository($pdo);
$secret = 'test-secret';
check($repo->feed('keyset', 7, 1, '', '', $secret)['rows'] === [], 'Bảng rỗng');
$repo->seed(103);
// Thứ tự thời gian và ID cố tình không cùng chiều để phát hiện code chỉ seek theo ID.
$pdo->exec("UPDATE ai_logs SET created_at='2024-01-01 00:00:00' WHERE MOD(id,9)=0");
foreach (['', 'INFO', 'ERROR'] as $level) {
    $expected = $repo->query('offset', 101, 0, $repo->maxId(), $level)['rows'];
    // Tất cả có 103 dòng: truy vấn chuẩn đầy đủ riêng.
    $s = $pdo->prepare(
        'SELECT id FROM ai_logs' .
            ($level ? ' WHERE level=?' : '') .
            ' ORDER BY created_at DESC,id DESC',
    );
    $s->execute($level ? [$level] : []);
    $expectedIds = array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
    $actual = [];
    $cursor = '';
    $rounds = 0;
    do {
        $page = $repo->feed('keyset', 7, 1, $level, $cursor, $secret);
        $actual = array_merge($actual, array_map('intval', array_column($page['rows'], 'id')));
        $cursor = $page['next_cursor'] ?? '';
        check(++$rounds < 100, 'Không lặp vô tận');
    } while ($page['has_more']);
    check($actual === $expectedIds, 'Duyệt đủ, đúng thứ tự, không trùng; filter=' . $level);
}
$first = $repo->feed('keyset', 7, 1, '', '', $secret);
$token = $first['next_cursor'];
rejects(fn() => $repo->feed('keyset', 7, 1, '', $token . 'x', $secret), 'Chặn cursor bị sửa');
rejects(fn() => $repo->feed('keyset', 10, 1, '', $token, $secret), 'Chặn đổi page size');
rejects(fn() => $repo->feed('keyset', 7, 1, 'ERROR', $token, $secret), 'Chặn đổi bộ lọc');
rejects(fn() => $repo->feed('keyset', 7, 1, '', $token, 'other'), 'Chặn cursor phiên khác');
$nextBefore = $repo->feed('keyset', 7, 1, '', $token, $secret);
$repo->insertLive();
$nextAfter = $repo->feed('keyset', 7, 1, '', $token, $secret);
check(
    array_column($nextBefore['rows'], 'id') === array_column($nextAfter['rows'], 'id'),
    'Log mới không dịch trang cursor',
);
$newFirst = $repo->feed('keyset', 7, 1, '', '', $secret);
check((int) $newFirst['rows'][0]['id'] === $repo->maxId(), 'Tải từ đầu thấy log mới');
check($repo->feed('offset', 7, 10000, '', '', $secret)['rows'] === [], 'Trang OFFSET vượt dữ liệu');
$payload = Cursor::decode($token, $secret, hash('sha256', ':7'));
$pdo->prepare('DELETE FROM ai_logs WHERE id=?')->execute([$payload['id']]);
check(
    array_column($repo->feed('keyset', 7, 1, '', $token, $secret)['rows'], 'id') ===
        array_column($nextBefore['rows'], 'id'),
    'Cursor vẫn chạy khi dòng mốc bị xóa',
);
$measurement = $repo->benchmark(7, '');
check($measurement['metadata']['query_limit'] === 8, 'Metadata ghi dung LIMIT k+1');
foreach ($measurement['results'] as $r) {
    check(count($r['offset_samples_ms']) === 5 && count($r['keyset_samples_ms']) === 5, 'Du nam mau benchmark');
    check($r['same_rows'], 'Benchmark cùng ID tại offset ' . $r['offset']);
}
echo "Hoàn tất. Bảng tạm tự mất khi kết nối đóng.\n";
