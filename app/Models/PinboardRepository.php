<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use Throwable;

final class PinboardRepository
{
    public function capture(int $userId, string $content, string $timezone): void
    {
        Database::connection()->prepare(
            'INSERT INTO pinboard_entries (user_id, content, captured_at, captured_timezone) VALUES (?, ?, ?, ?)'
        )->execute([$userId, $content, gmdate('Y-m-d H:i:s'), $timezone]);
    }

    public function pending(int $userId, int $page): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM pinboard_entries WHERE user_id = ? AND processed_at IS NULL ORDER BY id LIMIT 21 OFFSET ?'
        );
        $stmt->bindValue(1, $userId, \PDO::PARAM_INT);
        $stmt->bindValue(2, ($page - 1) * 20, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function register(int $userId, int $id, callable $createTarget): bool
    {
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $claim = $db->prepare(
                'UPDATE pinboard_entries SET processed_at = CURRENT_TIMESTAMP WHERE id = ? AND user_id = ? AND processed_at IS NULL'
            );
            $claim->execute([$id, $userId]);
            if ($claim->rowCount() !== 1) {
                $db->rollBack();
                return false;
            }
            $createTarget();
            $db->commit();
            return true;
        } catch (Throwable $exception) {
            if ($db->inTransaction()) $db->rollBack();
            throw $exception;
        }
    }

    public function shouldSuggestRecurring(int $userId, string $title, string $since): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(DISTINCT cd.calendar_date)
             FROM daily_plan_items i JOIN daily_plans p ON p.id = i.daily_plan_id
             JOIN calendar_days cd ON cd.id = p.calendar_day_id AND cd.user_id = p.user_id
             WHERE p.user_id = ? AND i.title = ? AND i.deleted_at IS NULL
               AND i.recurring_template_id IS NULL AND cd.calendar_date BETWEEN ? AND ?
               AND NOT EXISTS (SELECT 1 FROM plan_block_templates t WHERE t.user_id = p.user_id AND t.title = i.title AND t.deleted_at IS NULL)'
        );
        $stmt->execute([$userId, $title, $since, date('Y-m-d')]);
        return (int) $stmt->fetchColumn() >= 3;
    }
}
