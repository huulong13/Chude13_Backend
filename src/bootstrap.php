<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Ho_Chi_Minh');
if (PHP_SAPI !== 'cli') {
    // Bộ bài thực hành chỉ cho truy cập trực tiếp từ chính máy chạy Wamp.
    if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
        http_response_code(403);
        exit('Bản demo chỉ chạy trên localhost.');
    }
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Strict',
        'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'use_strict_mode' => true,
    ]);
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    // Khóa ký cursor chỉ nằm phía server, tách khỏi token CSRF gửi xuống client.
    $_SESSION['cursor_secret'] ??= bin2hex(random_bytes(32));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
}
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Cursor.php';
require_once __DIR__ . '/LogRepository.php';

function db(bool $selectDatabase = true): PDO
{
    return Database::connect(require dirname(__DIR__) . '/config.php', $selectDatabase);
}
function sendJson(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit();
}
function intParam(array $data, string $key, int $default, int $min, int $max): int
{
    $value = $data[$key] ?? $default;
    if (
        is_array($value) ||
        filter_var($value, FILTER_VALIDATE_INT) === false ||
        (int) $value < $min ||
        (int) $value > $max
    ) {
        throw new InvalidArgumentException("Tham số $key phải từ $min đến $max.");
    }
    return (int) $value;
}
function requirePost(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        exit();
    }
    if (!hash_equals($_SESSION['csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        sendJson(['error' => 'Phiên làm việc hết hạn. Hãy tải lại trang.'], 403);
    }
}
