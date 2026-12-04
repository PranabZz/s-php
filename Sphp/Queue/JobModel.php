<?php

namespace Sphp\Queue;

use PDO;
use Sphp\Core\Database;
use Sphp\Core\Models;
use Throwable;

class JobModel extends Models
{
    protected $table = 'jobs';

    protected $fillables = [
        'queue',
        'payload',
        'attempts',
        'reserved_at',
        'available_at',
    ];

    private string $driver;

    public function __construct(?Database $db = null)
    {
        parent::__construct($db);
        $this->driver = strtolower((string) $this->db->connection->getAttribute(PDO::ATTR_DRIVER_NAME));

        if ($this->driver === 'sqlite') {
            $this->db->connection->exec('PRAGMA busy_timeout = 5000');
        }
    }

    public function reserveNext(string $queue, int $retryAfter = 90): ?array
    {
        $pdo = $this->db->connection;
        $now = time();
        $expiredBefore = $now - $retryAfter;

        $this->beginLockTransaction($pdo);
        try {
            $lockClause = $this->driver === 'sqlite' ? '' : ' FOR UPDATE SKIP LOCKED';
            $stmt = $pdo->prepare(
                "SELECT * FROM {$this->table}
                 WHERE queue = :queue
                   AND (available_at IS NULL OR available_at <= :now)
                   AND (reserved_at IS NULL OR reserved_at <= :expired_before)
                 ORDER BY id ASC
                 LIMIT 1{$lockClause}"
            );
            $stmt->execute([
                'queue' => $queue,
                'now' => $now,
                'expired_before' => $expiredBefore,
            ]);

            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                $this->rollbackLockTransaction($pdo);
                return null;
            }

            $attempts = (int) ($row['attempts'] ?? 0) + 1;
            $this->performUpdate([
                'reserved_at' => $now,
                'attempts' => $attempts,
            ], $row['id']);

            $this->commitLockTransaction($pdo);

            $row['attempts'] = $attempts;
            $row['reserved_at'] = $now;
            return $row;
        } catch (Throwable $e) {
            $this->rollbackLockTransaction($pdo);
            throw $e;
        }
    }

    public function complete(int|string $id): void
    {
        $this->performDelete($id);
    }

    public function release(int|string $id, int $delay): void
    {
        $this->performUpdate([
            'reserved_at' => null,
            'available_at' => time() + $delay,
        ], $id);
    }

    public function markFailed(array $row, Throwable $e): void
    {
        $pdo = $this->db->connection;
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO failed_jobs (connection, queue, payload, exception)
                 VALUES (:connection, :queue, :payload, :exception)'
            );
            $stmt->execute([
                'connection' => $this->driver,
                'queue' => $row['queue'] ?? 'default',
                'payload' => $row['payload'] ?? '',
                'exception' => (string) $e,
            ]);

            $this->performDelete($row['id']);
            $pdo->commit();
        } catch (Throwable $dbError) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $dbError;
        }
    }

    public function listFailed(): array
    {
        $stmt = $this->db->connection->query('SELECT * FROM failed_jobs ORDER BY id DESC');
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    public function retryFailed(?int $id = null): int
    {
        $pdo = $this->db->connection;
        if ($id !== null) {
            $stmt = $pdo->prepare('SELECT * FROM failed_jobs WHERE id = ?');
            $stmt->execute([$id]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $rows = $this->listFailed();
        }

        if (empty($rows)) {
            return 0;
        }

        $pdo->beginTransaction();
        try {
            $del = $pdo->prepare('DELETE FROM failed_jobs WHERE id = ?');
            foreach ($rows as $row) {
                $this->performCreate([
                    'queue' => $row['queue'] ?? 'default',
                    'payload' => $row['payload'] ?? '{}',
                    'attempts' => 0,
                    'reserved_at' => null,
                    'available_at' => time(),
                ]);
                $del->execute([$row['id']]);
            }
            $pdo->commit();
            return count($rows);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function flushFailed(): int
    {
        $count = (int) $this->db->connection->query('SELECT COUNT(*) FROM failed_jobs')->fetchColumn();
        $this->db->connection->exec('DELETE FROM failed_jobs');
        return $count;
    }

    private function beginLockTransaction(PDO $pdo): void
    {
        if ($this->driver === 'sqlite') {
            $pdo->exec('BEGIN IMMEDIATE');
        } else {
            $pdo->beginTransaction();
        }
    }

    private function commitLockTransaction(PDO $pdo): void
    {
        if ($this->driver === 'sqlite') {
            $pdo->exec('COMMIT');
        } else {
            $pdo->commit();
        }
    }

    private function rollbackLockTransaction(PDO $pdo): void
    {
        if ($this->driver === 'sqlite') {
            try {
                $pdo->exec('ROLLBACK');
            } catch (Throwable) {
            }
        } elseif ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}
