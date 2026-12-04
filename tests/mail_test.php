<?php

require_once __DIR__ . '/../vendor/autoload.php';

use App\Jobs\SendWelcomeMail;
use Sphp\Core\App;
use Sphp\Core\Database;
use Sphp\Queue\Worker;
use Sphp\Services\SMTPMailer;

// Tiny real TCP SMTP sink (child process) for wire-protocol verification
if (($argv[1] ?? '') === '--smtp-sink') {
    $transcriptFile = $argv[2];
    $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if (!$server) {
        fwrite(STDERR, "Failed to bind SMTP sink: {$errstr}\n");
        exit(1);
    }
    $name = stream_socket_get_name($server, false);
    [, $port] = explode(':', $name);
    fwrite(STDOUT, "PORT={$port}\n");
    fflush(STDOUT);

    $conn = @stream_socket_accept($server, 5);
    if (!$conn) {
        exit(1);
    }

    $log = '';
    fwrite($conn, "220 localhost ESMTP Sink\r\n");
    $inData = false;
    while (($line = fgets($conn, 4096)) !== false) {
        $log .= $line;
        if ($inData) {
            if ($line === ".\r\n") {
                $inData = false;
                fwrite($conn, "250 OK queued\r\n");
            }
            continue;
        }
        $cmd = strtoupper(substr(trim($line), 0, 4));
        if ($cmd === 'EHLO') {
            fwrite($conn, "250-localhost\r\n250 OK\r\n");
        } elseif ($cmd === 'MAIL' || $cmd === 'RCPT') {
            fwrite($conn, "250 OK\r\n");
        } elseif ($cmd === 'DATA') {
            $inData = true;
            fwrite($conn, "354 End data with <CR><LF>.<CR><LF>\r\n");
        } elseif ($cmd === 'QUIT') {
            fwrite($conn, "221 Bye\r\n");
            break;
        } else {
            fwrite($conn, "500 Unknown command\r\n");
        }
    }

    fclose($conn);
    fclose($server);
    file_put_contents($transcriptFile, $log);
    exit(0);
}

$db = new Database(['connection' => 'sqlite', 'database' => ':memory:']);
$pdo = $db->connection;
$pdo->exec('CREATE TABLE jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, queue TEXT, payload TEXT, attempts INT DEFAULT 0, reserved_at INT NULL, available_at INT NULL)');
$pdo->exec('CREATE TABLE failed_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, connection TEXT, queue TEXT, payload TEXT, exception TEXT)');

$app = new App();
$app->instance('db', $db);
$worker = new Worker($db);

// 1. Test MAIL_MAILER=log end-to-end via real SendWelcomeMail job
$debugLog = __DIR__ . '/../public/storage/logs/debug.log';
$origDebugLog = file_exists($debugLog) ? file_get_contents($debugLog) : null;

$_ENV['MAIL_MAILER'] = 'log';
$_ENV['MAIL_FROM_ADDRESS'] = 'hello@sphp.local';
SMTPMailer::resetInstance();

dispatch(new SendWelcomeMail('pranab@example.com', 'Pranab'));
ob_start();
$ran = $worker->run(queue: 'default', stopWhenEmpty: true, backoff: 0);
ob_end_clean();

assert($ran === 1, 'Expected SendWelcomeMail job to run');
assert((int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn() === 0, 'jobs should be empty');
assert((int) $pdo->query('SELECT COUNT(*) FROM failed_jobs')->fetchColumn() === 0, 'failed_jobs should be empty');

$logContents = (string) file_get_contents($debugLog);
assert(str_contains($logContents, 'From: hello@sphp.local'), 'Log missing From');
assert(str_contains($logContents, 'To: pranab@example.com'), 'Log missing To');
assert(str_contains($logContents, '<h1>Welcome, Pranab!</h1>'), 'Log missing rendered body');

// Restore debug.log to its pre-test state
if ($origDebugLog === null) {
    @unlink($debugLog);
} else {
    file_put_contents($debugLog, $origDebugLog);
}

// 2. Test real TCP ESMTP handshake end-to-end via SendWelcomeMail + Worker
$transcriptFile = sys_get_temp_dir() . '/sphp_smtp_transcript_' . getmypid() . '.txt';
$sink = proc_open(
    [PHP_BINARY, __FILE__, '--smtp-sink', $transcriptFile],
    [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
    $pipes
);
$portLine = trim((string) fgets($pipes[1], 128));
assert(preg_match('/^PORT=(\d+)$/', $portLine, $m) === 1, "SMTP sink failed to start: {$portLine}");
$port = (int) $m[1];

$_ENV['MAIL_MAILER'] = 'smtp';
$_ENV['MAIL_HOST'] = '127.0.0.1';
$_ENV['MAIL_PORT'] = (string) $port;
$_ENV['MAIL_ENCRYPTION'] = 'none';
$_ENV['MAIL_USERNAME'] = '';
$_ENV['MAIL_PASSWORD'] = '';
SMTPMailer::resetInstance();

dispatch(new SendWelcomeMail('tcp@example.com', 'Pranab'));
ob_start();
$ran = $worker->run(queue: 'default', stopWhenEmpty: true, backoff: 0);
ob_end_clean();

fclose($pipes[1]);
fclose($pipes[2]);
$exitCode = proc_close($sink);

assert($ran === 1 && $exitCode === 0, 'Expected TCP SMTP job and sink to succeed');
assert((int) $pdo->query('SELECT COUNT(*) FROM failed_jobs')->fetchColumn() === 0, 'TCP SMTP job should not fail');

$wire = (string) file_get_contents($transcriptFile);
@unlink($transcriptFile);

assert(str_contains($wire, "EHLO "), 'Must send EHLO, not HELO');
assert(str_contains($wire, "MAIL FROM:<hello@sphp.local>\r\n"), 'Missing MAIL FROM');
assert(str_contains($wire, "RCPT TO:<tcp@example.com>\r\n"), 'Missing RCPT TO');
assert(str_contains($wire, "MIME-Version: 1.0\r\n"), 'Missing MIME-Version header');
assert(str_contains($wire, '<h1>Welcome, Pranab!</h1>'), 'Missing rendered body');
assert(str_contains($wire, "</p>\r\n.\r\nQUIT\r\n"), 'Malformed DATA terminator or QUIT');

// 3. Header injection stripped & invalid email rejected
$tmpLog = sys_get_temp_dir() . '/sphp_mail_hdr_' . getmypid() . '.log';
$mailer = SMTPMailer::getInstance(['mailer' => 'log', 'mailLogPath' => $tmpLog]);
$mailer->sendEmail('a@example.com', 'b@example.com', "Hello\r\nBcc: evil@example.com", '<p>Hi</p>');
$hdrOut = (string) file_get_contents($tmpLog);
@unlink($tmpLog);
assert(!str_contains($hdrOut, "\r") && substr_count($hdrOut, "\n") === 1, 'Header injection newlines must be stripped');

$badCaught = false;
try {
    $mailer->sendEmail('not-an-email', 'b@example.com', 'Hi', 'Body');
} catch (Exception) {
    $badCaught = true;
}
assert($badCaught, 'Invalid email must throw');

echo "OK: all mail (log + real TCP ESMTP) checks passed.\n";
