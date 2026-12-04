<?php

namespace Sphp\Queue;

use InvalidArgumentException;
use RuntimeException;
use Sphp\Core\Database;
use Throwable;

class Worker
{
    private JobModel $jobs;
    private bool $shouldQuit = false;

    public function __construct(?Database $db = null)
    {
        $this->jobs = new JobModel($db);
    }

    public function run(
        string $queue = 'default',
        int $maxTries = 3,
        int $sleep = 2,
        int $backoff = 5,
        int $retryAfter = 90,
        bool $once = false,
        bool $stopWhenEmpty = false,
    ): int {
        $maxTries = max(1, $maxTries);
        $sleep = max(1, $sleep);
        $backoff = max(0, $backoff);
        $retryAfter = max(1, $retryAfter);

        $this->registerSignals();
        $processed = 0;

        $this->log("Listening on queue [{$queue}] (tries={$maxTries}, sleep={$sleep}s)");

        // ponytail: no DB reconnect on idle timeout; add PDO ping/reconnect if running long-lived MySQL/Postgres daemons
        while (!$this->shouldQuit) {
            $row = $this->jobs->reserveNext($queue, $retryAfter);

            if ($row === null) {
                if ($once || $stopWhenEmpty) {
                    break;
                }
                sleep($sleep);
                continue;
            }

            $this->process($row, $maxTries, $backoff);
            $processed++;

            if ($once) {
                break;
            }
        }

        $this->log("Stopped. Processed {$processed} job(s).");
        return $processed;
    }

    public function process(array $row, int $maxTries = 3, int $backoff = 5): bool
    {
        $maxTries = max(1, $maxTries);
        $backoff = max(0, $backoff);
        $id = $row['id'];
        $attempts = (int) ($row['attempts'] ?? 1);

        if ($attempts > $maxTries) {
            $this->jobs->markFailed($row, new RuntimeException("Job #{$id} exceeded max attempts ({$maxTries})."));
            $this->log("Failed job #{$id} (exceeded max attempts {$maxTries})");
            return false;
        }

        try {
            [$jobClass, $job] = $this->resolveJob((string) ($row['payload'] ?? ''));
        } catch (Throwable $e) {
            $this->jobs->markFailed($row, $e);
            $this->log("Failed job #{$id} (invalid payload): {$e->getMessage()}");
            return false;
        }

        $start = microtime(true);
        $this->log("Processing job #{$id} [{$jobClass}] (attempt {$attempts}/{$maxTries})");

        try {
            $job->handle();
            $this->jobs->complete($id);
            $ms = (int) round((microtime(true) - $start) * 1000);
            $this->log("Done job #{$id} [{$jobClass}] ({$ms}ms)");
            return true;
        } catch (Throwable $e) {
            if ($attempts < $maxTries) {
                $delay = $backoff * $attempts;
                $this->jobs->release($id, $delay);
                $this->log("Retrying job #{$id} [{$jobClass}] in {$delay}s (attempt {$attempts}/{$maxTries}): {$e->getMessage()}");
            } else {
                $this->jobs->markFailed($row, $e);
                $this->log("Failed job #{$id} [{$jobClass}] moved to failed_jobs: {$e->getMessage()}");
            }
            return false;
        }
    }

    /**
     * @return array{0: string, 1: JobInterface}
     */
    private function resolveJob(string $rawPayload): array
    {
        $payload = json_decode($rawPayload, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($payload)) {
            throw new InvalidArgumentException('Job payload must decode to a JSON object.');
        }

        $class = $payload['job'] ?? null;
        if (!is_string($class) || $class === '' || !class_exists($class)) {
            throw new InvalidArgumentException('Job class does not exist: ' . (string) $class);
        }

        if (!is_subclass_of($class, JobInterface::class)) {
            throw new InvalidArgumentException("Job class [{$class}] must implement " . JobInterface::class . '.');
        }

        $data = $payload['data'] ?? [];
        if (!is_array($data)) {
            throw new InvalidArgumentException('Job payload "data" must be an array/object.');
        }

        return [$class, new $class(...$data)];
    }

    private function registerSignals(): void
    {
        if (!function_exists('pcntl_async_signals') || !function_exists('pcntl_signal')) {
            return;
        }

        pcntl_async_signals(true);
        $handler = function (int $signal): void {
            $this->shouldQuit = true;
            $this->log("Received signal {$signal}, shutting down after current job...");
        };
        pcntl_signal(SIGTERM, $handler);
        pcntl_signal(SIGINT, $handler);
    }

    private function log(string $message): void
    {
        echo '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
    }
}
