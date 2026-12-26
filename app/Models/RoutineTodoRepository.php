<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\SecurityLog;
use PDO;
use Throwable;

final class RoutineTodoRepository
{
    private PDO $db;
    private ?bool $available = null;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    public function available(): bool
    {
        if ($this->available === null) {
            try {
                $this->db->query('SELECT routine_id, start_index, end_index FROM routine_todo_templates WHERE 1 = 0');
                $this->db->query('SELECT item_id FROM routine_todo_occurrences WHERE 1 = 0');
                $this->available = true;
            } catch (\PDOException) {
                $this->available = false;
            }
        }

        return $this->available;
    }

    public function transaction(callable $operation): mixed
    {
        if ($this->db->inTransaction()) {
            return $operation();
        }

        try {
            $this->db->beginTransaction();
            $result = $operation();
            if ($result === null || $result === false) {
                $this->db->rollBack();
            } else {
                $this->db->commit();
            }
            return $result;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('[routine_todo] transaction failed' . SecurityLog::exceptionDetails($exception));
            return null;
        }
    }

    public function register(int $routineId, string $effectiveFrom, bool $indefinite, string $importance, ?array $range): void
    {
        $stmt = $this->db->prepare('INSERT INTO routine_todo_templates
            (routine_id, effective_from, is_indefinite, importance, start_index, end_index)
            VALUES (:id, :date, :indefinite, :importance, :start, :end)');
        $stmt->execute(['id' => $routineId, 'date' => $effectiveFrom, 'indefinite' => (int) $indefinite,
            'importance' => $importance, 'start' => $range[0] ?? null, 'end' => $range[1] ?? null]);
    }

    public function template(int $userId, int $routineId): ?array
    {
        $stmt = $this->db->prepare('SELECT r.*, t.effective_from, t.is_indefinite, t.importance, t.start_index, t.end_index
            FROM routines r JOIN routine_todo_templates t ON t.routine_id = r.id
            WHERE r.user_id = :user AND r.id = :id AND r.deleted_at IS NULL');
        $stmt->execute(['user' => $userId, 'id' => $routineId]);

        return $stmt->fetch() ?: null;
    }

    public function activeTemplateIds(int $userId): array
    {
        $stmt = $this->db->prepare('SELECT r.id FROM routines r JOIN routine_todo_templates t ON t.routine_id = r.id
            WHERE r.user_id = :user AND r.deleted_at IS NULL AND r.status = :status');
        $stmt->execute(['user' => $userId, 'status' => 'active']);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function registerExisting(int $userId, string $today): void
    {
        $stmt = $this->db->prepare('INSERT INTO routine_todo_templates (routine_id, effective_from)
            SELECT r.id, :date FROM routines r LEFT JOIN routine_todo_templates t ON t.routine_id = r.id
            WHERE r.user_id = :user AND r.deleted_at IS NULL AND r.status = :status AND t.routine_id IS NULL');
        $stmt->execute(['date' => $today, 'user' => $userId, 'status' => 'active']);
    }

    public function occurrence(int $userId, int $itemId): ?array
    {
        if (!$this->available()) {
            return null;
        }
        $stmt = $this->db->prepare('SELECT o.routine_id, o.occurrence_date, r.start_date, r.duration_days, t.is_indefinite,
                   (SELECT COUNT(*) FROM routine_logs l WHERE l.routine_id = r.id AND l.user_id = r.user_id AND l.is_done = 1) AS done_count
            FROM routine_todo_occurrences o JOIN routines r ON r.id = o.routine_id
            JOIN routine_todo_templates t ON t.routine_id = r.id
            WHERE o.item_id = :item AND r.user_id = :user');
        $stmt->execute(['item' => $itemId, 'user' => $userId]);
        return $stmt->fetch() ?: null;
    }

    public function itemId(int $routineId, string $date): ?int
    {
        $stmt = $this->db->prepare('SELECT item_id FROM routine_todo_occurrences
            WHERE routine_id = :id AND occurrence_date = :date');
        $stmt->execute(['id' => $routineId, 'date' => $date]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    public function link(int $routineId, string $date, int $itemId): void
    {
        $stmt = $this->db->prepare('INSERT INTO routine_todo_occurrences
            (routine_id, occurrence_date, item_id) VALUES (:id, :date, :item)');
        $stmt->execute(['id' => $routineId, 'date' => $date, 'item' => $itemId]);
    }

    public function futureOccurrences(int $userId, int $routineId, string $date): array
    {
        $stmt = $this->db->prepare('SELECT o.item_id, o.occurrence_date, i.title, i.todo_status
            FROM routine_todo_occurrences o JOIN routines r ON r.id = o.routine_id
            JOIN daily_plan_items i ON i.id = o.item_id
            WHERE o.routine_id = :id AND r.user_id = :user AND o.occurrence_date > :date
              AND i.deleted_at IS NULL ORDER BY o.occurrence_date');
        $stmt->execute(['id' => $routineId, 'user' => $userId, 'date' => $date]);
        return $stmt->fetchAll();
    }

    public function updateTemplate(int $routineId, bool $indefinite, string $importance, ?array $range): void
    {
        $stmt = $this->db->prepare('UPDATE routine_todo_templates SET is_indefinite = :indefinite,
            importance = :importance, start_index = :start, end_index = :end WHERE routine_id = :id');
        $stmt->execute(['indefinite' => (int) $indefinite, 'importance' => $importance, 'id' => $routineId,
            'start' => $range[0] ?? null, 'end' => $range[1] ?? null]);
    }

    public function updateOccurrence(int $itemId, string $name, string $importance, ?int $goalId): void
    {
        $stmt = $this->db->prepare('UPDATE daily_plan_items SET title = :name, importance = :importance, goal_id = :goal,
            updated_at = CURRENT_TIMESTAMP WHERE id = :id AND deleted_at IS NULL');
        $stmt->execute(['name' => $name, 'importance' => $importance, 'goal' => $goalId, 'id' => $itemId]);
        $stmt = $this->db->prepare('UPDATE daily_plan_blocks SET title_snapshot = :name,
            importance_snapshot = :importance, goal_id_snapshot = :goal, updated_at = CURRENT_TIMESTAMP
            WHERE daily_plan_item_id = :id');
        $stmt->execute(['name' => $name, 'importance' => $importance, 'goal' => $goalId, 'id' => $itemId]);
    }

    public function unlink(int $itemId): void
    {
        $stmt = $this->db->prepare('DELETE FROM routine_todo_occurrences WHERE item_id = :id');
        $stmt->execute(['id' => $itemId]);
    }

    public function removeOccurrence(int $userId, int $itemId): void
    {
        $stmt = $this->db->prepare('UPDATE calendar_events SET daily_plan_item_id = NULL, daily_plan_block_id = NULL, plan_template_id = NULL
            WHERE user_id = :user AND (daily_plan_item_id = :item OR daily_plan_block_id IN
                (SELECT id FROM daily_plan_blocks WHERE daily_plan_item_id = :block_item))');
        $stmt->execute(['user' => $userId, 'item' => $itemId, 'block_item' => $itemId]);
        $stmt = $this->db->prepare('DELETE FROM daily_plan_blocks WHERE daily_plan_item_id = :id');
        $stmt->execute(['id' => $itemId]);
        $stmt = $this->db->prepare('UPDATE daily_plan_items SET deleted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $stmt->execute(['id' => $itemId]);
        $this->unlink($itemId);
    }

    public function lockOwner(int $userId): void
    {
        if ($this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $stmt = $this->db->prepare('SELECT id FROM user WHERE id = :id FOR UPDATE');
        } else {
            $stmt = $this->db->prepare('UPDATE user SET id = id WHERE id = :id');
        }
        $stmt->execute(['id' => $userId]);
        $stmt->closeCursor();
    }
}
