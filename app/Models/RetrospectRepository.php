<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;
use Throwable;

final class RetrospectRepository
{
    private PDO $db;
    private ?bool $routineTodosAvailable = null;
    private ?bool $routineSnapshotAvailable = null;
    private ?bool $dailyPlanBlocksSupported = null;
    private ?bool $actualBlockSnapshotSupported = null;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    private function supportsDailyPlanBlocks(): bool
    {
        if ($this->dailyPlanBlocksSupported !== null) return $this->dailyPlanBlocksSupported;
        if ($this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $table = $this->db->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'daily_plan_blocks' LIMIT 1");
            $columns = $this->db->query('PRAGMA table_info(calendar_events)');
            $names = $columns === false ? [] : array_column($columns->fetchAll(), 'name');
            return $this->dailyPlanBlocksSupported = $table !== false && $table->fetchColumn() !== false
                && in_array('daily_plan_block_id', $names, true);
        }
        $table = $this->db->query("SHOW TABLES LIKE 'daily_plan_blocks'");
        $column = $this->db->query("SHOW COLUMNS FROM calendar_events LIKE 'daily_plan_block_id'");
        return $this->dailyPlanBlocksSupported = $table !== false && $table->fetchColumn() !== false
            && $column !== false && $column->fetchColumn() !== false;
    }

    private function supportsActualBlockSnapshot(): bool
    {
        if ($this->actualBlockSnapshotSupported !== null) return $this->actualBlockSnapshotSupported;
        if ($this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $columns = $this->db->query('PRAGMA table_info(retrospect_report_actual_items)');
            $names = $columns === false ? [] : array_column($columns->fetchAll(), 'name');
            return $this->actualBlockSnapshotSupported = in_array('daily_plan_block_id_snapshot', $names, true);
        }
        $column = $this->db->query("SHOW COLUMNS FROM retrospect_report_actual_items LIKE 'daily_plan_block_id_snapshot'");
        return $this->actualBlockSnapshotSupported = $column !== false && $column->fetchColumn() !== false;
    }

    private function supportsRoutineSnapshot(): bool
    {
        if ($this->routineSnapshotAvailable === null) {
            try {
                $this->db->query('SELECT is_routine_snapshot FROM retrospect_report_plan_items WHERE 1 = 0');
                $this->routineSnapshotAvailable = true;
            } catch (\PDOException) {
                $this->routineSnapshotAvailable = false;
            }
        }
        return $this->routineSnapshotAvailable;
    }

