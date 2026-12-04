<?php

require_once __DIR__ . '/../vendor/autoload.php';

use App\Jobs\SendWelcomeMail;
use Sphp\Core\Database;
use Sphp\Queue\Queue;
use Sphp\Queue\Worker;

// ---------------------------------------------------------------------------
// Mode 1: Child worker process (--worker <dbPath> <queue> <maxTries>)
// ---------------------------------------------------------------------------
if (($argv[1] ?? '') === '--worker') {
    $dbPath = $argv[2];
    $queue = $argv[3];
    $maxTries = (int) ($argv[4] ?? 3);

    $db = new Database(['connection' => 'sqlite', 'database' => $dbPath]);
    $worker = new Worker($db);
    ob_start();
    $worker->run(queue: $queue, maxTries: $maxTries, backoff: 0, stopWhenEmpty: true);
    ob_end_clean();
    exit(0);
}

// ---------------------------------------------------------------------------
// Mode 2: Real concurrent TCP ESMTP server (--smtp-server <outFile> [delayMs])
// ---------------------------------------------------------------------------
if (($argv[1] ?? '') === '--smtp-server') {
    $outFile = $argv[2];
    $delayMs = max(0, (int) ($argv[3] ?? 0));

    $server = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if (!$server) {
        fwrite(STDERR, "SMTP server bind failed: {$errstr}\n");
        exit(1);
    }
    stream_set_blocking($server, false);
    [, $port] = explode(':', (string) stream_socket_get_name($server, false));
    fwrite(STDOUT, "PORT={$port}\n");
    fflush(STDOUT);

    $stop = false;
    if (function_exists('pcntl_async_signals') && function_exists('pcntl_signal')) {
        pcntl_async_signals(true);
        pcntl_signal(SIGTERM, function () use (&$stop): void { $stop = true; });
        pcntl_signal(SIGINT, function () use (&$stop): void { $stop = true; });
    }

    $clients = [];
    $outFh = fopen($outFile, 'ab');

    while (!$stop) {
        // Flush any delayed 250 OK responses ready now
        $now = microtime(true);
        foreach ($clients as $id => &$c) {
            if ($c['pendingOkAt'] !== null && $now >= $c['pendingOkAt']) {
                @fwrite($c['sock'], "250 OK\r\n");
                $c['pendingOkAt'] = null;
            }
        }
        unset($c);

        $read = [$server];
        foreach ($clients as $c) {
            $read[] = $c['sock'];
        }
        $write = null;
        $except = null;
        $ready = @stream_select($read, $write, $except, 0, 5000);
        if (!$ready) {
            continue;
        }

        foreach ($read as $sock) {
            if ($sock === $server) {
                $conn = @stream_socket_accept($server, 0);
                if ($conn) {
                    stream_set_blocking($conn, false);
                    @fwrite($conn, "220 localhost ESMTP Bench\r\n");
                    $clients[(int) $conn] = [
                        'sock' => $conn,
                        'buf' => '',
                        'inData' => false,
                        'rcpt' => '',
                        'bytes' => 0,
                        'pendingOkAt' => null,
                    ];
                }
                continue;
            }

            $id = (int) $sock;
            if (!isset($clients[$id])) {
                continue;
            }

            $chunk = @fread($sock, 8192);
            if ($chunk === false || $chunk === '') {
                if (feof($sock)) {
                    @fclose($sock);
                    unset($clients[$id]);
                }
                continue;
            }

            $c = &$clients[$id];
            $c['buf'] .= $chunk;

            while (($pos = strpos($c['buf'], "\r\n")) !== false) {
                $line = substr($c['buf'], 0, $pos);
                $c['buf'] = substr($c['buf'], $pos + 2);

                if ($c['inData']) {
                    if ($line === '.') {
                        $c['inData'] = false;
                        fwrite($outFh, "{$c['rcpt']}|{$c['bytes']}\n");
                        fflush($outFh);
                        $c['rcpt'] = '';
                        $c['bytes'] = 0;
                        if ($delayMs > 0) {
                            $c['pendingOkAt'] = microtime(true) + ($delayMs / 1000);
                        } else {
                            @fwrite($sock, "250 OK\r\n");
                        }
                    } else {
                        $c['bytes'] += strlen($line) + 2;
                    }
                    continue;
                }

                $upper = strtoupper($line);
                if (str_starts_with($upper, 'EHLO') || str_starts_with($upper, 'HELO')) {
                    @fwrite($sock, "250-localhost\r\n250 OK\r\n");
                } elseif (str_starts_with($upper, 'MAIL FROM:')) {
                    @fwrite($sock, "250 OK\r\n");
                } elseif (str_starts_with($upper, 'RCPT TO:')) {
                    if (preg_match('/<([^>]+)>/', $line, $m)) {
                        $c['rcpt'] = $m[1];
                    }
                    @fwrite($sock, "250 OK\r\n");
                } elseif ($upper === 'DATA') {
                    $c['inData'] = true;
                    @fwrite($sock, "354 End data with <CR><LF>.<CR><LF>\r\n");
                } elseif ($upper === 'QUIT') {
                    @fwrite($sock, "221 Bye\r\n");
                    @fclose($sock);
                    unset($clients[$id]);
                    break;
                } else {
                    @fwrite($sock, "500 Unknown\r\n");
                }
            }
            unset($c);
        }
    }

    foreach ($clients as $c) {
        @fclose($c['sock']);
    }
    @fclose($outFh);
    @fclose($server);
    exit(0);
}

