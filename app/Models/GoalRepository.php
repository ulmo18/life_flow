<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;
use Throwable;

final class GoalRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /** @return array<int, array<string, mixed>> */
    public function listActive(int $userId, ?string $status = null, ?string $goalType = null): array
    {
        $sql = 'SELECT
                    g.id,
                    g.user_id,
                    g.parent_goal_id,
                    g.goal_type,
                    g.title,
                    g.behavior_when,
                    g.behavior_where,
                    g.behavior_how,
                    g.period_start_date,
                    g.period_end_date,
                    g.status,
                    g.is_focused,
                    g.focused_at,
                    g.sort_order,
                    g.completed_at,
                    g.created_at,
                    g.updated_at,
                    parent.title AS parent_title,
                    parent.goal_type AS parent_goal_type
                FROM goals g
                LEFT JOIN goals parent ON parent.id = g.parent_goal_id
                    AND parent.user_id = g.user_id
                    AND parent.deleted_at IS NULL
                WHERE g.user_id = :user_id
                    AND g.deleted_at IS NULL';
        $params = ['user_id' => $userId];

        if ($status !== null) {
            $sql .= ' AND g.status = :status';
            $params['status'] = $status;
        }

        if ($goalType !== null) {
            $sql .= ' AND g.goal_type = :goal_type';
            $params['goal_type'] = $goalType;
        }

        $sql .= ' ORDER BY g.sort_order ASC, g.id ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public function listFocused(int $userId): array
    {
        $sql = 'SELECT
                    g.id, g.user_id, g.parent_goal_id, g.goal_type, g.title,
                    g.behavior_when, g.behavior_where, g.behavior_how,
                    g.period_start_date, g.period_end_date, g.status,
                    g.is_focused, g.focused_at, g.sort_order, g.completed_at,
                    g.created_at, g.updated_at,
                    parent.title AS parent_title,
                    parent.goal_type AS parent_goal_type
                FROM goals g
                LEFT JOIN goals parent ON parent.id = g.parent_goal_id
                    AND parent.user_id = g.user_id AND parent.deleted_at IS NULL
                WHERE g.user_id = :user_id AND g.deleted_at IS NULL
                    AND g.status = :status AND g.is_focused = 1
                ORDER BY g.focused_at ASC, g.id ASC
                LIMIT 5';
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['user_id' => $userId, 'status' => 'active']);

        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public function listPotentialParents(int $userId, ?int $excludeGoalId = null): array
    {
        $sql = 'SELECT id, parent_goal_id, goal_type, title
                FROM goals
                WHERE user_id = :user_id
                    AND deleted_at IS NULL';
        $params = ['user_id' => $userId];

        if ($excludeGoalId !== null) {
            $sql .= ' AND id <> :exclude_id';
            $params['exclude_id'] = $excludeGoalId;
        }

        $sql .= ' ORDER BY ' . $this->goalTypeOrderExpression('goal_type') . ', sort_order ASC, updated_at DESC, id DESC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public function listActiveOptions(int $userId): array
    {
        $sql = 'SELECT id, parent_goal_id, goal_type, title
                FROM goals
                WHERE user_id = :user_id
                    AND status = :status
                    AND deleted_at IS NULL
                ORDER BY ' . $this->goalTypeOrderExpression('goal_type') . ', sort_order ASC, updated_at DESC, id DESC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'user_id' => $userId,
            'status' => 'active',
        ]);

        return $stmt->fetchAll();
    }

    public function activeGoalExists(int $userId, int $goalId): bool
    {
        $sql = 'SELECT id
                FROM goals
                WHERE id = :id
                    AND user_id = :user_id
                    AND status = :status
                    AND deleted_at IS NULL
                LIMIT 1';

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'id' => $goalId,
            'user_id' => $userId,
            'status' => 'active',
        ]);

        return $stmt->fetchColumn() !== false;
    }

    /** @return array<int, array<string, mixed>> */
    public function listDeadlineReminderTargets(int $userId, string $today): array
    {
        $sql = 'SELECT id, title, goal_type, period_end_date
                FROM goals
                WHERE user_id = :user_id
                    AND status = :status
                    AND period_end_date IS NOT NULL
                    AND period_end_date >= :today
                    AND deleted_at IS NULL
                ORDER BY period_end_date ASC, id ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'user_id' => $userId,
            'status' => 'active',
            'today' => $today,
        ]);

        return $stmt->fetchAll();
    }

    /** @param array<int, int> $goalIds @return array<int, array<int, array<string, mixed>>> */
    public function listLinkedPlansByGoalIds(int $userId, array $goalIds): array
    {
        if ($goalIds === []) {
            return [];
        }

        $params = [];
        $placeholders = $this->buildInPlaceholders('goal_id', $goalIds, $params);
        $sql = 'SELECT
                    pt.goal_id,
                    pg.id AS plan_group_id,
                    pg.name AS plan_name,
                    pt.title AS block_title,
                    pt.importance,
                    pb.start_index,
                    pb.end_index
                FROM plan_templates pt
                INNER JOIN plan_blocks pb ON pb.plan_template_id = pt.id
                INNER JOIN plan_groups pg ON pg.id = pb.plan_group_id
                    AND pg.user_id = pt.user_id
                    AND pg.deleted_at IS NULL
                WHERE pt.user_id = :user_id
                    AND pt.deleted_at IS NULL
                    AND pt.goal_id IN (' . $placeholders . ')
                ORDER BY pt.goal_id ASC, pg.updated_at DESC, pb.start_index ASC';

        $params['user_id'] = $userId;
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        $plans = [];
        foreach ($stmt->fetchAll() as $row) {
            $plans[(int) $row['goal_id']][] = $row;
        }

        return $plans;
    }

    /** @param array<int, int> $goalIds @return array<int, array<int, array<string, mixed>>> */
    public function listLinkedRoutinesByGoalIds(int $userId, array $goalIds): array
    {
        if ($goalIds === []) {
            return [];
        }

        $params = [];
        $placeholders = $this->buildInPlaceholders('goal_id', $goalIds, $params);
        $sql = 'SELECT goal_id, id, name, start_date, duration_days
                FROM routines
                WHERE user_id = :user_id
                    AND deleted_at IS NULL
                    AND goal_id IN (' . $placeholders . ')
                ORDER BY goal_id ASC, updated_at DESC, id DESC';

        $params['user_id'] = $userId;
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        $routines = [];
        foreach ($stmt->fetchAll() as $row) {
            $routines[(int) $row['goal_id']][] = $row;
        }

        return $routines;
    }

    /** @param array<int, int> $goalIds @return array<int, int> */
    public function countLinkedDailyPlanItemsByGoalIds(int $userId, array $goalIds): array
    {
        if ($goalIds === []) {
            return [];
        }

        $params = [];
        $placeholders = $this->buildInPlaceholders('goal_id', $goalIds, $params);
        $sql = 'SELECT dpi.goal_id, COUNT(*) AS item_count
                FROM daily_plan_items dpi
                INNER JOIN daily_plans dp ON dp.id = dpi.daily_plan_id
                WHERE dp.user_id = :user_id
                    AND dpi.deleted_at IS NULL
                    AND dpi.goal_id IN (' . $placeholders . ')
                GROUP BY dpi.goal_id';
        $params['user_id'] = $userId;
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        $counts = [];
        foreach ($stmt->fetchAll() as $row) {
            $counts[(int) $row['goal_id']] = (int) $row['item_count'];
        }

        return $counts;
    }

    /** @param int[] $goalIds @return array<int, array<int, array<string, mixed>>> */
    public function listLinkedTodoItemsByGoalIds(int $userId, array $goalIds): array
    {
        if ($goalIds === []) return [];
        $params = [];
        $placeholders = $this->buildInPlaceholders('goal_id', $goalIds, $params);
        $status = (new CalendarRepository())->supportsTodoStatus() ? 'dpi.todo_status' : "'pending'";
        $stmt = $this->db->prepare('SELECT dpi.goal_id, dpi.id, dpi.title, dpi.importance, ' . $status . ' AS todo_status, cd.calendar_date
            FROM daily_plan_items dpi INNER JOIN daily_plans dp ON dp.id = dpi.daily_plan_id
            INNER JOIN calendar_days cd ON cd.id = dp.calendar_day_id AND cd.user_id = dp.user_id
            WHERE dp.user_id = :user_id AND dpi.deleted_at IS NULL AND dpi.source_block_template_id IS NULL
              AND dpi.goal_id IN (' . $placeholders . ')
            ORDER BY dpi.goal_id, cd.calendar_date DESC, dpi.id DESC');
        $params['user_id'] = $userId;
        $stmt->execute($params);
        $items = [];
        foreach ($stmt->fetchAll() as $row) $items[(int) $row['goal_id']][] = $row;
        return $items;
    }

    /** @param int[] $goalIds @return array<int, array<int, array<string, mixed>>> */
    public function listLinkedScheduledPlansByGoalIds(int $userId, array $goalIds): array
    {
        if ($goalIds === []) return [];
        $params = [];
        $placeholders = $this->buildInPlaceholders('goal_id', $goalIds, $params);
        if ((new CalendarRepository())->supportsDailyPlanBlocks()) {
            $goal = 'CASE WHEN dpb.title_snapshot IS NULL THEN dpi.goal_id ELSE dpb.goal_id_snapshot END';
            $sql = 'SELECT ' . $goal . ' AS goal_id, COALESCE(dpb.title_snapshot, dpi.title) AS title, dpb.start_index, dpb.end_index, cd.calendar_date
                FROM daily_plan_blocks dpb INNER JOIN daily_plan_items dpi ON dpi.id = dpb.daily_plan_item_id
                INNER JOIN daily_plans dp ON dp.id = dpi.daily_plan_id
                INNER JOIN calendar_days cd ON cd.id = dp.calendar_day_id AND cd.user_id = dp.user_id
                WHERE dp.user_id = :user_id AND ' . $goal . ' IN (' . $placeholders . ')
                ORDER BY goal_id, cd.calendar_date DESC, dpb.start_index, dpb.id';
        } else {
            $sql = 'SELECT dpi.goal_id, dpi.title, dpi.start_index, dpi.end_index, cd.calendar_date
                FROM daily_plan_items dpi INNER JOIN daily_plans dp ON dp.id = dpi.daily_plan_id
                INNER JOIN calendar_days cd ON cd.id = dp.calendar_day_id AND cd.user_id = dp.user_id
                WHERE dp.user_id = :user_id AND dpi.deleted_at IS NULL AND dpi.start_index IS NOT NULL AND dpi.end_index IS NOT NULL
                  AND dpi.goal_id IN (' . $placeholders . ')
                ORDER BY dpi.goal_id, cd.calendar_date DESC, dpi.start_index, dpi.id';
        }
        $params['user_id'] = $userId;
        $stmt = $this->db->prepare($sql);
        foreach ($params as $name => $value) $stmt->bindValue(':' . $name, (int) $value, \PDO::PARAM_INT);
        $stmt->execute();
        $items = [];
        foreach ($stmt->fetchAll() as $row) $items[(int) $row['goal_id']][] = $row;
        return $items;
    }

    /** @return array<string, mixed>|null */
    public function findActive(int $userId, int $goalId): ?array
    {
        $sql = 'SELECT
                    id,
                    user_id,
                    parent_goal_id,
                    goal_type,
                    title,
                    behavior_when,
                    behavior_where,
                    behavior_how,
                    period_start_date,
                    period_end_date,
                    status,
                    is_focused,
                    focused_at,
                    sort_order,
                    completed_at,
                    created_at,
                    updated_at
                FROM goals
                WHERE id = :id
                    AND user_id = :user_id
                    AND deleted_at IS NULL
                LIMIT 1';

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'id' => $goalId,
            'user_id' => $userId,
        ]);

        $goal = $stmt->fetch();

        return $goal !== false ? $goal : null;
    }

    public function parentExists(int $userId, int $parentGoalId): bool
    {
        return $this->findActive($userId, $parentGoalId) !== null;
    }

    public function wouldCreateCycle(int $userId, int $goalId, int $parentGoalId): bool
    {
        if ($goalId === $parentGoalId) {
            return true;
        }

        $visited = [];
        $currentParentId = $parentGoalId;

        while ($currentParentId > 0) {
            if ($currentParentId === $goalId || isset($visited[$currentParentId])) {
                return true;
            }

            $visited[$currentParentId] = true;
            $parent = $this->findActive($userId, $currentParentId);
            if ($parent === null || $parent['parent_goal_id'] === null) {
                return false;
            }

            $currentParentId = (int) $parent['parent_goal_id'];
        }

        return false;
    }

    /** @param array<string, mixed> $data */
    public function create(int $userId, array $data): ?int
    {
        $sql = 'INSERT INTO goals (
                    user_id,
                    parent_goal_id,
                    goal_type,
                    title,
                    behavior_when,
                    behavior_where,
                    behavior_how,
                    period_start_date,
                    period_end_date,
                    status,
                    sort_order,
                    completed_at,
                    deleted_at,
                    created_at,
                    updated_at
                ) VALUES (
                    :user_id,
                    :parent_goal_id,
                    :goal_type,
                    :title,
                    :behavior_when,
                    :behavior_where,
                    :behavior_how,
                    :period_start_date,
                    :period_end_date,
                    :status,
                    :sort_order,
                    :completed_at,
                    NULL,
                    CURRENT_TIMESTAMP,
                    CURRENT_TIMESTAMP
                )';

        try {
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                'user_id' => $userId,
                'parent_goal_id' => $data['parentGoalId'],
                'goal_type' => $data['goalType'],
                'title' => $data['title'],
                'behavior_when' => $data['behaviorWhen'],
                'behavior_where' => $data['behaviorWhere'],
                'behavior_how' => $data['behaviorHow'],
                'period_start_date' => $data['periodStartDate'],
                'period_end_date' => $data['periodEndDate'],
                'status' => $data['status'],
                'sort_order' => $this->nextSortOrder($userId, $data['parentGoalId']),
                'completed_at' => $data['status'] === 'completed' ? $this->currentTimestampExpressionValue() : null,
            ]);

            return (int) $this->db->lastInsertId();
        } catch (Throwable $exception) {
            error_log('[goal] create failed: ' . \App\Core\SecurityLog::exceptionDetails($exception));
            return null;
        }
    }

    /** @param array<string, mixed> $data */
    public function update(int $userId, int $goalId, array $data): bool
    {
        $existing = $this->findActive($userId, $goalId);
        if ($existing === null) {
            return false;
        }
        $parentChanged = (int) ($existing['parent_goal_id'] ?? 0) !== (int) ($data['parentGoalId'] ?? 0);
        $sortOrder = $parentChanged
            ? $this->nextSortOrder($userId, $data['parentGoalId'])
            : (int) $existing['sort_order'];
        $completedAt = null;
        if ($data['status'] === 'completed') {
            $completedAt = (string) $existing['status'] === 'completed' && !empty($existing['completed_at'])
                ? (string) $existing['completed_at']
                : $this->currentTimestampExpressionValue();
        }

        $sql = 'UPDATE goals
                SET parent_goal_id = :parent_goal_id,
                    goal_type = :goal_type,
                    title = :title,
                    behavior_when = :behavior_when,
                    behavior_where = :behavior_where,
                    behavior_how = :behavior_how,
                    period_start_date = :period_start_date,
                    period_end_date = :period_end_date,
                    status = :status,
                    is_focused = :is_focused,
                    focused_at = :focused_at,
                    sort_order = :sort_order,
                    completed_at = :completed_at,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
                    AND user_id = :user_id
                    AND deleted_at IS NULL';

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'parent_goal_id' => $data['parentGoalId'],
            'goal_type' => $data['goalType'],
            'title' => $data['title'],
            'behavior_when' => $data['behaviorWhen'],
            'behavior_where' => $data['behaviorWhere'],
            'behavior_how' => $data['behaviorHow'],
            'period_start_date' => $data['periodStartDate'],
            'period_end_date' => $data['periodEndDate'],
            'status' => $data['status'],
            'is_focused' => $data['status'] === 'active' ? (int) ($existing['is_focused'] ?? 0) : 0,
            'focused_at' => $data['status'] === 'active' ? $existing['focused_at'] : null,
            'sort_order' => $sortOrder,
            'completed_at' => $completedAt,
            'id' => $goalId,
            'user_id' => $userId,
        ]);

        return true;
    }

    public function setFocused(int $userId, int $goalId, bool $focused): string
    {
        $goal = $this->findActive($userId, $goalId);
        if ($goal === null || (string) $goal['status'] !== 'active') {
            return 'invalid';
        }
        if (!$focused) {
            $stmt = $this->db->prepare(
                'UPDATE goals SET is_focused = 0, focused_at = NULL, updated_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND user_id = :user_id AND deleted_at IS NULL'
            );
            $stmt->execute(['id' => $goalId, 'user_id' => $userId]);
            return 'updated';
        }
        if ((int) ($goal['is_focused'] ?? 0) === 1) {
            return 'updated';
        }

        try {
            $this->db->beginTransaction();
            $count = $this->db->prepare(
                'SELECT COUNT(*) FROM goals
                 WHERE user_id = :user_id AND status = :status AND is_focused = 1 AND deleted_at IS NULL'
            );
            $count->execute(['user_id' => $userId, 'status' => 'active']);
            if ((int) $count->fetchColumn() >= 5) {
                $this->db->rollBack();
                return 'limit';
            }
            $stmt = $this->db->prepare(
                'UPDATE goals SET is_focused = 1, focused_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND user_id = :user_id AND status = :status AND deleted_at IS NULL'
            );
            $stmt->execute(['id' => $goalId, 'user_id' => $userId, 'status' => 'active']);
            $this->db->commit();
            return $stmt->rowCount() === 1 ? 'updated' : 'invalid';
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('[goal] focus update failed: ' . \App\Core\SecurityLog::exceptionDetails($exception));
            return 'invalid';
        }
    }

    public function softDelete(int $userId, int $goalId): bool
    {
        if ($this->findActive($userId, $goalId) === null) {
            return false;
        }

        try {
            $this->db->beginTransaction();

            $clearChildren = $this->db->prepare(
                'UPDATE goals
                 SET parent_goal_id = NULL,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE user_id = :user_id
                    AND parent_goal_id = :goal_id
                    AND deleted_at IS NULL'
            );
            $clearChildren->execute([
                'user_id' => $userId,
                'goal_id' => $goalId,
            ]);

            $clearPlanTemplates = $this->db->prepare(
                'UPDATE plan_templates
                 SET goal_id = NULL,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE user_id = :user_id
                    AND goal_id = :goal_id
                    AND deleted_at IS NULL'
            );
            $clearPlanTemplates->execute([
                'user_id' => $userId,
                'goal_id' => $goalId,
            ]);

            $clearRoutines = $this->db->prepare(
                'UPDATE routines
                 SET goal_id = NULL,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE user_id = :user_id
                    AND goal_id = :goal_id
                    AND deleted_at IS NULL'
            );
            $clearRoutines->execute([
                'user_id' => $userId,
                'goal_id' => $goalId,
            ]);

            $delete = $this->db->prepare(
                'UPDATE goals
                 SET deleted_at = CURRENT_TIMESTAMP,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE id = :id
                    AND user_id = :user_id
                    AND deleted_at IS NULL'
            );
            $delete->execute([
                'id' => $goalId,
                'user_id' => $userId,
            ]);

            $this->db->commit();

            return $delete->rowCount() > 0;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            error_log('[goal] delete failed: ' . \App\Core\SecurityLog::exceptionDetails($exception));
            return false;
        }
    }

    public function move(int $userId, int $goalId, ?int $parentGoalId, ?int $beforeGoalId): bool
    {
        $goal = $this->findActive($userId, $goalId);
        if ($goal === null || ($parentGoalId !== null && $this->findActive($userId, $parentGoalId) === null)) {
            return false;
        }
        if ($beforeGoalId !== null) {
            $before = $this->findActive($userId, $beforeGoalId);
            if ($before === null || $beforeGoalId === $goalId
                || (int) ($before['parent_goal_id'] ?? 0) !== (int) ($parentGoalId ?? 0)) {
                return false;
            }
        }

        try {
            $this->db->beginTransaction();
            $stmt = $this->db->prepare(
                'SELECT id FROM goals
                 WHERE user_id = :user_id AND deleted_at IS NULL AND id <> :goal_id
                   AND ((:parent_is_null = 1 AND parent_goal_id IS NULL) OR parent_goal_id = :parent_goal_id)
                 ORDER BY sort_order ASC, id ASC'
            );
            $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':goal_id', $goalId, PDO::PARAM_INT);
            $stmt->bindValue(':parent_is_null', $parentGoalId === null ? 1 : 0, PDO::PARAM_INT);
            $stmt->bindValue(':parent_goal_id', $parentGoalId, $parentGoalId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmt->execute();
            $orderedIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
            $insertAt = $beforeGoalId === null ? count($orderedIds) : array_search($beforeGoalId, $orderedIds, true);
            if ($insertAt === false) {
                $this->db->rollBack();
                return false;
            }
            array_splice($orderedIds, (int) $insertAt, 0, [$goalId]);

            $updateGoal = $this->db->prepare(
                'UPDATE goals SET parent_goal_id = :parent_goal_id, updated_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND user_id = :user_id AND deleted_at IS NULL'
            );
            $updateGoal->execute(['parent_goal_id' => $parentGoalId, 'id' => $goalId, 'user_id' => $userId]);

            $updateOrder = $this->db->prepare(
                'UPDATE goals SET sort_order = :sort_order, updated_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND user_id = :user_id AND deleted_at IS NULL'
            );
            foreach ($orderedIds as $index => $id) {
                $updateOrder->execute(['sort_order' => $index + 1, 'id' => $id, 'user_id' => $userId]);
            }

            $this->db->commit();
            return true;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('[goal] move failed: ' . \App\Core\SecurityLog::exceptionDetails($exception));
            return false;
        }
    }

    private function nextSortOrder(int $userId, ?int $parentGoalId): int
    {
        $sql = 'SELECT COALESCE(MAX(sort_order), 0) + 1
                FROM goals
                WHERE user_id = :user_id
                    AND ((:parent_is_null = 1 AND parent_goal_id IS NULL) OR parent_goal_id = :parent_goal_id)
                    AND deleted_at IS NULL';

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':parent_is_null', $parentGoalId === null ? 1 : 0, PDO::PARAM_INT);
        $stmt->bindValue(':parent_goal_id', $parentGoalId, $parentGoalId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    private function goalTypeOrderExpression(string $column): string
    {
        return "CASE " . $column . "
                    WHEN 'bucket' THEN 1
                    WHEN 'yearly' THEN 2
                    WHEN 'half_year' THEN 3
                    WHEN 'quarterly' THEN 4
                    WHEN 'monthly' THEN 5
                    ELSE 9
                END";
    }

    private function currentTimestampExpressionValue(): string
    {
        return date('Y-m-d H:i:s');
    }

    /** @param array<int, int> $values @param array<string, mixed> $params */
    private function buildInPlaceholders(string $prefix, array $values, array &$params): string
    {
        $params = [];
        $placeholders = [];

        foreach (array_values(array_unique(array_map('intval', $values))) as $index => $value) {
            $key = $prefix . '_' . $index;
            $placeholders[] = ':' . $key;
            $params[$key] = $value;
        }

        return implode(', ', $placeholders);
    }
}