    /** @return array<string, mixed>|null */
    public function findReport(int $userId, string $date): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT *
             FROM retrospect_reports
             WHERE user_id = :user_id
                AND report_date = :report_date
             LIMIT 1'
        );
        $stmt->execute([
            'user_id' => $userId,
            'report_date' => $date,
        ]);

        $report = $stmt->fetch();

        return $report !== false ? $report : null;
    }

    public function listTryEvents(int $userId, int $reportId, string $date): array
    {
        $stmt = $this->db->prepare('SELECT e.id, e.title, e.start_index, e.end_index, d.calendar_date,
                    l.id AS link_id, l.try_text_snapshot
                FROM calendar_events e
                INNER JOIN calendar_days d ON d.id = e.calendar_day_id AND d.user_id = e.user_id
                LEFT JOIN retrospect_try_event_links l ON l.event_id = e.id AND l.report_id = :report_id AND l.user_id = e.user_id
                WHERE e.user_id = :user_id AND e.deleted_at IS NULL AND d.calendar_date > :report_date
                ORDER BY d.calendar_date DESC, e.start_index ASC, e.id ASC');
        $stmt->execute(['report_id' => $reportId, 'user_id' => $userId, 'report_date' => $date]);
        return $stmt->fetchAll();
    }

    public function listUnavailableTryEvents(int $userId, int $reportId, string $date): array
    {
        $stmt = $this->db->prepare('SELECT l.id AS link_id, e.title, d.calendar_date
                FROM retrospect_try_event_links l
                INNER JOIN calendar_events e ON e.id = l.event_id AND e.user_id = l.user_id
                INNER JOIN calendar_days d ON d.id = e.calendar_day_id AND d.user_id = e.user_id
                WHERE l.user_id = :user_id AND l.report_id = :report_id
                  AND (e.deleted_at IS NOT NULL OR d.calendar_date <= :report_date)
                ORDER BY l.id DESC');
        $stmt->execute(['user_id' => $userId, 'report_id' => $reportId, 'report_date' => $date]);
        return $stmt->fetchAll();
    }

    public function linkTryEvent(int $userId, string $date, int $eventId): bool
    {
        $report = $this->findReport($userId, $date);
        if ($report === null || $report['status'] !== 'submitted' || trim((string) ($report['tomorrow_plan'] ?? '')) === '') return false;
        $check = $this->db->prepare('SELECT e.id FROM calendar_events e INNER JOIN calendar_days d ON d.id = e.calendar_day_id AND d.user_id = e.user_id WHERE e.id = :event_id AND e.user_id = :user_id AND e.deleted_at IS NULL AND d.calendar_date > :report_date');
        $check->execute(['event_id' => $eventId, 'user_id' => $userId, 'report_date' => $date]);
        if (!$check->fetchColumn()) return false;
        $exists = $this->db->prepare('SELECT id FROM retrospect_try_event_links WHERE report_id = :report_id AND event_id = :event_id AND user_id = :user_id');
        $params = ['report_id' => (int) $report['id'], 'event_id' => $eventId, 'user_id' => $userId];
        $exists->execute($params);
        if ($exists->fetchColumn()) return true;
        try {
            $stmt = $this->db->prepare('INSERT INTO retrospect_try_event_links (user_id, report_id, event_id, try_text_snapshot) VALUES (:user_id, :report_id, :event_id, :try_text)');
            $stmt->execute($params + ['try_text' => (string) $report['tomorrow_plan']]);
            return true;
        } catch (\PDOException $exception) {
            $exists->execute($params);
            if ($exists->fetchColumn()) return true;
            error_log('[retrospect] try link failed');
            return false;
        }
    }

    public function unlinkTryEvent(int $userId, string $date, int $linkId): bool
    {
        $report = $this->findReport($userId, $date);
        if ($report === null || $report['status'] !== 'submitted') return false;
        $stmt = $this->db->prepare('DELETE FROM retrospect_try_event_links WHERE id = :id AND report_id = :report_id AND user_id = :user_id');
        $stmt->execute(['id' => $linkId, 'report_id' => (int) $report['id'], 'user_id' => $userId]);
        return $stmt->rowCount() > 0;
    }

    /** @return array<string, mixed>|null */
    public function findLatestSubmittedReport(int $userId, ?string $maxDate = null): ?array
    {
        $where = 'WHERE user_id = :user_id AND status = :status';
        $params = [
            'user_id' => $userId,
            'status' => 'submitted',
        ];

        if ($maxDate !== null) {
            $where .= ' AND report_date <= :max_date';
            $params['max_date'] = $maxDate;
        }

        $stmt = $this->db->prepare(
            'SELECT *
             FROM retrospect_reports
             ' . $where . '
             ORDER BY report_date DESC, submitted_at DESC, id DESC
             LIMIT 1'
        );
        $stmt->execute($params);
        $report = $stmt->fetch();

        return $report !== false ? $report : null;
    }

    /** @param array{today_review: string, today_thoughts: string, tomorrow_plan: string} $texts */
    public function saveDraft(int $userId, string $date, array $texts): void
    {
        if ($this->driver() === 'mysql') {
            $sql = 'INSERT INTO retrospect_reports (
                        user_id, report_date, status,
                        today_review, today_thoughts, tomorrow_plan,
                        created_at, updated_at
                    ) VALUES (
                        :user_id, :report_date, :status,
                        :today_review, :today_thoughts, :tomorrow_plan,
                        CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                    )
                    ON DUPLICATE KEY UPDATE
                        today_review = VALUES(today_review),
                        today_thoughts = VALUES(today_thoughts),
                        tomorrow_plan = VALUES(tomorrow_plan),
                        status = IF(status = \'submitted\', \'submitted\', VALUES(status)),
                        updated_at = CURRENT_TIMESTAMP';
        } else {
            $sql = 'INSERT INTO retrospect_reports (
                        user_id, report_date, status,
                        today_review, today_thoughts, tomorrow_plan,
                        created_at, updated_at
                    ) VALUES (
                        :user_id, :report_date, :status,
                        :today_review, :today_thoughts, :tomorrow_plan,
                        CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                    )
                    ON CONFLICT(user_id, report_date) DO UPDATE SET
                        today_review = excluded.today_review,
                        today_thoughts = excluded.today_thoughts,
                        tomorrow_plan = excluded.tomorrow_plan,
                        status = CASE
                            WHEN retrospect_reports.status = \'submitted\' THEN \'submitted\'
                            ELSE excluded.status
                        END,
                        updated_at = CURRENT_TIMESTAMP';
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'user_id' => $userId,
            'report_date' => $date,
            'status' => 'draft',
            'today_review' => $texts['today_review'],
            'today_thoughts' => $texts['today_thoughts'],
            'tomorrow_plan' => $texts['tomorrow_plan'],
        ]);
    }

    /**
     * @param array<string, mixed> $summary
     * @param array<int, array<string, mixed>> $planItems
     * @param array<int, array<string, mixed>> $actualItems
     * @param array<int, array<string, mixed>> $routineItems
     * @param array{today_review: string, today_thoughts: string, tomorrow_plan: string} $texts
     */
    public function publishReport(
        int $userId,
        string $date,
        array $summary,
        array $planItems,
        array $actualItems,
        array $routineItems,
        array $memoItems,
        array $milestoneItems,
        array $texts
    ): bool {
        try {
            $this->db->beginTransaction();

            $reportId = $this->upsertReportForPublish($userId, $date, $summary, $texts);
            $this->deleteSnapshotItems($reportId);
            $this->insertPlanItems($reportId, $planItems);
            $this->insertActualItems($reportId, $actualItems);
            $this->insertRoutineItems($reportId, $routineItems);
            $this->insertMemoItems($reportId, $memoItems);
            $this->insertMilestoneItems($reportId, $milestoneItems);

            $this->db->commit();
            return true;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            error_log('[retrospect] publish failed: ' . \App\Core\SecurityLog::exceptionDetails($exception));
            return false;
        }
    }

    /** @return array<int, array<string, mixed>> */
    public function listPlanItems(int $reportId, int $userId): array
    {
        return $this->fetchItems(
            'SELECT *
             FROM retrospect_report_plan_items
             WHERE report_id IN (SELECT id FROM retrospect_reports WHERE id = :report_id AND user_id = :user_id)
             ORDER BY sort_order ASC, start_index ASC, id ASC',
            $reportId, $userId
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function listActualItems(int $reportId, int $userId, string $sort): array
    {
        $orderBy = $sort === 'tag'
            ? 'tag_name_snapshot ASC, start_index ASC, id ASC'
            : 'start_index ASC, end_index ASC, id ASC';

        $blockColumn = $this->supportsActualBlockSnapshot()
            ? 'daily_plan_block_id_snapshot'
            : 'NULL AS daily_plan_block_id_snapshot';
        return $this->fetchItems(
            'SELECT *, ' . $blockColumn . '
             FROM retrospect_report_actual_items
             WHERE report_id IN (SELECT id FROM retrospect_reports WHERE id = :report_id AND user_id = :user_id)
             ORDER BY ' . $orderBy,
            $reportId, $userId
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function listRoutineItems(int $reportId, int $userId): array
    {
        return $this->fetchItems(
            'SELECT *
             FROM retrospect_report_routine_items
             WHERE report_id IN (SELECT id FROM retrospect_reports WHERE id = :report_id AND user_id = :user_id)
             ORDER BY sort_order ASC, id ASC',
            $reportId, $userId
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function listMemoItems(int $reportId, int $userId): array
    {
        return $this->fetchItems(
            'SELECT *
             FROM retrospect_report_memo_items
             WHERE report_id IN (SELECT id FROM retrospect_reports WHERE id = :report_id AND user_id = :user_id)
             ORDER BY created_at_snapshot ASC, id ASC',
            $reportId, $userId
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function listMilestoneItems(int $reportId, int $userId): array
    {
        return $this->fetchItems(
            'SELECT *
             FROM retrospect_report_milestone_items
             WHERE report_id IN (SELECT id FROM retrospect_reports WHERE id = :report_id AND user_id = :user_id)
             ORDER BY sort_order ASC, id ASC',
            $reportId, $userId
        );
    }

    /** @return array{previous: ?string, next: ?string} */
    public function findAdjacentPublishedDates(int $userId, string $date): array
    {
        $previous = $this->db->prepare(
            'SELECT report_date FROM retrospect_reports
             WHERE user_id = :user_id AND status = :status AND report_date < :report_date
             ORDER BY report_date DESC LIMIT 1'
        );
        $previous->execute(['user_id' => $userId, 'status' => 'submitted', 'report_date' => $date]);
        $next = $this->db->prepare(
            'SELECT report_date FROM retrospect_reports
             WHERE user_id = :user_id AND status = :status AND report_date > :report_date
             ORDER BY report_date ASC LIMIT 1'
        );
        $next->execute(['user_id' => $userId, 'status' => 'submitted', 'report_date' => $date]);

        $previousDate = $previous->fetchColumn();
        $nextDate = $next->fetchColumn();
        return [
            'previous' => $previousDate === false ? null : (string) $previousDate,
            'next' => $nextDate === false ? null : (string) $nextDate,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function listMilestoneCandidates(
        int $userId,
        string $date,
        string $utcStart,
        string $utcEnd
    ): array {
        $items = [];
        $goals = $this->db->prepare(
            'SELECT id, title
             FROM goals
             WHERE user_id = :user_id AND status = :status
                AND completed_at >= :utc_start AND completed_at < :utc_end
             ORDER BY completed_at ASC, id ASC'
        );
        $goals->execute([
            'user_id' => $userId,
            'status' => 'completed',
            'utc_start' => $utcStart,
            'utc_end' => $utcEnd,
        ]);
        foreach ($goals->fetchAll() as $goal) {
            $items[] = ['type' => 'goal', 'id' => (int) $goal['id'], 'title' => (string) $goal['title']];
        }

        $routines = $this->db->prepare(
            'SELECT r.id, r.name, r.duration_days, r.status, r.ended_at,
                COALESCE(SUM(CASE WHEN rl.is_done = 1 THEN 1 ELSE 0 END), 0) AS done_count
             FROM routines r
             LEFT JOIN routine_logs rl ON rl.routine_id = r.id AND rl.user_id = r.user_id
                AND rl.log_date >= r.start_date
                AND rl.log_date <= ' . $this->dateAddExpression('r.start_date', 'r.duration_days - 1') . '
             WHERE r.user_id = :user_id AND r.deleted_at IS NULL
                AND ((r.status = :completed_status AND r.ended_at = :completed_date)
                    OR (r.status = :active_status AND ' . $this->dateAddExpression('r.start_date', 'r.duration_days - 1') . ' = :natural_end_date))
             GROUP BY r.id, r.name, r.duration_days, r.status, r.ended_at
             ORDER BY r.id ASC'
        );
        $routines->execute([
            'user_id' => $userId,
            'completed_status' => 'completed',
            'completed_date' => $date,
            'active_status' => 'active',
            'natural_end_date' => $date,
        ]);
        foreach ($routines->fetchAll() as $routine) {
            $items[] = [
                'type' => 'routine',
                'id' => (int) $routine['id'],
                'title' => (string) $routine['name'],
                'durationDays' => (int) $routine['duration_days'],
                'doneCount' => (int) $routine['done_count'],
            ];
        }

        return $items;
    }

    /** @return array<int, array<string, mixed>> */
    public function listRecentPublishedReports(int $userId, int $limit = 10): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, report_date, plan_achievement_rate, routine_achievement_rate, submitted_at
             FROM retrospect_reports
             WHERE user_id = :user_id
                AND status = :status
             ORDER BY report_date DESC
             LIMIT ' . max(1, min(30, $limit))
        );
        $stmt->execute([
            'user_id' => $userId,
            'status' => 'submitted',
        ]);

        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public function listPublishedReports(int $userId, int $limit, int $offset, ?string $monthStart = null, ?string $monthEnd = null): array
    {
        $limit = max(1, min(51, $limit));
        $offset = max(0, $offset);
        $dateFilter = $monthStart !== null && $monthEnd !== null ? ' AND report_date >= :month_start AND report_date <= :month_end' : '';
        $blockMissing = $this->supportsActualBlockSnapshot() ? '(a.daily_plan_block_id_snapshot IS NULL OR a.daily_plan_block_id_snapshot = 0)' : '1 = 1';
        $stmt = $this->db->prepare(
            'SELECT id, report_date, today_review, today_thoughts, tomorrow_plan, plan_total_count,
                    plan_achievement_rate, routine_achievement_rate, submitted_at, updated_at,
                    EXISTS (SELECT 1 FROM retrospect_report_actual_items a
                        WHERE a.report_id = retrospect_reports.id AND ' . $blockMissing . '
                          AND a.plan_template_id_snapshot IS NOT NULL
                          AND (SELECT COUNT(*) FROM retrospect_report_plan_items p
                               WHERE p.report_id = a.report_id AND p.plan_template_id = a.plan_template_id_snapshot) > 1) AS has_ambiguous_links
             FROM retrospect_reports
             WHERE user_id = :user_id AND status = :status' . $dateFilter . '
             ORDER BY report_date DESC, id DESC
             LIMIT ' . $limit . ' OFFSET ' . $offset
        );
        $params = ['user_id' => $userId, 'status' => 'submitted'];
        if ($dateFilter !== '') {
            $params['month_start'] = $monthStart;
            $params['month_end'] = $monthEnd;
        }
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function findCalendarDay(int $userId, string $date): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, user_id, calendar_date, plan_group_id
             FROM calendar_days
             WHERE user_id = :user_id
                AND calendar_date = :calendar_date
             LIMIT 1'
        );
        $stmt->execute([
            'user_id' => $userId,
            'calendar_date' => $date,
        ]);
        $day = $stmt->fetch();

        return $day !== false ? $day : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function listPlanBlocksForDay(int $userId, string $date): array
    {
        $day = $this->findCalendarDay($userId, $date);
        if ($day === null) {
            return [];
        }

        $blockJoin = $this->supportsDailyPlanBlocks()
            ? 'INNER JOIN daily_plan_blocks dpb ON dpb.daily_plan_item_id = dpi.id'
            : '';
        $blockId = $this->supportsDailyPlanBlocks() ? 'dpb.id' : 'dpi.id';
        $startIndex = $this->supportsDailyPlanBlocks() ? 'dpb.start_index' : 'dpi.start_index';
        $endIndex = $this->supportsDailyPlanBlocks() ? 'dpb.end_index' : 'dpi.end_index';
        $sortOrder = $this->supportsDailyPlanBlocks() ? 'dpb.sort_order' : 'dpi.sort_order';
        $goalId = $this->supportsDailyPlanBlocks() ? 'CASE WHEN dpb.title_snapshot IS NULL THEN dpi.goal_id ELSE dpb.goal_id_snapshot END' : 'dpi.goal_id';
        $title = $this->supportsDailyPlanBlocks() ? 'COALESCE(dpb.title_snapshot, dpi.title)' : 'dpi.title';
        $importance = $this->supportsDailyPlanBlocks() ? 'COALESCE(dpb.importance_snapshot, dpi.importance)' : 'dpi.importance';
        $this->routineTodosAvailable ??= (new RoutineTodoRepository())->available();
        $routine = $this->routineTodosAvailable
            ? 'EXISTS (SELECT 1 FROM routine_todo_occurrences occurrence WHERE occurrence.item_id = dpi.id)'
            : '0';
        $stmt = $this->db->prepare(
            'SELECT
                ' . $blockId . ' AS plan_block_id,
                dp.source_plan_group_id AS plan_group_id,
                dpi.id AS plan_template_id,
                ' . $goalId . ' AS goal_id,
                ' . $startIndex . ' AS start_index,
                ' . $endIndex . ' AS end_index,
                ' . $sortOrder . ' AS sort_order,
                ' . $title . ' AS title,
                ' . $importance . ' AS importance,
                ' . $routine . ' AS is_routine,
                ' . ($this->supportsDailyPlanBlocks() ? 'dpb.manual_status' : "'pending'") . ' AS manual_status,
                g.title AS goal_title
             FROM daily_plan_items dpi
             INNER JOIN daily_plans dp ON dp.id = dpi.daily_plan_id
              ' . $blockJoin . '
             LEFT JOIN goals g ON g.id = ' . $goalId . ' AND g.user_id = dp.user_id
             WHERE dp.calendar_day_id = :calendar_day_id
                AND dp.user_id = :user_id
                ' . ($this->supportsDailyPlanBlocks() ? '' : 'AND dpi.deleted_at IS NULL') . '
              ORDER BY ' . $sortOrder . ' ASC, ' . $startIndex . ' ASC'
        );
        $stmt->execute([
            'calendar_day_id' => (int) $day['id'],
            'user_id' => $userId,
        ]);

        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public function listActualEventsForDay(int $userId, string $date, string $sort = 'time'): array
    {
        $day = $this->findCalendarDay($userId, $date);
        if ($day === null) {
            return [];
        }

        $orderBy = $sort === 'tag'
            ? 'ct.sort_order ASC, ct.name ASC, ce.start_index ASC, ce.id ASC'
            : 'ce.start_index ASC, ce.end_index ASC, ce.id ASC';

        $blockColumn = $this->supportsDailyPlanBlocks()
            ? 'ce.daily_plan_block_id'
            : 'NULL AS daily_plan_block_id';
        $stmt = $this->db->prepare(
            'SELECT
                ce.id,
                ce.calendar_day_id,
                ce.title,
                ce.memo,
                ce.start_index,
                ce.end_index,
                ' . ($this->supportsDailyPlanBlocks() ? 'COALESCE(dpb.daily_plan_item_id, ce.daily_plan_item_id)' : 'ce.daily_plan_item_id') . ' AS plan_template_id,
                ' . $blockColumn . ',
                ce.calendar_tag_id,
                ' . ($this->supportsDailyPlanBlocks() ? 'COALESCE(dpb.importance_snapshot, dpi.importance)' : 'dpi.importance') . ' AS plan_importance,
                ct.name AS tag_name,
                ct.color_hex AS tag_color,
                ct.sort_order AS tag_sort_order,
                ees.group_name_snapshot AS energy_group_name,
                ees.effect_type AS energy_effect_type,
                ees.energy_value AS energy_value
             FROM calendar_events ce
             ' . ($this->supportsDailyPlanBlocks() ? 'LEFT JOIN daily_plan_blocks dpb ON dpb.id = ce.daily_plan_block_id' : '') . '
             LEFT JOIN daily_plan_items dpi ON dpi.id = ' . ($this->supportsDailyPlanBlocks() ? 'COALESCE(dpb.daily_plan_item_id, ce.daily_plan_item_id)' : 'ce.daily_plan_item_id') . '
             LEFT JOIN calendar_tags ct ON ct.id = ce.calendar_tag_id
                AND ct.deleted_at IS NULL
             LEFT JOIN execution_energy_event_settings ees ON ees.calendar_event_id = ce.id
             WHERE ce.user_id = :user_id
                AND ce.calendar_day_id = :calendar_day_id
                AND ce.schedule_type = \'timed\'
                AND ce.deleted_at IS NULL
             ORDER BY ' . $orderBy
        );
        $stmt->execute([
            'user_id' => $userId,
            'calendar_day_id' => (int) $day['id'],
        ]);

        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public function listRoutinesForDate(int $userId, string $date): array
    {
        $stmt = $this->db->prepare(
            'SELECT
                r.id,
                r.name,
                r.goal_id,
                g.title AS goal_title,
                r.start_date,
                r.duration_days,
                r.status,
                r.ended_at,
                rl.is_done AS state
             FROM routines r
             LEFT JOIN goals g ON g.id = r.goal_id AND g.user_id = r.user_id
             LEFT JOIN routine_logs rl ON rl.routine_id = r.id
                AND rl.user_id = r.user_id
                AND rl.log_date = :log_date
             WHERE r.user_id = :user_id
                AND r.deleted_at IS NULL
                AND (r.status = :active_status OR (r.ended_at IS NOT NULL AND :target_date_status <= r.ended_at))
                AND :target_date_start >= r.start_date
                AND :target_date_end <= ' . $this->dateAddExpression('r.start_date', 'r.duration_days - 1') . '
             ORDER BY r.created_at ASC, r.id ASC'
        );
        $stmt->execute([
            'log_date' => $date,
            'target_date_start' => $date,
            'target_date_end' => $date,
            'target_date_status' => $date,
            'user_id' => $userId,
            'active_status' => 'active',
        ]);

        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function findRoutineDetail(int $userId, int $routineId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT r.id, r.name, r.goal_id, g.title AS goal_title, r.start_date,
                    r.duration_days, r.status, r.ended_at
             FROM routines r
             LEFT JOIN goals g ON g.id = r.goal_id AND g.user_id = r.user_id
             WHERE r.user_id = :user_id AND r.id = :routine_id
             LIMIT 1'
        );
        $stmt->execute(['user_id' => $userId, 'routine_id' => $routineId]);
        $routine = $stmt->fetch();

        return $routine !== false ? $routine : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function listGoalReviewGoals(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT g.id, g.goal_type, g.title, g.period_start_date, g.period_end_date, g.status,
                (SELECT COUNT(*) FROM plan_templates pt
                 WHERE pt.goal_id = g.id AND pt.user_id = g.user_id AND pt.deleted_at IS NULL) AS linked_plan_count
             FROM goals g
             WHERE g.user_id = :user_id AND g.deleted_at IS NULL AND g.status = :goal_status
             ORDER BY g.updated_at DESC, g.id DESC'
        );
        $stmt->execute(['user_id' => $userId, 'goal_status' => 'completed']);

        return $stmt->fetchAll();
    }

    /** @return array{plans:array,actuals:array,routines:array} */
    public function listCompletedGoalActivityHistory(int $userId): array
    {
        $hasBlocks = $this->supportsDailyPlanBlocks();
        $todoStatus = (new CalendarRepository())->supportsTodoStatus() ? 'dpi.todo_status' : "'pending'";
        if ($hasBlocks) {
            $goal = 'CASE WHEN dpb.title_snapshot IS NULL THEN dpi.goal_id ELSE dpb.goal_id_snapshot END';
            $planSql = 'SELECT ' . $goal . ' AS goal_id, dpb.id AS block_id, COALESCE(dpb.title_snapshot, dpi.title) AS title,
                cd.calendar_date, dpb.start_index, dpb.end_index,
                dpb.manual_status AS current_status
                FROM daily_plan_blocks dpb JOIN daily_plan_items dpi ON dpi.id = dpb.daily_plan_item_id
                JOIN daily_plans dp ON dp.id = dpi.daily_plan_id
                JOIN calendar_days cd ON cd.id = dp.calendar_day_id AND cd.user_id = dp.user_id
                JOIN goals g ON g.id = ' . $goal . ' AND g.user_id = dp.user_id AND g.deleted_at IS NULL
                WHERE dp.user_id = :user_id AND g.status = :goal_status';
            $actualGoal = 'CASE WHEN dpb.id IS NOT NULL AND dpb.title_snapshot IS NOT NULL THEN dpb.goal_id_snapshot ELSE dpi.goal_id END';
            $actualJoins = 'LEFT JOIN daily_plan_blocks dpb ON dpb.id = ce.daily_plan_block_id
                JOIN daily_plan_items dpi ON dpi.id = COALESCE(dpb.daily_plan_item_id, ce.daily_plan_item_id)';
            $actualBlockId = 'dpb.id';
            $actualPlanTitle = 'COALESCE(dpb.title_snapshot, dpi.title)';
        } else {
            $planSql = 'SELECT dpi.goal_id, NULL AS block_id, dpi.title, cd.calendar_date, dpi.start_index, dpi.end_index, ' . $todoStatus . ' AS current_status
                FROM daily_plan_items dpi JOIN daily_plans dp ON dp.id = dpi.daily_plan_id
                JOIN calendar_days cd ON cd.id = dp.calendar_day_id AND cd.user_id = dp.user_id
                JOIN goals g ON g.id = dpi.goal_id AND g.user_id = dp.user_id AND g.deleted_at IS NULL
                WHERE dp.user_id = :user_id AND dpi.deleted_at IS NULL AND dpi.start_index IS NOT NULL AND dpi.end_index IS NOT NULL AND g.status = :goal_status';
            $actualGoal = 'dpi.goal_id';
            $actualJoins = 'JOIN daily_plan_items dpi ON dpi.id = ce.daily_plan_item_id';
            $actualBlockId = 'NULL';
            $actualPlanTitle = 'dpi.title';
        }
        $actualSql = 'SELECT ' . $actualGoal . ' AS goal_id, ce.title, cd.calendar_date, ce.start_index, ce.end_index,
                ' . $actualBlockId . ' AS block_id, ' . $actualPlanTitle . ' AS plan_title
            FROM calendar_events ce JOIN calendar_days cd ON cd.id = ce.calendar_day_id AND cd.user_id = ce.user_id
            ' . $actualJoins . '
            JOIN daily_plans dp ON dp.id = dpi.daily_plan_id AND dp.user_id = ce.user_id
            JOIN goals g ON g.id = ' . $actualGoal . ' AND g.user_id = ce.user_id AND g.deleted_at IS NULL
            WHERE ce.user_id = :user_id AND ce.deleted_at IS NULL AND g.status = :goal_status';
        $routineSql = 'SELECT r.goal_id, r.id AS routine_id, r.name, rl.log_date, rl.is_done
            FROM routines r JOIN goals g ON g.id = r.goal_id AND g.user_id = r.user_id AND g.deleted_at IS NULL
            LEFT JOIN routine_logs rl ON rl.routine_id = r.id AND rl.user_id = r.user_id
            WHERE r.user_id = :user_id AND r.deleted_at IS NULL AND g.status = :goal_status';
        $result = [];
        foreach (['plans' => $planSql, 'actuals' => $actualSql, 'routines' => $routineSql] as $key => $sql) {
            $stmt = $this->db->prepare($sql);
            $stmt->execute(['user_id' => $userId, 'goal_status' => 'completed']);
            $result[$key] = $stmt->fetchAll();
        }
        return $result;
    }

    /** @return array<int, array<string, mixed>> */
    public function listGoalPlanProgress(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT
                dpi.goal_id,
                COUNT(*) AS plan_count,
                SUM(CASE WHEN EXISTS (
                    SELECT 1 FROM calendar_events ce
                    WHERE ce.calendar_day_id = cd.id
                        AND ce.daily_plan_item_id = dpi.id
                        AND ce.user_id = cd.user_id
                        AND ce.deleted_at IS NULL
                ) THEN 1 ELSE 0 END) AS executed_plan_count,
                SUM((
                    SELECT COUNT(*) FROM calendar_events ce_count
                    WHERE ce_count.calendar_day_id = cd.id
                        AND ce_count.daily_plan_item_id = dpi.id
                        AND ce_count.user_id = cd.user_id
                        AND ce_count.deleted_at IS NULL
                )) AS actual_event_count
             FROM calendar_days cd
             INNER JOIN daily_plans dp ON dp.calendar_day_id = cd.id AND dp.user_id = cd.user_id
             INNER JOIN daily_plan_items dpi ON dpi.daily_plan_id = dp.id AND dpi.deleted_at IS NULL
             INNER JOIN goals g ON g.id = dpi.goal_id AND g.user_id = dp.user_id AND g.deleted_at IS NULL
             WHERE cd.user_id = :user_id
                AND cd.calendar_date <= :today
                AND (g.period_start_date IS NULL OR cd.calendar_date >= g.period_start_date)
                AND (g.period_end_date IS NULL OR cd.calendar_date <= g.period_end_date)
                AND dpi.goal_id IS NOT NULL
             GROUP BY dpi.goal_id'
        );
        $stmt->execute(['user_id' => $userId, 'today' => date('Y-m-d')]);

        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public function listGoalRoutineProgress(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT
                r.goal_id,
                COUNT(DISTINCT r.id) AS routine_count,
                COALESCE(SUM(CASE WHEN rl.is_done = 1 THEN 1 ELSE 0 END), 0) AS done_day_count
             FROM routines r
             INNER JOIN goals g ON g.id = r.goal_id AND g.user_id = r.user_id AND g.deleted_at IS NULL
             LEFT JOIN routine_logs rl ON rl.routine_id = r.id
                AND rl.user_id = r.user_id
                AND rl.log_date >= r.start_date
                AND rl.log_date <= ' . $this->dateAddExpression('r.start_date', 'r.duration_days - 1') . '
             WHERE r.user_id = :user_id AND r.deleted_at IS NULL AND r.goal_id IS NOT NULL
             GROUP BY r.goal_id'
        );
        $stmt->execute(['user_id' => $userId]);

        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public function listCompletedRoutineHistory(int $userId, string $today): array
    {
        $stmt = $this->db->prepare(
            'SELECT
                r.id, r.name, r.start_date, r.duration_days, r.status, r.ended_at,
                COALESCE(SUM(CASE WHEN rl.is_done = 1 THEN 1 ELSE 0 END), 0) AS done_count
             FROM routines r
             LEFT JOIN routine_logs rl ON rl.routine_id = r.id
                AND rl.user_id = r.user_id
                AND rl.log_date >= r.start_date
                AND rl.log_date <= ' . $this->dateAddExpression('r.start_date', 'r.duration_days - 1') . '
             WHERE r.user_id = :user_id
                AND r.deleted_at IS NULL
                AND (r.status <> :active_status OR ' . $this->dateAddExpression('r.start_date', 'r.duration_days - 1') . ' < :today)
             GROUP BY r.id, r.name, r.start_date, r.duration_days, r.status, r.ended_at
             ORDER BY COALESCE(r.ended_at, ' . $this->dateAddExpression('r.start_date', 'r.duration_days - 1') . ') DESC, r.id DESC'
        );
        $stmt->execute(['user_id' => $userId, 'active_status' => 'active', 'today' => $today]);

        return $stmt->fetchAll();
    }

    /** @return array<string, int> */
    public function listRoutineLogStates(int $userId, int $routineId, string $startDate, string $endDate): array
    {
        $stmt = $this->db->prepare(
            'SELECT log_date, is_done
             FROM routine_logs
             WHERE user_id = :user_id AND routine_id = :routine_id
                AND log_date >= :start_date AND log_date <= :end_date
             ORDER BY log_date ASC'
        );
        $stmt->execute([
            'user_id' => $userId,
            'routine_id' => $routineId,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]);

        $states = [];
        foreach ($stmt->fetchAll() as $row) {
            $states[(string) $row['log_date']] = (int) $row['is_done'];
        }

        return $states;
    }

    private function upsertReportForPublish(int $userId, string $date, array $summary, array $texts): int
    {
        if ($this->driver() === 'mysql') {
            $sql = 'INSERT INTO retrospect_reports (
                        user_id, report_date, status,
                        today_review, today_thoughts, tomorrow_plan,
                        plan_total_count, plan_linked_count, plan_unlinked_count, plan_achievement_rate,
                        routine_total_count, routine_done_count, routine_achievement_rate,
                        linked_actual_minutes, linked_actual_count,
                        submitted_at, created_at, updated_at
                    ) VALUES (
                        :user_id, :report_date, :status,
                        :today_review, :today_thoughts, :tomorrow_plan,
                        :plan_total_count, :plan_linked_count, :plan_unlinked_count, :plan_achievement_rate,
                        :routine_total_count, :routine_done_count, :routine_achievement_rate,
                        :linked_actual_minutes, :linked_actual_count,
                        :submitted_at, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                    )
                    ON DUPLICATE KEY UPDATE
                        status = VALUES(status),
                        today_review = VALUES(today_review),
                        today_thoughts = VALUES(today_thoughts),
                        tomorrow_plan = VALUES(tomorrow_plan),
                        plan_total_count = VALUES(plan_total_count),
                        plan_linked_count = VALUES(plan_linked_count),
                        plan_unlinked_count = VALUES(plan_unlinked_count),
                        plan_achievement_rate = VALUES(plan_achievement_rate),
                        routine_total_count = VALUES(routine_total_count),
                        routine_done_count = VALUES(routine_done_count),
                        routine_achievement_rate = VALUES(routine_achievement_rate),
                        linked_actual_minutes = VALUES(linked_actual_minutes),
                        linked_actual_count = VALUES(linked_actual_count),
                        submitted_at = COALESCE(submitted_at, VALUES(submitted_at)),
                        updated_at = CURRENT_TIMESTAMP';
        } else {
            $sql = 'INSERT INTO retrospect_reports (
                        user_id, report_date, status,
                        today_review, today_thoughts, tomorrow_plan,
                        plan_total_count, plan_linked_count, plan_unlinked_count, plan_achievement_rate,
                        routine_total_count, routine_done_count, routine_achievement_rate,
                        linked_actual_minutes, linked_actual_count,
                        submitted_at, created_at, updated_at
                    ) VALUES (
                        :user_id, :report_date, :status,
                        :today_review, :today_thoughts, :tomorrow_plan,
                        :plan_total_count, :plan_linked_count, :plan_unlinked_count, :plan_achievement_rate,
                        :routine_total_count, :routine_done_count, :routine_achievement_rate,
                        :linked_actual_minutes, :linked_actual_count,
                        :submitted_at, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                    )
                    ON CONFLICT(user_id, report_date) DO UPDATE SET
                        status = excluded.status,
                        today_review = excluded.today_review,
                        today_thoughts = excluded.today_thoughts,
                        tomorrow_plan = excluded.tomorrow_plan,
                        plan_total_count = excluded.plan_total_count,
                        plan_linked_count = excluded.plan_linked_count,
                        plan_unlinked_count = excluded.plan_unlinked_count,
                        plan_achievement_rate = excluded.plan_achievement_rate,
                        routine_total_count = excluded.routine_total_count,
                        routine_done_count = excluded.routine_done_count,
                        routine_achievement_rate = excluded.routine_achievement_rate,
                        linked_actual_minutes = excluded.linked_actual_minutes,
                        linked_actual_count = excluded.linked_actual_count,
                        submitted_at = COALESCE(retrospect_reports.submitted_at, excluded.submitted_at),
                        updated_at = CURRENT_TIMESTAMP';
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'user_id' => $userId,
            'report_date' => $date,
            'status' => 'submitted',
            'submitted_at' => gmdate('Y-m-d H:i:s'),
            'today_review' => $texts['today_review'],
            'today_thoughts' => $texts['today_thoughts'],
            'tomorrow_plan' => $texts['tomorrow_plan'],
            'plan_total_count' => (int) $summary['planTotalCount'],
            'plan_linked_count' => (int) $summary['planLinkedCount'],
            'plan_unlinked_count' => (int) $summary['planUnlinkedCount'],
            'plan_achievement_rate' => (int) $summary['planAchievementRate'],
            'routine_total_count' => (int) $summary['routineTotalCount'],
            'routine_done_count' => (int) $summary['routineDoneCount'],
            'routine_achievement_rate' => (int) $summary['routineAchievementRate'],
            'linked_actual_minutes' => (int) $summary['linkedActualMinutes'],
            'linked_actual_count' => (int) $summary['linkedActualCount'],
        ]);

        $report = $this->findReport($userId, $date);

        return $report === null ? 0 : (int) $report['id'];
    }

    private function deleteSnapshotItems(int $reportId): void
    {
        foreach ([
            'retrospect_report_plan_items',
            'retrospect_report_actual_items',
            'retrospect_report_routine_items',
            'retrospect_report_memo_items',
            'retrospect_report_milestone_items',
        ] as $table) {
            $stmt = $this->db->prepare('DELETE FROM ' . $table . ' WHERE report_id = :report_id');
            $stmt->execute(['report_id' => $reportId]);
        }
    }

    /** @param array<int, array<string, mixed>> $items */
    private function insertPlanItems(int $reportId, array $items): void
    {
        $routineColumn = $this->supportsRoutineSnapshot();
        $sql = 'INSERT INTO retrospect_report_plan_items (
                    report_id, plan_group_id, plan_block_id, plan_template_id,
                    title_snapshot, start_index, end_index, importance_snapshot,
                goal_title_snapshot, is_linked, sort_order, created_at' . ($routineColumn ? ', is_routine_snapshot' : '') . '
                ) VALUES (
                    :report_id, :plan_group_id, :plan_block_id, :plan_template_id,
                    :title_snapshot, :start_index, :end_index, :importance_snapshot,
                :goal_title_snapshot, :is_linked, :sort_order, CURRENT_TIMESTAMP' . ($routineColumn ? ', :is_routine_snapshot' : '') . '
                )';
        $stmt = $this->db->prepare($sql);

        foreach ($items as $item) {
            $params = [
                'report_id' => $reportId,
                'plan_group_id' => $item['plan_group_id'],
                'plan_block_id' => $item['plan_block_id'],
                'plan_template_id' => $item['plan_template_id'],
                'title_snapshot' => $item['title'],
                'start_index' => $item['start_index'],
                'end_index' => $item['end_index'],
                'importance_snapshot' => $item['importance'],
                'goal_title_snapshot' => (string) ($item['goalTitle'] ?? ''),
                'is_linked' => !empty($item['is_linked']) ? 1 : 0,
                'sort_order' => $item['sort_order'],
            ];
            if ($routineColumn) $params['is_routine_snapshot'] = (int) !empty($item['isRoutine']);
            $stmt->execute($params);
        }
    }

    /** @param array<int, array<string, mixed>> $items */
    private function insertActualItems(int $reportId, array $items): void
    {
        $hasBlockSnapshot = $this->supportsActualBlockSnapshot();
        $sql = 'INSERT INTO retrospect_report_actual_items (
                    report_id, calendar_day_id, calendar_event_id, title_snapshot,
                    memo_snapshot, start_index, end_index, tag_name_snapshot, tag_color_snapshot,
                    plan_template_id_snapshot' . ($hasBlockSnapshot ? ', daily_plan_block_id_snapshot' : '') . ', plan_importance_snapshot,
                    energy_group_name_snapshot, energy_effect_type_snapshot, energy_value_snapshot,
                    is_linked, sort_order, created_at
                ) VALUES (
                    :report_id, :calendar_day_id, :calendar_event_id, :title_snapshot,
                    :memo_snapshot, :start_index, :end_index, :tag_name_snapshot, :tag_color_snapshot,
                    :plan_template_id_snapshot' . ($hasBlockSnapshot ? ', :daily_plan_block_id_snapshot' : '') . ', :plan_importance_snapshot,
                    :energy_group_name_snapshot, :energy_effect_type_snapshot, :energy_value_snapshot,
                    :is_linked, :sort_order, CURRENT_TIMESTAMP
                )';
        $stmt = $this->db->prepare($sql);

        foreach ($items as $item) {
            $params = [
                'report_id' => $reportId,
                'calendar_day_id' => $item['calendar_day_id'],
                'calendar_event_id' => $item['id'],
                'title_snapshot' => $item['title'],
                'memo_snapshot' => $item['memo'],
                'start_index' => $item['start_index'],
                'end_index' => $item['end_index'],
                'tag_name_snapshot' => $item['tag_name'],
                'tag_color_snapshot' => $item['tag_color'],
                'plan_template_id_snapshot' => $item['plan_template_id'],
                'plan_importance_snapshot' => $item['plan_importance'],
                'energy_group_name_snapshot' => $item['energy_group_name'] ?? null,
                'energy_effect_type_snapshot' => $item['energy_effect_type'] ?? null,
                'energy_value_snapshot' => $item['energy_value'] ?? null,
                'is_linked' => !empty($item['is_linked']) ? 1 : 0,
                'sort_order' => $item['sort_order'],
            ];
            if ($hasBlockSnapshot) $params['daily_plan_block_id_snapshot'] = $item['dailyPlanBlockId'] ?? null;
            $stmt->execute($params);
        }
    }

    /** @param array<int, array<string, mixed>> $items */
    private function insertRoutineItems(int $reportId, array $items): void
    {
        $sql = 'INSERT INTO retrospect_report_routine_items (
                    report_id, routine_id, routine_name_snapshot,
                    goal_title_snapshot, state_snapshot, completed_dates_snapshot, was_active, sort_order, created_at
                ) VALUES (
                    :report_id, :routine_id, :routine_name_snapshot,
                    :goal_title_snapshot, :state_snapshot, :completed_dates_snapshot, :was_active, :sort_order, CURRENT_TIMESTAMP
                )';
        $stmt = $this->db->prepare($sql);

        foreach ($items as $item) {
            $stmt->execute([
                'report_id' => $reportId,
                'routine_id' => $item['id'],
                'routine_name_snapshot' => $item['name'],
                'goal_title_snapshot' => (string) ($item['goalTitle'] ?? ''),
                'state_snapshot' => $item['state'],
                'completed_dates_snapshot' => isset($item['completedDates']) ? json_encode(['version' => 2, 'startDate' => $item['startDate'], 'dates' => $item['completedDates']], JSON_THROW_ON_ERROR) : null,
                'was_active' => 1,
                'sort_order' => $item['sort_order'],
            ]);
        }
    }

    /** @param array<int, array<string, mixed>> $items */
    public function routineCompletionDates(int $userId, int $routineId, string $date): array
    {
        $stmt = $this->db->prepare('SELECT l.log_date FROM routine_logs l
            INNER JOIN routines r ON r.id = l.routine_id AND r.user_id = l.user_id
            WHERE l.user_id = :user_id AND l.routine_id = :routine_id AND l.is_done = 1
              AND l.log_date >= r.start_date AND l.log_date <= :report_date
            ORDER BY l.log_date ASC');
        $stmt->execute(['user_id' => $userId, 'routine_id' => $routineId, 'report_date' => $date]);
        return $stmt->fetchAll(\PDO::FETCH_COLUMN);
    }

    private function insertMemoItems(int $reportId, array $items): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO retrospect_report_memo_items (
                report_id, note_id, content_snapshot, created_at_snapshot, sort_order, created_at
             ) VALUES (
                :report_id, :note_id, :content_snapshot, :created_at_snapshot, :sort_order, CURRENT_TIMESTAMP
             )'
        );

        foreach ($items as $index => $item) {
            $stmt->execute([
                'report_id' => $reportId,
                'note_id' => $item['id'] ?? null,
                'content_snapshot' => (string) ($item['content'] ?? ''),
                'created_at_snapshot' => (string) ($item['created_at'] ?? ''),
                'sort_order' => $index + 1,
            ]);
        }
    }

    /** @param array<int, array<string, mixed>> $items */
    private function insertMilestoneItems(int $reportId, array $items): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO retrospect_report_milestone_items (
                report_id, item_type, source_id, title_snapshot, feedback_snapshot, sort_order, created_at
             ) VALUES (
                :report_id, :item_type, :source_id, :title_snapshot, :feedback_snapshot, :sort_order, CURRENT_TIMESTAMP
             )'
        );
        foreach ($items as $index => $item) {
            $stmt->execute([
                'report_id' => $reportId,
                'item_type' => (string) $item['type'],
                'source_id' => (int) $item['id'],
                'title_snapshot' => (string) $item['title'],
                'feedback_snapshot' => (string) $item['feedback'],
                'sort_order' => $index + 1,
            ]);
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function fetchItems(string $sql, int $reportId, int $userId): array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['report_id' => $reportId, 'user_id' => $userId]);

        return $stmt->fetchAll();
    }

    private function dateAddExpression(string $dateColumn, string $daysExpression): string
    {
        if ($this->driver() === 'mysql') {
            $end = 'DATE_ADD(' . $dateColumn . ', INTERVAL (' . $daysExpression . ') DAY)';
        } else {
            $end = "date(" . $dateColumn . ", '+' || (" . $daysExpression . ") || ' days')";
        }

        $this->routineTodosAvailable ??= (new RoutineTodoRepository())->available();
        if (!$this->routineTodosAvailable) return $end;
        return "(CASE WHEN EXISTS (SELECT 1 FROM routine_todo_templates rt
            WHERE rt.routine_id = r.id AND rt.is_indefinite = 1) THEN '9999-12-31' ELSE {$end} END)";
    }

    private function driver(): string
    {
        return Database::configuredDriver();
    }
}
