<?php
declare(strict_types=1);
final class LogRepository
{
    private const COLUMNS = 'id, created_at, level, model, message, tokens';
    public function __construct(private PDO $pdo) {}

    public function maxId(): int
    {
        return (int) $this->pdo->query('SELECT COALESCE(MAX(id),0) FROM ai_logs')->fetchColumn();
    }

    /** Cùng bộ lọc và thứ tự cho cả hai cách phân trang. */
    public function query(
        string $mode,
        int $limit,
        int $offset,
        int $snapshot,
        string $level,
        ?array $anchor = null,
        bool $explain = false,
    ): array {
        if (
            !in_array($mode, ['offset', 'keyset'], true) ||
            $limit < 1 ||
            $limit > 101 ||
            $offset < 0 ||
            !in_array($level, ['', 'INFO', 'WARN', 'ERROR'], true)
        ) {
            throw new InvalidArgumentException('Truy vấn không hợp lệ.');
        }
        $where = ['id <= :snapshot'];
        $params = ['snapshot' => $snapshot];
        if ($level !== '') {
            $where[] = 'level = :level';
            $params['level'] = $level;
        }
        if ($mode === 'keyset' && $anchor !== null) {
            // id phân xử khi nhiều log trùng thời gian. Mỗi placeholder dùng một lần.
            $where[] =
                '(created_at < :before_time OR (created_at = :equal_time AND id < :before_id))';
            $params += [
                'before_time' => $anchor['time'],
                'equal_time' => $anchor['time'],
                'before_id' => $anchor['id'],
            ];
        }
        $sql =
            'SELECT ' .
            self::COLUMNS .
            ' FROM ai_logs WHERE ' .
            implode(' AND ', $where) .
            ' ORDER BY created_at DESC, id DESC LIMIT :take';
        $params['take'] = $limit;
        if ($mode === 'offset') {
            $sql .= ' OFFSET :skip';
            $params['skip'] = $offset;
        }
        $statement = $this->pdo->prepare(($explain ? 'EXPLAIN ' : '') . $sql);
        foreach ($params as $name => $value) {
            $statement->bindValue(
                ':' . $name,
                $value,
                is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR,
            );
        }
        $start = hrtime(true);
        $statement->execute();
        $rows = $statement->fetchAll();
        return ['rows' => $rows, 'ms' => round((hrtime(true) - $start) / 1e6, 3), 'sql' => $sql, 'params' => $params];
    }

    public function feed(
        string $mode,
        int $size,
        int $page,
        string $level,
        string $token,
        string $secret,
    ): array {
        $scope = hash('sha256', $level . ':' . $size);
        $anchor = null;
        $snapshot = $this->maxId();
        if ($mode === 'keyset' && $token !== '') {
            $anchor = Cursor::decode($token, $secret, $scope);
            $snapshot = $anchor['snapshot'];
        }
        $result = $this->query($mode, $size + 1, ($page - 1) * $size, $snapshot, $level, $anchor);
        $hasMore = count($result['rows']) > $size;
        $rows = array_slice($result['rows'], 0, $size);
        $last = $rows ? $rows[count($rows) - 1] : null;
        $next =
            $hasMore && $last
                ? Cursor::encode(
                    [
                        'v' => 1,
                        'scope' => $scope,
                        'id' => (int) $last['id'],
                        'time' => $last['created_at'],
                        'snapshot' => $snapshot,
                    ],
                    $secret,
                )
                : null;
        return [
            'rows' => $rows,
            'has_more' => $hasMore,
            'next_cursor' => $next,
            'snapshot' => $snapshot,
            'ms' => $result['ms'],
            'sql' => $result['sql'],
            'params' => $result['params'],
        ];
    }

