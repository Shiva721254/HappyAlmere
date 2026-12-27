<?php
/**
 * HappyAlmere database dumper (CLI only, never deployed to public_html).
 *
 * Writes a plain SQL dump of every base table to stdout. Used by
 * scripts/Backup-StratoDb.ps1 (streamed over SSH to `php` on STRATO) and by the
 * restore test in strato-php/tests/verify-strato-php.ps1.
 *
 * Usage: php dump-database.php /path/to/app/bootstrap.php
 * When piped through stdin, the backup script replaces the placeholder below.
 */
declare(strict_types=1);

// STRATO's shell `php` is the cgi-fcgi SAPI, not cli, so the SAPI name alone cannot tell a shell
// run from a web request. A web request always carries REQUEST_METHOD; a shell run never does.
if (PHP_SAPI !== 'cli' && isset($_SERVER['REQUEST_METHOD'])) {
    http_response_code(404);
    exit;
}

// STRATO's shell PHP may print notices to stdout. Between the SQL lines they make a backup unrestorable.
ini_set('display_errors', 'stderr');

$bootstrapPath = $argv[1] ?? '__REMOTE_BOOTSTRAP__';
require $bootstrapPath;

$pdo = happy_pdo();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
// PHP 8.5 deprecates the old name of this constant; the new one exists since PHP 8.4.
$bufferedQuery = class_exists('Pdo\Mysql') ? Pdo\Mysql::ATTR_USE_BUFFERED_QUERY : PDO::MYSQL_ATTR_USE_BUFFERED_QUERY;

// Every base table, so new tables (for example schema_migrations) are never forgotten.
$tables = [];
foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM) as $row) {
    $tables[] = (string) $row[0];
}
sort($tables);

// One consistent snapshot across all tables (InnoDB).
$pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
$pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');

echo "-- HappyAlmere database backup (UTC: " . gmdate('Y-m-d H:i:s') . ")\n";
echo "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET UNIQUE_CHECKS = 0;\n\n";

$totalRows = 0;
foreach ($tables as $t) {
    $q = '`' . str_replace('`', '``', $t) . '`';
    $create = $pdo->query("SHOW CREATE TABLE $q")->fetch(PDO::FETCH_NUM);
    echo "DROP TABLE IF EXISTS $q;\n" . $create[1] . ";\n\n";

    $count = 0;
    // Unbuffered: photos can make a table larger than PHP's memory limit.
    $rows = $pdo->prepare("SELECT * FROM $q", [$bufferedQuery => false]);
    $rows->execute();
    while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
        $cols = array_map(static fn(string $c): string => '`' . str_replace('`', '``', $c) . '`', array_keys($row));
        $vals = array_map(static fn($v): string => match (true) {
            $v === null => 'NULL',
            // Photos are bytes, not text. As hex they survive the SSH stream and every text encoding.
            preg_match('//u', (string) $v) !== 1 => '0x' . bin2hex((string) $v),
            default => $pdo->quote((string) $v),
        }, array_values($row));
        echo "INSERT INTO $q (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");\n";
        $count++;
    }
    $totalRows += $count;
    echo "-- table $t rows $count\n\n";
}
$pdo->exec('COMMIT');

echo "SET UNIQUE_CHECKS = 1;\nSET FOREIGN_KEY_CHECKS = 1;\n";
// The backup script refuses a file without this line: it proves the stream was not cut off.
echo "-- HappyAlmere backup complete: " . count($tables) . " tables, $totalRows rows\n";
