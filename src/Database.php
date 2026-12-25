<?php
declare(strict_types=1);
final class Database
{
    public static function connect(array $config, bool $selectDatabase = true): PDO
    {
        $dsn = "mysql:host={$config['host']};port={$config['port']};charset=utf8mb4";
        if ($selectDatabase) {
            $dsn .= ';dbname=' . $config['database'];
        }
        return new PDO($dsn, $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
}
