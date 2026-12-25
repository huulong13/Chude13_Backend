<?php
declare(strict_types=1);
require __DIR__ . '/src/bootstrap.php';
try {
    $action = $_GET['action'] ?? 'feed';
    if (!is_string($action)) {
        throw new InvalidArgumentException('Action không hợp lệ.');
    }
    if (in_array($action, ['init', 'seed', 'insert', 'benchmark'], true)) {
        requirePost();
    }
    if ($action === 'init') {
        // Schema cố định, không nhận SQL từ người dùng. Không xóa dữ liệu đã tồn tại.
        $pdo = db(false);
        foreach (explode(';', file_get_contents(__DIR__ . '/database/schema.sql')) as $sql) {
            if (trim($sql) !== '') {
                $pdo->exec($sql);
            }
        }
        sendJson(['ok' => true, 'message' => 'Đã tạo CSDL và bảng.']);
    }
    $repo = new LogRepository(db());
    if ($action === 'stats') {
        sendJson(['count' => (int) db()->query('SELECT COUNT(*) FROM ai_logs')->fetchColumn()]);
    }
    if ($action === 'seed') {
        $count = intParam($_POST, 'count', 5000, 1, 5000);
        $repo->seed($count);
        sendJson(['added' => $count]);
    }
    if ($action === 'insert') {
        sendJson(['id' => $repo->insertLive()]);
    }
    $input = $action === 'benchmark' ? $_POST : $_GET;
    $size = intParam($input, 'size', 20, 1, 100);
    $level = $input['level'] ?? '';
    if (!is_string($level) || !in_array($level, ['', 'INFO', 'WARN', 'ERROR'], true)) {
        throw new InvalidArgumentException('Mức log không hợp lệ.');
    }
    if ($action === 'benchmark') {
        set_time_limit(180);
        sendJson($repo->benchmark($size, $level));
    }
    if ($action !== 'feed') {
        sendJson(['error' => 'Không có chức năng này.'], 404);
    }
    $mode = $_GET['mode'] ?? 'keyset';
    if (!is_string($mode) || !in_array($mode, ['keyset', 'offset'], true)) {
        throw new InvalidArgumentException('Mode phải là keyset hoặc offset.');
    }
    $page = intParam($_GET, 'page', 1, 1, 1000000);
    $cursor = $_GET['cursor'] ?? '';
    if (!is_string($cursor)) {
        throw new InvalidArgumentException('Cursor không hợp lệ.');
    }
    sendJson($repo->feed($mode, $size, $page, $level, $cursor, $_SESSION['cursor_secret']));
} catch (InvalidArgumentException $e) {
    sendJson(['error' => $e->getMessage()], 400);
} catch (Throwable $e) {
    error_log((string) $e);
    sendJson(
        [
            'error' =>
                'Chưa kết nối được dữ liệu. Kiểm tra Wamp, cổng/tài khoản ở config.php và bấm “Tạo CSDL”.',
        ],
        500,
    );
}
