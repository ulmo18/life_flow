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
            'SELECT * FROM pinboard_entries WHERE user_id = ? AND processed_at IS NULL ORDER BY captured_at DESC, id DESC LIMIT 21 OFFSET ?'
        );
        $stmt->bindValue(1, $userId, \PDO::PARAM_INT);
        $stmt->bindValue(2, ($page - 1) * 20, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function history(int $userId, ?string $outcome, int $page): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT e.*, h.target_type, COALESCE(h.outcome, 'applied') AS outcome
             FROM pinboard_entries e LEFT JOIN pinboard_entry_history h ON h.entry_id = e.id
             WHERE e.user_id = ? AND e.processed_at IS NOT NULL
               AND (? IS NULL OR COALESCE(h.outcome, 'applied') = ?)
             ORDER BY e.captured_at DESC, e.id DESC LIMIT 21 OFFSET ?"
        );
        $stmt->bindValue(1, $userId, \PDO::PARAM_INT);
        $stmt->bindValue(2, $outcome);
        $stmt->bindValue(3, $outcome);
        $stmt->bindValue(4, ($page - 1) * 20, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function register(int $userId, int $id, string $type, callable $createTarget): bool
    {
        return $this->finish($userId, $id, 'applied', $type, $createTarget);
    }

    public function dismiss(int $userId, int $id, string $outcome): bool
    {
        return in_array($outcome, ['deleted', 'cancelled'], true) && $this->finish($userId, $id, $outcome);
    }

    private function finish(int $userId, int $id, string $outcome, ?string $type = null, ?callable $createTarget = null): bool
    {
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $claim = $db->prepare(
                'UPDATE pinboard_entries SET processed_at = ? WHERE id = ? AND user_id = ? AND processed_at IS NULL'
            );
            $claim->execute([gmdate('Y-m-d H:i:s'), $id, $userId]);
            if ($claim->rowCount() !== 1) {
                $db->rollBack();
                return false;
            }
            $db->prepare('INSERT INTO pinboard_entry_history (entry_id, outcome, target_type) VALUES (?, ?, ?)')
                ->execute([$id, $outcome, $type]);
            if ($createTarget !== null) $createTarget();
            $db->commit();
            return true;
        } catch (Throwable $exception) {
            if ($db->inTransaction()) $db->rollBack();
            throw $exception;
        }
    }

    public function restore(int $userId, int $id, string $outcome): bool
    {
        if (!in_array($outcome, ['deleted', 'cancelled'], true)) return false;
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $stmt = $db->prepare(
                "UPDATE pinboard_entries SET processed_at = NULL
                 WHERE id = ? AND user_id = ? AND processed_at IS NOT NULL AND EXISTS (
                     SELECT 1 FROM pinboard_entry_history WHERE entry_id = ? AND outcome = ?
                 )"
            );
            $stmt->execute([$id, $userId, $id, $outcome]);
            if ($stmt->rowCount() === 1) {
                $db->prepare('DELETE FROM pinboard_entry_history WHERE entry_id = ?')->execute([$id]);
                $db->commit();
                return true;
            }
            $db->rollBack();
            return false;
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
