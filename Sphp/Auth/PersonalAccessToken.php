<?php

namespace Sphp\Auth;

use PDO;
use Sphp\Core\Database;

class PersonalAccessToken
{
    private PDO $pdo;

    public function __construct(?Database $db = null)
    {
        $db ??= function_exists('app') && app()->has('db') ? app('db') : new Database();
        $this->pdo = $db->connection;
    }

    /**
     * @return array{id: int, token: string, plain_token: string, expires_at: ?string}
     */
    public function create(
        int $userId,
        string $name = 'api',
        array $abilities = ['*'],
        ?int $ttlSeconds = null,
    ): array {
        $plain = bin2hex(random_bytes(32));
        $hash = hash('sha256', $plain);
        $expiresAt = $ttlSeconds !== null ? date('Y-m-d H:i:s', time() + max(1, $ttlSeconds)) : null;

        $stmt = $this->pdo->prepare(
            'INSERT INTO personal_access_tokens (user_id, name, token, abilities, expires_at)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId,
            $name,
            $hash,
            json_encode($abilities, JSON_THROW_ON_ERROR),
            $expiresAt,
        ]);

        $id = (int) $this->pdo->lastInsertId();

        return [
            'id' => $id,
            'token' => "{$id}|{$plain}",
            'plain_token' => $plain,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * @return array{token: array, user: array}|null
     */
    public function verify(string $bearer): ?array
    {
        $bearer = trim($bearer);
        if ($bearer === '') {
            return null;
        }

        if (str_contains($bearer, '|')) {
            [$idStr, $plain] = explode('|', $bearer, 2);
            if (!ctype_digit($idStr) || $plain === '') {
                return null;
            }
            $stmt = $this->pdo->prepare('SELECT * FROM personal_access_tokens WHERE id = ? LIMIT 1');
            $stmt->execute([(int) $idStr]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row || !hash_equals((string) $row['token'], hash('sha256', $plain))) {
                return null;
            }
        } else {
            $hash = hash('sha256', $bearer);
            $stmt = $this->pdo->prepare('SELECT * FROM personal_access_tokens WHERE token = ? LIMIT 1');
            $stmt->execute([$hash]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return null;
            }
        }

        if (!empty($row['expires_at']) && strtotime((string) $row['expires_at']) <= time()) {
            $this->revoke((int) $row['id']);
            return null;
        }

        $userStmt = $this->pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $userStmt->execute([$row['user_id']]);
        $user = $userStmt->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            return null;
        }

        $touch = $this->pdo->prepare('UPDATE personal_access_tokens SET last_used_at = ? WHERE id = ?');
        $touch->execute([date('Y-m-d H:i:s'), $row['id']]);

        unset($user['password']);
        $row['abilities'] = json_decode((string) ($row['abilities'] ?? '["*"]'), true) ?: ['*'];

        return [
            'token' => $row,
            'user' => $user,
        ];
    }

    public function revoke(int $tokenId, ?int $userId = null): void
    {
        if ($userId !== null) {
            $stmt = $this->pdo->prepare('DELETE FROM personal_access_tokens WHERE id = ? AND user_id = ?');
            $stmt->execute([$tokenId, $userId]);
            return;
        }

        $stmt = $this->pdo->prepare('DELETE FROM personal_access_tokens WHERE id = ?');
        $stmt->execute([$tokenId]);
    }

    public function revokeAllForUser(int $userId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM personal_access_tokens WHERE user_id = ?');
        $stmt->execute([$userId]);
    }

    public function listForUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, abilities, last_used_at, expires_at, created_at
             FROM personal_access_tokens
             WHERE user_id = ?
             ORDER BY id DESC'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
