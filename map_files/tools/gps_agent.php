<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

function gpsAgentOutput(array $message): void
{
    $line = json_encode($message, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    if (fwrite(STDOUT, $line) !== strlen($line)) {
        throw new RuntimeException('Cannot write the complete result to stdout.');
    }
}

$command = implode(' ', array_slice($argv, 1));
if ($command === 'ssh') {
    $original = getenv('SSH_ORIGINAL_COMMAND');
    $command = $original === false || $original === '' ? 'check' : $original;
}
$parameters = [];
$mode = $command;
if (preg_match('/\Apage (0|[1-9][0-9]{0,19})(?: ([1-9][0-9]{0,4}))?\z/', $command, $page)) {
    $afterId = $page[1];
    $limit = (int) ($page[2] ?? 10000);
    if ($limit <= 10000 && (strlen($afterId) < 20 || strcmp($afterId, '18446744073709551615') <= 0)) {
        $mode = 'page';
        $parameters = [$afterId];
    }
}
if (!in_array($mode, ['check', 'schema', 'export'], true) && $parameters === []) {
    fwrite(STDERR, "Usage: php gps_agent.php check|schema|export|page <after-id> [limit]\n");
    exit(2);
}

try {
    $sql = match ($mode) {
        'check' => 'SELECT EXISTS (SELECT 1 FROM tracker_log) AS has_rows',
        'schema' => 'SHOW FULL COLUMNS FROM tracker_log',
        'export' => 'SELECT * FROM tracker_log',
        'page' => 'SELECT * FROM tracker_log WHERE id > CAST(? AS UNSIGNED) ORDER BY id LIMIT ' . $limit,
    };

    require_once __DIR__ . '/../bootstrap.php';
    if (!isset($pdo) || !($pdo instanceof PDO)) {
        throw new RuntimeException('FREGAT database connection is unavailable.');
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(Pdo\Mysql::ATTR_USE_BUFFERED_QUERY, false);
    $pdo->exec('START TRANSACTION READ ONLY');
    if ($parameters === []) {
        $statement = $pdo->query($sql);
    } else {
        $statement = $pdo->prepare($sql);
        $statement->execute($parameters);
    }

    $columns = [];
    for ($column = 0; $column < $statement->columnCount(); $column++) {
        $columns[] = $statement->getColumnMeta($column)['name'];
    }
    gpsAgentOutput(['columns' => $columns]);

    $count = 0;
    while (($row = $statement->fetch(PDO::FETCH_NUM)) !== false) {
        foreach ($row as &$value) {
            if (is_string($value) && preg_match('//u', $value) !== 1) {
                $value = ['base64' => base64_encode($value)];
            }
        }
        unset($value);
        gpsAgentOutput(['row' => $row]);
        $count++;
    }
    $statement->closeCursor();
    $pdo->exec('ROLLBACK');
    gpsAgentOutput(['rows' => $count]);
} catch (PDOException $error) {
    $state = $error->errorInfo[0] ?? $error->getCode();
    $code = $error->errorInfo[1] ?? 0;
    fwrite(STDERR, sprintf("GPS database request failed (SQLSTATE %s, MySQL %d).\n", $state, $code));
    exit(1);
} catch (RuntimeException $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
} catch (Throwable) {
    fwrite(STDERR, "GPS agent could not complete the request. Check PHP 8.4+ and pdo_mysql.\n");
    exit(1);
}
