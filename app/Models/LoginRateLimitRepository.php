<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class LoginRateLimitRepository
{
    private PDO $db;

    public function __construct() { $this->db = Database::connection(); }

    public function increment(string $key, int $now, int $window): int
    {
        $sqlite = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        if ($sqlite) {
            $sql = 'INSERT INTO login_rate_limits (bucket_key, attempt_count, window_started) VALUES (:key, 1, :now)
                    ON CONFLICT(bucket_key) DO UPDATE SET
                    attempt_count = CASE WHEN window_started <= :cutoff_count THEN 1 ELSE attempt_count + 1 END,
                    window_started = CASE WHEN window_started <= :cutoff_start THEN :new_start ELSE window_started END';
        } else {
            $sql = 'INSERT INTO login_rate_limits (bucket_key, attempt_count, window_started) VALUES (:key, 1, :now)
                    ON DUPLICATE KEY UPDATE
                    attempt_count = CASE WHEN window_started <= :cutoff_count THEN 1 ELSE attempt_count + 1 END,
                    window_started = CASE WHEN window_started <= :cutoff_start THEN :new_start ELSE window_started END';
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['key' => $key, 'now' => $now, 'cutoff_count' => $now - $window, 'cutoff_start' => $now - $window, 'new_start' => $now]);
        $read = $this->db->prepare('SELECT attempt_count FROM login_rate_limits WHERE bucket_key = :key');
        $read->execute(['key' => $key]);
        return (int) $read->fetchColumn();
    }

    public function clear(string $first, string $second): void
    {
        $stmt = $this->db->prepare('DELETE FROM login_rate_limits WHERE bucket_key IN (:first, :second)');
        $stmt->execute(['first' => $first, 'second' => $second]);
    }

    public function removeBefore(int $cutoff): void
    {
        $stmt = $this->db->prepare('DELETE FROM login_rate_limits WHERE window_started < :cutoff');
        $stmt->execute(['cutoff' => $cutoff]);
    }
}
