<?php

require_once __DIR__ . '/../vendor/autoload.php';

use Sphp\Cli\DevDashboard;
use Sphp\Core\Database;

$tmpDir = sys_get_temp_dir() . '/sphp_dash_test_' . getmypid();
mkdir($tmpDir . '/public/storage/logs', 0775, true);
$errLog = $tmpDir . '/public/storage/logs/error.log';
$dbgLog = $tmpDir . '/public/storage/logs/debug.log';

$db = new Database(['connection' => 'sqlite', 'database' => ':memory:']);
$pdo = $db->connection;
$pdo->exec('CREATE TABLE jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, queue TEXT, payload TEXT, attempts INT DEFAULT 0, reserved_at INT NULL, available_at INT NULL)');
$pdo->exec('CREATE TABLE failed_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, connection TEXT, queue TEXT, payload TEXT, exception TEXT)');
$pdo->exec("INSERT INTO jobs (queue, payload) VALUES ('default', '{}')");
$pdo->exec("INSERT INTO failed_jobs (connection, queue, payload, exception) VALUES ('sqlite', 'default', '{}', 'err')");

$dash = new DevDashboard(rootDir: $tmpDir, db: $db, port: 8999, queue: 'default', plain: true);
$dash->pollQueueStats();

// 1. Log tailing + truncation recovery
file_put_contents($errLog, "first error line\n");
file_put_contents($dbgLog, "debug trace\n");
assert($dash->pollLogFiles() === true, 'Expected new log lines detected');
assert($dash->pollLogFiles() === false, 'Expected no duplicate reads when unchanged');

file_put_contents($errLog, "after truncate\n"); // smaller/reset file
assert($dash->pollLogFiles() === true, 'Expected truncated log file to be re-read');

// 2. Push sample lines and verify exact frame dimensions across all 5 views & terminal sizes
$dash->pushLine('server', '13:10:02 [200] GET /dashboard?very_long_query=' . str_repeat('a', 120));
$dash->pushLine('queue', '[2026-12-04 13:10:02] Done job #1 [App\\Jobs\\SendWelcomeMail] (4ms)');

$stripAnsi = fn (string $s): string => preg_replace('/\033\[[0-9;?]*[A-Za-z]/', '', $s) ?? $s;

foreach ([[80, 24], [120, 34]] as [$cols, $rows]) {
    for ($view = 1; $view <= 5; $view++) {
        $dash->setActiveView($view);
        $frame = $dash->renderFrame($cols, $rows);
        $lines = explode("\n", $frame);
        assert(count($lines) === $rows, "View {$view} at {$cols}x{$rows}: expected {$rows} rows, got " . count($lines));
        foreach ($lines as $i => $line) {
            $plain = $stripAnsi($line);
            $w = mb_strwidth($plain, 'UTF-8');
            assert($w === $cols, "View {$view} row {$i} at {$cols}x{$rows}: expected width {$cols}, got {$w} ('{$plain}')");
        }
    }
}

// 3. Verify all 4 panels appear in view 1
$dash->setActiveView(1);
$allPlain = $stripAnsi($dash->renderFrame(110, 30));
assert(str_contains($allPlain, 'SERVER'), 'Missing SERVER panel');
assert(str_contains($allPlain, 'QUEUE'), 'Missing QUEUE panel');
assert(str_contains($allPlain, 'LOGS'), 'Missing LOGS panel');
assert(str_contains($allPlain, 'USAGE'), 'Missing USAGE panel');
assert(str_contains($allPlain, '1 pending'), 'Missing live pending job count');
assert(str_contains($allPlain, '1 failed'), 'Missing live failed job count');
assert(str_contains($allPlain, 'after truncate'), 'Missing tailed log entry');

// Cleanup temp dir
@unlink($errLog);
@unlink($dbgLog);
@rmdir($tmpDir . '/public/storage/logs');
@rmdir($tmpDir . '/public/storage');
@rmdir($tmpDir . '/public');
@rmdir($tmpDir);

echo "OK: all dev dashboard checks passed.\n";