    public function insertLive(): int
    {
        $s = $this->pdo->prepare(
            'INSERT INTO ai_logs (created_at,level,model,message,tokens) VALUES (?, ?, ?, ?, ?)',
        );
        $s->execute([
            date('Y-m-d H:i:s'),
            'INFO',
            'demo-model',
            'Log mới giả lập để thử dữ liệu thay đổi',
            128,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** Chỉ sinh log giả lập, không gọi API AI và không cần API key. */
    public function seed(int $count): void
    {
        if ($count < 1 || $count > 5000) {
            throw new InvalidArgumentException('Mỗi lượt sinh từ 1 đến 5000 log.');
        }
        $start = $this->maxId();
        $levels = ['INFO', 'INFO', 'WARN', 'ERROR'];
        $messages = [
            'Hoàn tất tóm tắt bài viết',
            'Sinh câu trả lời hội thoại',
            'Phân loại phản hồi người dùng',
            'Tạo embedding cho tài liệu',
            'Cảnh báo độ trễ phản hồi',
            'Ghi nhận lượt xử lý yêu cầu',
        ];
        $this->pdo->beginTransaction();
        try {
            for ($i = 0; $i < $count; $i += 500) {
                $values = [];
                $args = [];
                for ($j = $i; $j < min($i + 500, $count); $j++) {
                    $n = $start + $j;
                    // 4 log cùng timestamp để kiểm tra tie-breaker id.
                    $time = date('Y-m-d H:i:s', strtotime('2025-01-01 00:00:00') + intdiv($n, 4));
                    $values[] = '(?,?,?,?,?)';
                    array_push(
                        $args,
                        $time,
                        $levels[$n % 4],
                        'demo-model-' . (($n % 3) + 1),
                        $messages[$n % count($messages)] . ' #' . ($n + 1),
                        50 + ($n % 1950),
                    );
                }
                $this->pdo
                    ->prepare(
                        'INSERT INTO ai_logs (created_at,level,model,message,tokens) VALUES ' .
                            implode(',', $values),
                    )
                    ->execute($args);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** Đo cùng tập kết quả, cùng projection và LIMIT. Không tính thời gian tìm anchor. */
    public function benchmark(int $size, string $level): array
    {
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->pdo->beginTransaction();
        try {
            $snapshot = $this->maxId();
            $s = $this->pdo->prepare(
                'SELECT COUNT(*) FROM ai_logs WHERE id <= ?' .
                    ($level !== '' ? ' AND level = ?' : ''),
            );
            $s->execute($level !== '' ? [$snapshot, $level] : [$snapshot]);
            $total = (int) $s->fetchColumn();
            $offsets = array_values(
                array_unique([
                    0,
                    min(1000, max(0, $total - $size)),
                    min(10000, max(0, $total - $size)),
                    min(100000, max(0, $total - $size)),
                    max(0, $total - $size),
                ]),
            );
            $output = [];
            foreach ($offsets as $offset) {
                $anchor = null;
                $anchorMs = 0.0;
                if ($offset > 0) {
                    $boundary = $this->query('offset', 1, $offset - 1, $snapshot, $level);
                    $r = $boundary['rows'][0];
                    $anchor = ['time' => $r['created_at'], 'id' => (int) $r['id']];
                    $anchorMs = $boundary['ms'];
                }
                $times = ['offset' => [], 'keyset' => []];
                $data = [];
                // Một lượt warm-up, năm lượt đo, luân phiên thứ tự để giảm thiên lệch cache.
                for ($run = 0; $run < 6; $run++) {
                    foreach ($run % 2 ? ['keyset', 'offset'] : ['offset', 'keyset'] as $mode) {
                        $q = $this->query($mode, $size + 1, $offset, $snapshot, $level, $anchor);
                        if ($run > 0) {
                            $times[$mode][] = $q['ms'];
                        }
                        $data[$mode] = $q['rows'];
                    }
                }
                foreach ($times as &$series) {
                    sort($series);
                }
                unset($series);
                $output[] = [
                    'offset' => $offset,
                    'offset_ms' => $times['offset'][2],
                    'keyset_ms' => $times['keyset'][2],
                    'anchor_setup_ms' => $anchorMs,
                    'offset_samples_ms' => $times['offset'],
                    'keyset_samples_ms' => $times['keyset'],
                    'same_rows' =>
                        array_column($data['offset'], 'id') === array_column($data['keyset'], 'id'),
                    'explain_offset' => $this->query(
                        'offset',
                        $size + 1,
                        $offset,
                        $snapshot,
                        $level,
                        null,
                        true,
                    )['rows'],
                    'explain_keyset' => $this->query(
                        'keyset',
                        $size + 1,
                        $offset,
                        $snapshot,
                        $level,
                        $anchor,
                        true,
                    )['rows'],
                ];
            }
            $this->pdo->commit();
            return ['total' => $total, 'results' => $output, 'metadata' => [
                'measured_at' => date(DATE_ATOM), 'php_version' => PHP_VERSION,
                'database_version' => $this->pdo->getAttribute(PDO::ATTR_SERVER_VERSION),
                'page_size' => $size, 'query_limit' => $size + 1, 'level' => $level,
                'snapshot' => $snapshot, 'warmup_runs' => 1, 'measured_runs' => 5,
                'timing_scope' => 'execute + fetchAll; warm cache; anchor excluded'
            ]];
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
}
