<?php
declare(strict_types=1);
/** Cursor có chữ ký HMAC, ràng buộc với bộ lọc, page size và phiên trình duyệt. */
final class Cursor
{
    private static function base64url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
    public static function encode(array $payload, string $secret): string
    {
        $body = self::base64url(json_encode($payload, JSON_THROW_ON_ERROR));
        return $body . '.' . hash_hmac('sha256', $body, $secret);
    }
    public static function decode(string $token, string $secret, string $scope): array
    {
        if (strlen($token) > 2048 || count(explode('.', $token)) !== 2) {
            throw new InvalidArgumentException('Cursor sai định dạng.');
        }
        [$body, $signature] = explode('.', $token);
        if (!hash_equals(hash_hmac('sha256', $body, $secret), $signature)) {
            throw new InvalidArgumentException('Cursor bị sửa hoặc thuộc phiên khác.');
        }
        $decoded = base64_decode(strtr($body, '-_', '+/'), true);
        $p = $decoded === false ? null : json_decode($decoded, true);
        if (
            !is_array($p) ||
            ($p['v'] ?? null) !== 1 ||
            ($p['scope'] ?? '') !== $scope ||
            !is_int($p['id'] ?? null) ||
            $p['id'] < 1 ||
            !is_int($p['snapshot'] ?? null) ||
            $p['snapshot'] < $p['id'] ||
            !is_string($p['time'] ?? null) ||
            !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $p['time'])
        ) {
            throw new InvalidArgumentException('Cursor không hợp lệ hoặc bộ lọc đã thay đổi.');
        }
        return $p;
    }
}
