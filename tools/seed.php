<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Chạy bằng PHP CLI.');
}
require dirname(__DIR__) . '/src/bootstrap.php';
$count = filter_var($argv[1] ?? '100000', FILTER_VALIDATE_INT);
if ($count === false || $count < 1 || $count > 1000000) {
    exit("Dùng: php tools/seed.php 1000000\n");
}
$repo = new LogRepository(db());
for ($done = 0; $done < $count; ) {
    $batch = min(5000, $count - $done);
    $repo->seed($batch);
    $done += $batch;
    echo "Đã thêm $done / $count log\n";
}
