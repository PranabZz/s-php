<?php

require_once __DIR__ . '/../vendor/autoload.php';

use Sphp\Core\App;
use Sphp\Core\Database;
use Sphp\Queue\JobInterface;
use Sphp\Queue\Queue;
use Sphp\Queue\Worker;

class TestRecordJob implements JobInterface
{
    public static array $ran = [];

    public function __construct(private string $label, private int $num = 1) {}

    public function handle(): void
    {
        self::$ran[] = "{$this->label}:{$this->num}";
    }
}

class TestFailingJob implements JobInterface
{
    public static int $calls = 0;

    public function handle(): void
    {
        self::$calls++;
        throw new RuntimeException('boom');
    }
}

class TestBadCtorJob implements JobInterface
{
    private string $stored;

    public function __construct(string $unmatchedParam)
    {
        $this->stored = $unmatchedParam;
    }

    public function handle(): void {}
}

$db = new Database(['connection' => 'sqlite', 'database' => ':memory:']);
$pdo = $db->connection;

$pdo->exec('CREATE TABLE jobs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    queue VARCHAR(255) NOT NULL DEFAULT "default",
    payload TEXT NOT NULL,
    attempts INTEGER DEFAULT 0,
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

// Bind in-memory DB so dispatch() uses it too
$app = new App();
$app->instance('db', $db);

$worker = new Worker($db);

// 1. dispatch() + Queue::push() round-trip with private properties, delay, and queue isolation
dispatch(new TestRecordJob('hello', 42));
Queue::push(new TestRecordJob('future'), queue: 'default', delay: 3600, db: $db);
Queue::push(new TestRecordJob('email'), queue: 'emails', db: $db);

ob_start();
$count = $worker->run(queue: 'default', stopWhenEmpty: true, backoff: 0);
ob_end_clean();

assert($count === 1, 'Expected 1 job processed on default queue');
assert(TestRecordJob::$ran === ['hello:42'], 'Expected private promoted props to survive JSON round-trip');
assert((int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE queue = 'default'")->fetchColumn() === 1, 'Delayed job should remain');
assert((int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE queue = 'emails'")->fetchColumn() === 1, 'Other queue job should remain');

// 2. Unmatched constructor param fails fast at dispatch time
$caught = false;
try {
    Queue::push(new TestBadCtorJob('x'), db: $db);
} catch (InvalidArgumentException) {
    $caught = true;
}
assert($caught, 'Expected InvalidArgumentException for unmatched constructor param');

// 3. Failing job retries up to maxTries then moves to failed_jobs
Queue::push(new TestFailingJob(), queue: 'retries', db: $db);

ob_start();
$worker->run(queue: 'retries', maxTries: 2, backoff: 0, stopWhenEmpty: true);
ob_end_clean();

assert(TestFailingJob::$calls === 2, 'Failing job should run exactly maxTries times');
assert((int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE queue = 'retries'")->fetchColumn() === 0, 'Exhausted job should be removed from jobs');
assert((int) $pdo->query("SELECT COUNT(*) FROM failed_jobs WHERE queue = 'retries'")->fetchColumn() === 1, 'Exhausted job should be recorded in failed_jobs');

// 4. Invalid payload fails immediately without retrying
$stmt = $pdo->prepare('INSERT INTO jobs (queue, payload) VALUES (?, ?)');
$stmt->execute(['bad', json_encode(['job' => stdClass::class, 'data' => []])]);

ob_start();
$worker->run(queue: 'bad', maxTries: 3, backoff: 0, stopWhenEmpty: true);
ob_end_clean();

assert((int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE queue = 'bad'")->fetchColumn() === 0, 'Bad payload should be removed');
assert((int) $pdo->query("SELECT COUNT(*) FROM failed_jobs WHERE queue = 'bad'")->fetchColumn() === 1, 'Bad payload should fail immediately');

// 5. Stale crashed reservation past maxTries fails without re-executing
$beforeCalls = TestFailingJob::$calls;
$stmt = $pdo->prepare('INSERT INTO jobs (queue, payload, attempts, reserved_at, available_at) VALUES (?, ?, ?, ?, ?)');
$stmt->execute(['crashed', json_encode(['job' => TestFailingJob::class, 'data' => []]), 3, time() - 200, time() - 200]);

ob_start();
$worker->run(queue: 'crashed', maxTries: 3, retryAfter: 90, stopWhenEmpty: true);
ob_end_clean();

assert(TestFailingJob::$calls === $beforeCalls, 'Crashed job at maxTries must not re-run');
assert((int) $pdo->query("SELECT COUNT(*) FROM failed_jobs WHERE queue = 'crashed'")->fetchColumn() === 1, 'Crashed job should move to failed_jobs');

// 6. SendWelcomeMail dispatches cleanly into jobs table
dispatch(new \App\Jobs\SendWelcomeMail('user@example.com', 'Pranab'));
$payload = json_decode((string) $pdo->query("SELECT payload FROM jobs WHERE queue = 'default' ORDER BY id DESC LIMIT 1")->fetchColumn(), true);
assert($payload['job'] === \App\Jobs\SendWelcomeMail::class, 'SendWelcomeMail class should be recorded');
assert($payload['data'] === ['email' => 'user@example.com', 'name' => 'Pranab'], 'SendWelcomeMail data should match');

echo "OK: all queue and worker checks passed.\n";