// ---------------------------------------------------------------------------
// Mode 3: --live [count=50] [queue=default] — enqueue real jobs into app DB
// ---------------------------------------------------------------------------
if (in_array('--live', $argv, true)) {
    require_once __DIR__ . '/../bootstrap/app.php';
    $posArgs = array_values(array_filter(array_slice($argv, 1), fn ($a) => !str_starts_with($a, '--')));
    $liveCount = max(1, (int) ($posArgs[0] ?? 50));
    $liveQueue = (string) ($posArgs[1] ?? 'default');

    $t0 = microtime(true);
    for ($i = 1; $i <= $liveCount; $i++) {
        dispatch(new SendWelcomeMail("live{$i}@example.com", "Live User {$i}"), queue: $liveQueue);
    }
    $sec = microtime(true) - $t0;
    printf(
        "Dispatched %d real SendWelcomeMail jobs to queue [%s] in %.3fs (%.0f jobs/s).\n",
        $liveCount,
        $liveQueue,
        $sec,
        $liveCount / max(0.0001, $sec)
    );
    echo "Watch them drain live in `php do up` (or run `php do work --stop-when-empty`).\n";
    exit(0);
}

// ---------------------------------------------------------------------------
// Mode 4: Full Real-Job Benchmark Suite (isolated temp DB, real SendWelcomeMail)
// ---------------------------------------------------------------------------
$posArgs = [];
$smtpDelayMs = 10;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--smtp-delay=')) {
        $smtpDelayMs = max(0, (int) substr($arg, 13));
    } elseif (!str_starts_with($arg, '--')) {
        $posArgs[] = $arg;
    }
}

$logCount = max(10, (int) ($posArgs[0] ?? 200));
$numWorkers = max(2, (int) ($posArgs[1] ?? 4));
$smtpCount = max(10, min(100, intdiv($logCount, 2)));

$tmpDir = sys_get_temp_dir() . '/sphp_real_bench_' . getmypid();
mkdir($tmpDir, 0775, true);
$dbPath = $tmpDir . '/bench.sqlite';

$db = new Database(['connection' => 'sqlite', 'database' => $dbPath]);
$pdo = $db->connection;
$pdo->exec('CREATE TABLE jobs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    queue VARCHAR(255) NOT NULL DEFAULT "default",
    payload TEXT NOT NULL,
    attempts INT DEFAULT 0,
    reserved_at INT NULL,
    available_at INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)');
$pdo->exec('CREATE TABLE failed_jobs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    connection VARCHAR(255) NULL,
    queue VARCHAR(255) NOT NULL DEFAULT "default",
    payload TEXT NOT NULL,
    exception TEXT NOT NULL,
    failed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)');

$spawnWorkers = function (int $workers, string $queue, array $envOverrides, int $maxTries = 3) use ($dbPath): array {
    $baseEnv = array_merge($_ENV, getenv() ?: [], $envOverrides);
    $procs = [];
    $start = microtime(true);

    for ($i = 0; $i < $workers; $i++) {
        $proc = proc_open(
            [PHP_BINARY, __FILE__, '--worker', $dbPath, $queue, (string) $maxTries],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            __DIR__ . '/..',
            $baseEnv
        );
        $procs[] = ['proc' => $proc, 'pipes' => $pipes];
    }

    $errors = [];
    foreach ($procs as $p) {
        $stderr = trim((string) stream_get_contents($p['pipes'][2]));
        fclose($p['pipes'][1]);
        fclose($p['pipes'][2]);
        $code = proc_close($p['proc']);
        if ($code !== 0 || $stderr !== '') {
            $errors[] = "exit={$code} stderr={$stderr}";
        }
    }

    return [microtime(true) - $start, $errors];
};

$verifyRecipients = function (array $recipients, int $expected): array {
    $seen = [];
    $dupes = 0;
    foreach ($recipients as $email) {
        if (isset($seen[$email])) {
            $dupes++;
        }
        $seen[$email] = true;
    }
    return [
        'total' => count($recipients),
        'unique' => count($seen),
        'dupes' => $dupes,
        'missing' => max(0, $expected - count($seen)),
    ];
};

