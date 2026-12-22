<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class RememberToken
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    public function create(int $userId, string $selector, string $tokenHash, string $expiresAt, int $sessionVersion): bool
    {
        $sql = 'INSERT INTO remember_tokens (user_id, selector, token_hash, expires_at, created_at, updated_at)
                SELECT id, :selector, :token_hash, :expires_at, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                FROM `user` WHERE id = :user_id AND is_active = 1 AND session_version = :session_version';

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'user_id' => $userId,
            'selector' => $selector,
            'token_hash' => $tokenHash,
            'expires_at' => $expiresAt,
            'session_version' => $sessionVersion,
        ]);
        return $stmt->rowCount() === 1;
    }

    public function findBySelector(string $selector): ?array
    {
        $sql = 'SELECT id, user_id, selector, token_hash, expires_at FROM remember_tokens WHERE selector = :selector LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['selector' => $selector]);

        $token = $stmt->fetch();

        return $token !== false ? $token : null;
    }

    public function deleteIfMatches(string $selector, string $tokenHash): bool
    {
        $stmt = $this->db->prepare('DELETE FROM remember_tokens WHERE selector = :selector AND token_hash = :token_hash');
        $stmt->execute(['selector' => $selector, 'token_hash' => $tokenHash]);
        return $stmt->rowCount() === 1;
    }

    public function consumeAndReplace(int $userId, int $sessionVersion, string $selector, string $tokenHash, string $now, string $newSelector, string $newHash, string $expiresAt): bool
    {
        try {
            $this->db->beginTransaction();
            $stmt = $this->db->prepare('DELETE FROM remember_tokens WHERE user_id = :user_id AND selector = :selector AND token_hash = :token_hash AND expires_at > :now');
            $stmt->execute(['user_id' => $userId, 'selector' => $selector, 'token_hash' => $tokenHash, 'now' => $now]);
            if ($stmt->rowCount() !== 1 || !$this->create($userId, $newSelector, $newHash, $expiresAt, $sessionVersion)) {
                $this->db->rollBack();
                return false;
            }
            $this->db->commit();
            return true;
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('[auth] remember token rotation failed' . \App\Core\SecurityLog::exceptionDetails($exception));
            return false;
        }
    }

    public function deleteByUserId(int $userId): bool
    {
        $sql = 'DELETE FROM remember_tokens WHERE user_id = :user_id';
        $stmt = $this->db->prepare($sql);

        return $stmt->execute(['user_id' => $userId]);
    }
}
