<?php

namespace Sphp\Cache;

use PDO;
use Sphp\Core\Database;
use Throwable;

class Cache
{
    private PDO $pdo;
    private string $q;

    public function __construct(?Database $db = null)
    {
        $db ??= function_exists('app') && app()->has('db') ? app('db') : new Database();
        $this->pdo = $db->connection;
        $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $this->q = $driver === 'mysql' ? '`' : '"';
    }

    public static function store(?Database $db = null): self
    {
        return new self($db);
    }

    public function put(string $key, mixed $value, int $ttlSeconds = 3600): void
    {
        $encoded = json_encode($value, JSON_THROW_ON_ERROR);
        $expiration = time() + max(1, $ttlSeconds);
        $q = $this->q;

        $this->pdo->beginTransaction();
        try {
            $del = $this->pdo->prepare("DELETE FROM {$q}cache{$q} WHERE {$q}key{$q} = ?");
            $del->execute([$key]);

            $ins = $this->pdo->prepare(
                "INSERT INTO {$q}cache{$q} ({$q}key{$q}, {$q}value{$q}, {$q}expiration{$q}) VALUES (?, ?, ?)"
            );
            $ins->execute([$key, $encoded, $expiration]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $q = $this->q;
        $stmt = $this->pdo->prepare(
            "SELECT {$q}value{$q}, {$q}expiration{$q} FROM {$q}cache{$q} WHERE {$q}key{$q} = ? LIMIT 1"
        );
        $stmt->execute([$key]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return $default;
        }

        if ((int) $row['expiration'] <= time()) {
            $this->forget($key);
            return $default;
        }

        try {
            return json_decode((string) $row['value'], true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return $default;
        }
    }

    public function has(string $key): bool
    {
        $sentinel = new \stdClass();
        return $this->get($key, $sentinel) !== $sentinel;
    }

    public function forget(string $key): void
    {
        $q = $this->q;
        $stmt = $this->pdo->prepare("DELETE FROM {$q}cache{$q} WHERE {$q}key{$q} = ?");
        $stmt->execute([$key]);
    }

    public function remember(string $key, int $ttlSeconds, callable $callback): mixed
    {
        $sentinel = new \stdClass();
        $cached = $this->get($key, $sentinel);
        if ($cached !== $sentinel) {
            return $cached;
        }

        $value = $callback();
        $this->put($key, $value, $ttlSeconds);
        return $value;
    }

    public function flush(): void
    {
        $q = $this->q;
        $this->pdo->exec("DELETE FROM {$q}cache{$q}");
    }
}