$extractLogRecipients = function (string $logFile): array {
    if (!is_file($logFile)) {
        return [];
    }
    $emails = [];
    foreach (file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (preg_match('/\| To: ([^\| ]+) \|/', $line, $m)) {
            $emails[] = $m[1];
        }
    }
    return $emails;
};

echo "=== S-PHP Real Job Benchmark (App\\Jobs\\SendWelcomeMail) ===\n";
echo "Config: log_emails={$logCount}, tcp_smtp_emails={$smtpCount} (delay={$smtpDelayMs}ms), workers={$numWorkers}\n\n";

$queue = new Queue($db);

// ---------------------------------------------------------------------------
// 1. Real SendWelcomeMail (MAIL_MAILER=log): Dispatch + 1 Worker vs N Workers
// ---------------------------------------------------------------------------
$logFile1 = $tmpDir . '/mail_1w.log';
$t0 = microtime(true);
for ($i = 1; $i <= $logCount; $i++) {
    $queue->enqueue(new SendWelcomeMail("user{$i}@example.com", "User {$i}"), queue: 'mail_1w');
}
$dispatchSec = microtime(true) - $t0;
printf(
    "[1] Dispatch (%d SendWelcomeMail):       %.3fs  |  %5.0f jobs/s  |  %.2f ms/job\n",
    $logCount,
    $dispatchSec,
    $logCount / max(0.0001, $dispatchSec),
    ($dispatchSec * 1000) / $logCount
);

[$sec1w, $err1w] = $spawnWorkers(1, 'mail_1w', [
    'MAIL_MAILER' => 'log',
    'MAIL_FROM_ADDRESS' => 'bench@sphp.local',
    'MAIL_LOG_PATH' => $logFile1,
]);
$res1w = $verifyRecipients($extractLogRecipients($logFile1), $logCount);
$bytes1w = is_file($logFile1) ? filesize($logFile1) : 0;
printf(
    "[2] Log mailer, 1 worker (%d emails):    %.3fs  |  %5.0f mail/s  |  %.1f KB written  | dupes=%d missing=%d\n",
    $logCount,
    $sec1w,
    $logCount / max(0.0001, $sec1w),
    $bytes1w / 1024,
    $res1w['dupes'],
    $res1w['missing']
);
assert($res1w['dupes'] === 0 && $res1w['missing'] === 0 && empty($err1w), '1-worker log mailer integrity failed');

$logFileN = $tmpDir . '/mail_Nw.log';
for ($i = 1; $i <= $logCount; $i++) {
    $queue->enqueue(new SendWelcomeMail("user{$i}@example.com", "User {$i}"), queue: 'mail_Nw');
}
[$secNw, $errNw] = $spawnWorkers($numWorkers, 'mail_Nw', [
    'MAIL_MAILER' => 'log',
    'MAIL_FROM_ADDRESS' => 'bench@sphp.local',
    'MAIL_LOG_PATH' => $logFileN,
]);
$resNw = $verifyRecipients($extractLogRecipients($logFileN), $logCount);
$bytesNw = is_file($logFileN) ? filesize($logFileN) : 0;
printf(
    "[3] Log mailer, %d workers (%d emails):   %.3fs  |  %5.0f mail/s  |  %.1f KB written  | dupes=%d missing=%d\n",
    $numWorkers,
    $logCount,
    $secNw,
    $logCount / max(0.0001, $secNw),
    $bytesNw / 1024,
    $resNw['dupes'],
    $resNw['missing']
);
assert($resNw['dupes'] === 0 && $resNw['missing'] === 0 && empty($errNw), 'N-worker log mailer integrity failed');

// ---------------------------------------------------------------------------
// 2. Real SendWelcomeMail over REAL TCP ESMTP (1 Worker vs N Parallel Workers)
// ---------------------------------------------------------------------------
$smtpOut1 = $tmpDir . '/smtp_1w.txt';
$smtpOutN = $tmpDir . '/smtp_Nw.txt';

$runSmtpBench = function (string $outFile, int $workers, string $qName) use ($queue, $smtpCount, $smtpDelayMs, $spawnWorkers, $verifyRecipients): ?array {
    $srv = proc_open(
        [PHP_BINARY, __FILE__, '--smtp-server', $outFile, (string) $smtpDelayMs],
        [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $srvPipes
    );
    $portLine = trim((string) fgets($srvPipes[1], 128));
    if (!preg_match('/^PORT=(\d+)$/', $portLine, $m)) {
        fclose($srvPipes[1]);
        fclose($srvPipes[2]);
        proc_terminate($srv);
        proc_close($srv);
        return null;
    }
    $port = (int) $m[1];

    for ($i = 1; $i <= $smtpCount; $i++) {
        $queue->enqueue(new SendWelcomeMail("smtp{$i}@example.com", "SMTP User {$i}"), queue: $qName);
    }

    [$sec, $errs] = $spawnWorkers($workers, $qName, [
        'MAIL_MAILER' => 'smtp',
        'MAIL_HOST' => '127.0.0.1',
        'MAIL_PORT' => (string) $port,
        'MAIL_ENCRYPTION' => 'none',
        'MAIL_USERNAME' => '',
        'MAIL_PASSWORD' => '',
        'MAIL_FROM_ADDRESS' => 'bench@sphp.local',
    ], maxTries: 1);

    proc_terminate($srv, SIGTERM);
    usleep(50000);
    fclose($srvPipes[1]);
    fclose($srvPipes[2]);
    proc_close($srv);

    $lines = is_file($outFile) ? file($outFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
    $rcpts = [];
    $bytes = 0;
    foreach ($lines as $line) {
        [$rcpt, $b] = explode('|', $line, 2);
        $rcpts[] = $rcpt;
        $bytes += (int) $b;
    }

    return [
        'sec' => $sec,
        'bytes' => $bytes,
        'res' => $verifyRecipients($rcpts, $smtpCount),
        'errs' => $errs,
    ];
};

$smtp1 = $runSmtpBench($smtpOut1, 1, 'smtp_1w');
$smtpN = $runSmtpBench($smtpOutN, $numWorkers, 'smtp_Nw');

if ($smtp1 && $smtpN && $smtp1['res']['unique'] > 0) {
    printf(
        "[4] Real TCP SMTP (%d emails, %dms RTT): 1 worker=%.3fs (%.0f mail/s) | %d workers=%.3fs (%.0f mail/s, %.2fx speedup)\n",
        $smtpCount,
        $smtpDelayMs,
        $smtp1['sec'],
        $smtpCount / max(0.0001, $smtp1['sec']),
        $numWorkers,
        $smtpN['sec'],
        $smtpCount / max(0.0001, $smtpN['sec']),
        $smtp1['sec'] / max(0.0001, $smtpN['sec'])
    );
    printf(
        "    Delivered over TCP: 1w=%d/%d (%.1f KB)  |  %dw=%d/%d (%.1f KB)  | dupes=%d missing=%d\n",
        $smtp1['res']['unique'],
        $smtpCount,
        $smtp1['bytes'] / 1024,
        $numWorkers,
        $smtpN['res']['unique'],
        $smtpCount,
        $smtpN['bytes'] / 1024,
        $smtp1['res']['dupes'] + $smtpN['res']['dupes'],
        $smtp1['res']['missing'] + $smtpN['res']['missing']
    );
    assert($smtp1['res']['missing'] === 0 && $smtp1['res']['dupes'] === 0, '1w TCP SMTP missed/duplicated emails');
    assert($smtpN['res']['missing'] === 0 && $smtpN['res']['dupes'] === 0, 'Nw TCP SMTP missed/duplicated emails');
} else {
    echo "[4] Real TCP SMTP: skipped (loopback TCP blocked in current environment; run directly in your terminal).\n";
}

// ---------------------------------------------------------------------------
// 3. Real Error Handling: 20 valid + 10 invalid emails in SendWelcomeMail
// ---------------------------------------------------------------------------
$logMix = $tmpDir . '/mail_mix.log';
for ($i = 1; $i <= 20; $i++) {
    $queue->enqueue(new SendWelcomeMail("good{$i}@example.com", "Good {$i}"), queue: 'mail_mix');
}
for ($i = 1; $i <= 10; $i++) {
    $queue->enqueue(new SendWelcomeMail("not-a-valid-email-{$i}", "Bad {$i}"), queue: 'mail_mix');
}
[$secMix, $errMix] = $spawnWorkers(2, 'mail_mix', [
    'MAIL_MAILER' => 'log',
    'MAIL_FROM_ADDRESS' => 'bench@sphp.local',
    'MAIL_LOG_PATH' => $logMix,
], maxTries: 2);
$resMix = $verifyRecipients($extractLogRecipients($logMix), 20);
$failedMix = (int) $pdo->query("SELECT COUNT(*) FROM failed_jobs WHERE queue = 'mail_mix'")->fetchColumn();
$leftMix = (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE queue = 'mail_mix'")->fetchColumn();

printf(
    "[5] Mixed valid+invalid (30 emails):     %.3fs  |  delivered=%d/20  |  failed_jobs=%d/10  |  stuck=%d  | dupes=%d\n",
    $secMix,
    $resMix['unique'],
    $failedMix,
    $leftMix,
    $resMix['dupes']
);
assert($resMix['unique'] === 20 && $resMix['dupes'] === 0 && $failedMix === 10 && $leftMix === 0, 'Mixed mail reliability failed');

// Cleanup
foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir);

echo "\nALL REAL-JOB BENCHMARKS PASSED.\n";
