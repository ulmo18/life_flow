<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CalendarRepository;
use App\Models\RoutineTodoRepository;

final class TodoService
{
    private function validReminder(mixed $value): int|false|null
    {
        if ($value === '' || $value === null) return null;
        $lead = filter_var($value, FILTER_VALIDATE_INT);
        return in_array($lead, NotificationService::PLAN_LEAD_MINUTES, true) ? $lead : false;
    }

    public function saveFavorite(int $userId, array $input): array
    {
        $id = filter_var($input['daily_plan_item_id'] ?? null, FILTER_VALIDATE_INT);
        $transactions = new RoutineTodoRepository();
        $result = $transactions->transaction(function () use ($transactions, $userId, $id, $input): ?array {
            $transactions->lockOwner($userId);
            $item = $id > 0 ? $this->calendarRepository->getTodoFollowup($userId, $id) : null;
            if ($item === null || ($input['is_routine'] ?? '') === '1' || $transactions->occurrence($userId, $id) !== null) return null;
            $storage = new \App\Models\TodoSheetRepository();
            $location = (new \App\Models\LocationRepository())->find($userId, 'todo', $id);
            $minutes = $storage->reminder($id);
            if (array_key_exists('title', $input)) {
                $validation = $this->calendarService->validateDailyPlanItemInput(array_replace($input, ['schedule_type' => 'unscheduled']));
                if (!$validation['ok']) return ['ok' => false, 'message' => (string) reset($validation['errors'])];
                $draft = $validation['data'];
                $item['title'] = $draft['title'];
                $item['importance'] = $draft['importance'];
                $item['goal_id'] = $draft['goalId'];
                if ($item['goal_id'] !== null && (new \App\Models\GoalRepository())->findActive($userId, $item['goal_id']) === null) return null;
                if (array_key_exists('value', $draft['locationChange'])) $location = $draft['locationChange']['value'];
                if (array_key_exists('plan_reminder', $input)) {
                    $minutes = $this->validReminder($input['plan_reminder']);
                    if ($minutes === false) return null;
                }
            }
            $templates = new \App\Models\PlanBlockTemplateRepository();
            $existing = null;
            foreach ($templates->listForUser($userId) as $template) {
                if (mb_strtolower($template['title']) === mb_strtolower($item['title'])) { $existing = $template; break; }
            }
            if ($existing !== null && (string) $existing['id'] !== ($input['replace_id'] ?? '')) {
                return ['ok' => false, 'replaceId' => (int) $existing['id'], 'message' => '같은 이름의 자주 하는 일이 있어요.'];
            }
            $goal = $item['goal_id'] === null ? null : (int) $item['goal_id'];
            $templateId = $existing === null
                ? $templates->create($userId, $item['title'], 6, $item['importance'], $goal)
                : (int) $existing['id'];
            if (!$templateId || ($existing !== null && !$templates->update($userId, $templateId, $item['title'], (int) $existing['duration_index'], $item['importance'], $goal))
                || !$templates->setEnabled($userId, $templateId, true)) return null;
            $storage->saveSnapshot($templateId, $id, $minutes, $location);
            return ['ok' => true, 'message' => $existing === null ? '자주 하는 일에 저장했어요.' : '자주 하는 일을 덮어썼어요.'];
        });
        return $result ?? ['ok' => false, 'message' => '자주 하는 일에 저장하지 못했어요.'];
    }

    public function sheetSettings(int $userId, int $id): array
    {
        if ($this->calendarRepository->getTodoFollowup($userId, $id) === null) return ['ok' => false];
        return ['ok' => true, 'reminder' => (new \App\Models\TodoSheetRepository())->reminder($id)];
    }
    private CalendarRepository $calendarRepository;
    private CalendarService $calendarService;
    private GoalService $goalService;
    private PlanService $planService;

    public function __construct()
    {
        $this->calendarRepository = new CalendarRepository();
        $this->calendarService = new CalendarService();
        $this->goalService = new GoalService();
        $this->planService = new PlanService();
    }

    /** @return array{date: string, items: array<int, array<string, mixed>>} */
    public function getTodayData(int $userId): array
    {
        return $this->getDateData($userId, date('Y-m-d'));
    }

    /** @return array<string, mixed> */
    public function getDateData(int $userId, string $date): array
    {
        $date = $this->normalizeDate($date);
        (new RoutineTodoService())->ensureToday($userId, $date);
        $day = $this->calendarRepository->findDay($userId, $date);
        $dayItems = $day === null
            ? []
            : $this->calendarRepository->getDailyPlanItems($userId, (int) $day['id'], includeAgenda: true);
        $blocksByItem = [];
        $blockItems = [];
        $actualByItem = [];
        if ($day !== null) {
            foreach ($this->calendarRepository->getDailyPlanBlocksForDay($userId, (int) $day['id']) as $block) {
                $itemId = (int) $block['daily_plan_item_id'];
                $blocksByItem[$itemId][] = $block;
                $blockItems[(int) $block['daily_plan_block_id']] = $itemId;
            }
            foreach ($this->calendarRepository->getTodoTreeActualEvents($userId, (int) $day['id']) as $event) {
                $itemId = $event['daily_plan_item_id'] !== null
                    ? (int) $event['daily_plan_item_id']
                    : ($blockItems[(int) ($event['daily_plan_block_id'] ?? 0)] ?? null);
                if ($itemId !== null) $actualByItem[$itemId][] = $event;
            }
            $visibleItemIds = array_fill_keys(array_map(static fn(array $item): int => (int) $item['daily_plan_item_id'], $dayItems), true);
            foreach ($blocksByItem as $itemId => $blocks) {
                if (isset($visibleItemIds[$itemId])) continue;
                $block = $blocks[0];
                $dayItems[] = [
                    'daily_plan_item_id' => $itemId, 'title' => $block['title'], 'importance' => $block['source_deleted_at'] !== null ? $block['source_importance'] : $block['importance'],
                    'todo_status' => $block['source_deleted_at'] !== null ? $block['source_todo_status'] : $block['manual_status'],
                    'goal_id' => $block['goal_id'], 'goal_title' => $block['goal_title'],
                    'start_index' => null, 'end_index' => null, 'estimated_duration_minutes' => null,
                    'linked_event_id' => null, 'source_unavailable' => true,
                ];
            }
        }
        $blocksSupported = $this->calendarRepository->supportsDailyPlanBlocks();
        $reminders = new NotificationService();
        $reminderSettings = $reminders->settings($userId);
        $routines = new RoutineTodoRepository();
        $items = array_map(function (array $item) use ($routines, $userId, $blocksByItem, $actualByItem, $date, $blocksSupported, $reminders, $reminderSettings): array {
            $itemId = (int) $item['daily_plan_item_id'];
            $routine = $routines->occurrence($userId, $itemId);
            $blocks = $blocksByItem[$itemId] ?? [];
            $actuals = $actualByItem[$itemId] ?? [];
            $isTimed = $item['start_index'] !== null && $item['end_index'] !== null;
            $isCompleted = ($item['todo_status'] ?? 'pending') === 'completed';
            $ranges = [];
            if ($isCompleted) {
                foreach ($actuals as $actual) {
                    if ($actual['start_index'] !== null && $actual['end_index'] !== null) {
                        $ranges[] = $this->formatTime((int) $actual['start_index']) . '–' . $this->formatTime((int) $actual['end_index']);
                    }
                }
                $timeRange = $ranges === [] ? '' : t('todo.actual_time', ['time' => implode(' · ', $ranges)]);
            } elseif (in_array(($item['todo_status'] ?? 'pending'), ['cancelled', 'postponed', 'external'], true)) {
                $timeRange = '';
            } elseif ($blocks !== []) {
                foreach ($blocks as $block) {
                    $ranges[] = $this->formatTime((int) $block['start_index']) . '–' . $this->formatTime((int) $block['end_index']);
                }
                $timeRange = implode(' · ', $ranges);
            } else {
                $timeRange = $isTimed
                    ? $this->formatTime((int) $item['start_index']) . '–' . $this->formatTime((int) $item['end_index'])
                    : t('todo.untimed');
            }
            $hasLongPlan = count(array_filter($blocks, static fn(array $block): bool => (int) $block['end_index'] - (int) $block['start_index'] >= 6)) > 0;
            if (!$blocksSupported && $isTimed) $hasLongPlan = (int) $item['end_index'] - (int) $item['start_index'] >= 6;
            $activeBlocks = array_filter($blocks, static fn(array $block): bool => $block['manual_status'] !== 'cancelled');
            $firstStart = $blocks === [] ? ($isTimed ? (int) $item['start_index'] : null) : (int) min(array_column($blocks, 'start_index'));
            $doneBlocks = count(array_filter($activeBlocks, static fn(array $block): bool => $block['manual_status'] === 'completed'));
            $plannedRanges = array_map(fn(array $block): string => $this->formatTime((int) $block['start_index']) . '–' . $this->formatTime((int) $block['end_index']), $blocks);
            $actualRangesForItem = [];
            foreach ($actuals as $actual) {
                if ($actual['start_index'] !== null && $actual['end_index'] !== null) $actualRangesForItem[] = $this->formatTime((int) $actual['start_index']) . '–' . $this->formatTime((int) $actual['end_index']);
            }

            return [
                'id' => (int) $item['daily_plan_item_id'],
                'isRoutine' => $routine !== null,
                'routineId' => $routine === null ? null : (int) $routine['routine_id'],
                'routineProgress' => $routine === null ? null : [
                    'round' => (new \DateTimeImmutable($routine['start_date']))->diff(new \DateTimeImmutable($routine['occurrence_date']))->days + 1,
                    'total' => (int) $routine['is_indefinite'] === 1 ? null : (int) $routine['duration_days'],
                    'done' => (int) $routine['done_count'],
                ],

                'title' => (string) $item['title'],
                'firstStart' => $firstStart,
                'firstTime' => $firstStart === null ? '' : $this->formatTime($firstStart),
                'carryoverDate' => $item['carryover_date'] ?? null,
                'placeName' => $item['place_name'] ?? null,
                'importance' => (string) ($item['importance'] ?? 'D'),
                'todoStatus' => (string) ($item['todo_status'] ?? 'pending'),
                'goalId' => $item['goal_id'] === null ? null : (int) $item['goal_id'],
                'goalTitle' => $item['goal_title'] === null ? null : (string) $item['goal_title'],
                'startIndex' => $isTimed ? (int) $item['start_index'] : null,
                'endIndex' => $isTimed ? (int) $item['end_index'] : null,
                'timeRange' => $timeRange,
                'plannedTimeRange' => $plannedRanges !== [] ? implode(' · ', $plannedRanges) : ($isTimed ? $this->formatTime((int) $item['start_index']) . '–' . $this->formatTime((int) $item['end_index']) : t('todo.untimed')),
                'actualTimeRange' => $actualRangesForItem === [] ? '' : t('todo.actual_time', ['time' => implode(' · ', $actualRangesForItem)]),
                'isLongDuration' => $hasLongPlan,
                'planProgress' => ($item['todo_status'] ?? '') === 'in_progress' && $doneBlocks > 0 && $doneBlocks < count($activeBlocks)
                    ? $doneBlocks . '/' . count($activeBlocks)
                    : '',
                'isCompleted' => $isCompleted,
                'hasActual' => $actuals !== [] || $item['linked_event_id'] !== null,
                'sourceUnavailable' => !empty($item['source_unavailable']),
                'unassignedActuals' => array_values(array_map(fn(array $actual): array => [
                    'title' => (string) $actual['title'],
                    'date' => ($actual['actual_date'] ?? $date) !== $date ? (string) $actual['actual_date'] : null,
                    'timeRange' => $this->formatTime((int) $actual['start_index']) . '–' . $this->formatTime((int) $actual['end_index']),
                    'minutes' => ((int) $actual['end_index'] - (int) $actual['start_index']) * 10,
                ], array_filter($actuals, static fn(array $actual): bool => empty($actual['daily_plan_block_id']) && $actual['start_index'] !== null && $actual['end_index'] !== null))),
                'planBlocks' => array_map(function (array $block) use ($actuals, $date, $reminders, $reminderSettings): array {
                    $linked = [];
                    $minutes = ((int) $block['end_index'] - (int) $block['start_index']) * 10;
                    foreach ($actuals as $actual) {
                        if ((int) ($actual['daily_plan_block_id'] ?? 0) !== (int) $block['daily_plan_block_id']) continue;
                        $actualMinutes = $actual['start_index'] === null || $actual['end_index'] === null ? null : ((int) $actual['end_index'] - (int) $actual['start_index']) * 10;
                        $linked[] = [
                            'title' => (string) $actual['title'],
                            'date' => ($actual['actual_date'] ?? $date) !== $date ? (string) $actual['actual_date'] : null,
                            'timeRange' => $actualMinutes === null ? '시간 미정' : $this->formatTime((int) $actual['start_index']) . '–' . $this->formatTime((int) $actual['end_index']),
                            'minutes' => $actualMinutes,
                            'differenceMinutes' => $actualMinutes === null ? null : $actualMinutes - $minutes,
                            'startDifferenceMinutes' => $actualMinutes === null ? null : (int) ((new \DateTimeImmutable($date))->diff(new \DateTimeImmutable($actual['actual_date'] ?? $date))->format('%r%a')) * 1440 + ((int) $actual['start_index'] - (int) $block['start_index']) * 10,
                        ];
                    }
                    return [
                        'id' => (int) $block['daily_plan_block_id'],
                        'title' => (string) $block['title'],
                        'startIndex' => (int) $block['start_index'],
                        'timeRange' => $this->formatTime((int) $block['start_index']) . '–' . $this->formatTime((int) $block['end_index']),
                        'reminderEnabled' => (int) ($block['reminder_enabled'] ?? 0) === 1,
                        'reminderMinutesBefore' => (int) ($block['reminder_minutes_before'] ?? 5),
                        'reminderTiming' => $reminders->planReminderTiming($date, (int) $block['start_index'], $reminderSettings),
                        'minutes' => $minutes,
                        'actuals' => $linked,
                        'actualMinutes' => array_sum(array_column($linked, 'minutes')),
                        'status' => in_array($block['manual_status'], ['completed', 'cancelled'], true) ? $block['manual_status'] : 'pending',
                        'isLinked' => !empty($block['is_linked']),
                    ];
                }, $blocks),
            ];
        }, $dayItems);

        if (!$blocksSupported) {
            foreach ($items as &$item) {
                if ($item['startIndex'] === null || $item['endIndex'] === null) continue;
                $minutes = ($item['endIndex'] - $item['startIndex']) * 10;
                $actuals = array_map(static fn(array $actual): array => $actual + ['differenceMinutes' => $actual['minutes'] - $minutes], $item['unassignedActuals']);
                $item['planBlocks'] = [[
                    'id' => null,
                    'title' => $item['title'],
                    'timeRange' => $this->formatTime($item['startIndex']) . '–' . $this->formatTime($item['endIndex']),
                    'minutes' => $minutes,
                    'actuals' => $actuals,
                    'actualMinutes' => array_sum(array_column($actuals, 'minutes')),
                    'status' => $item['todoStatus'],
                    'isLinked' => $item['hasActual'],
                ]];
                $item['unassignedActuals'] = [];
            }
            unset($item);
        }

        $importanceRank = ['A' => 0, 'B' => 1, 'C' => 2, 'D' => 3];
        $statusRank = array_flip(['pending', 'in_progress', 'completed', 'cancelled', 'postponed', 'external']);
        usort($items, static function (array $left, array $right) use ($importanceRank, $statusRank): int {
            $importanceComparison = ($importanceRank[$left['importance']] ?? 4)
                <=> ($importanceRank[$right['importance']] ?? 4);
            if ($importanceComparison !== 0) {
                return $importanceComparison;
            }

            $timeComparison = ($left['startIndex'] ?? 145) <=> ($right['startIndex'] ?? 145);

            return (($statusRank[$left['todoStatus']] ?? 6) <=> ($statusRank[$right['todoStatus']] ?? 6))
                ?: ((int) $right['isRoutine'] <=> (int) $left['isRoutine'])
                ?: $timeComparison
                ?: ($left['id'] <=> $right['id']);
        });

        $sourceItemsById = [];
        foreach ($items as $item) {
            if (!$item['sourceUnavailable']) $sourceItemsById[$item['id']] = $item;
        }
        $planItems = [];
        foreach ($blocksByItem as $blocks) {
            foreach ($blocks as $block) {
                $source = $sourceItemsById[(int) $block['daily_plan_item_id']] ?? null;
                $blockActuals = array_filter(
                    $actualByItem[(int) $block['daily_plan_item_id']] ?? [],
                    static fn(array $event): bool => (int) ($event['daily_plan_block_id'] ?? 0) === (int) $block['daily_plan_block_id']
                );
                $actualRanges = [];
                foreach ($blockActuals as $actual) {
                    if ($actual['start_index'] !== null && $actual['end_index'] !== null) {
                        $actualRanges[] = $this->formatTime((int) $actual['start_index']) . '–' . $this->formatTime((int) $actual['end_index']);
                    }
                }
                $planItems[] = [
                    'id' => (int) $block['daily_plan_block_id'],
                    'title' => (string) $block['title'],
                    'importance' => $source['importance'] ?? ($block['source_deleted_at'] !== null ? (string) $block['source_importance'] : (string) ($block['importance'] ?? 'D')),
                    'goalTitle' => $block['goal_title'] === null ? null : (string) $block['goal_title'],
                    'goalId' => $block['goal_id'] === null ? null : (int) $block['goal_id'],
                    'startIndex' => (int) $block['start_index'],
                    'endIndex' => (int) $block['end_index'],
                    'timeRange' => $this->formatTime((int) $block['start_index']) . '–' . $this->formatTime((int) $block['end_index']),
                    'actualTimeRanges' => $actualRanges,
                    'status' => in_array($block['manual_status'], ['completed', 'cancelled'], true) ? $block['manual_status'] : 'pending',
                    'sourceId' => $source['id'] ?? null,
                    'isLinked' => !empty($block['is_linked']),
                ];
            }
        }
        if (!$this->calendarRepository->supportsDailyPlanBlocks()) {
            foreach ($items as $item) {
                if ($item['startIndex'] === null || $item['endIndex'] === null) continue;
                $planItems[] = [
                    'id' => null,
                    'sourceId' => $item['id'],
                    'title' => $item['title'],
                    'importance' => $item['importance'],
                    'goalTitle' => $item['goalTitle'],
                    'goalId' => $item['goalId'],
                    'startIndex' => $item['startIndex'],
                    'endIndex' => $item['endIndex'],
                    'timeRange' => $this->formatTime($item['startIndex']) . '–' . $this->formatTime($item['endIndex']),
                    'actualTimeRanges' => [],
                    'status' => $item['todoStatus'],
                    'isLinked' => $item['isCompleted'],
                ];
            }
        }
        usort($planItems, static fn(array $left, array $right): int =>
            ($left['startIndex'] <=> $right['startIndex']) ?: ($left['id'] <=> $right['id'])
        );

        $usedRecurringTemplateIds = $day === null ? [] : $this->calendarRepository->getUsedRecurringTemplateIds($userId, (int) $day['id']);
        $agendaItems = array_values(array_filter($items, static fn(array $item): bool => !$item['sourceUnavailable']));
        usort($agendaItems, static fn(array $a, array $b): int =>
            [$a['firstStart'] ?? PHP_INT_MAX, $a['id']] <=> [$b['firstStart'] ?? PHP_INT_MAX, $b['id']]);
        return [
            'date' => $date,
            'agendaItems' => $agendaItems,
            'agendaCount' => count(array_filter($agendaItems, static fn(array $item): bool => $item['todoStatus'] !== 'cancelled')),
            'progressCount' => count(array_filter($agendaItems, static fn(array $item): bool => $item['todoStatus'] === 'in_progress')),
            'agendaCompletedCount' => count(array_filter($agendaItems, static fn(array $item): bool => $item['isCompleted'])),
            'todoStatusSupported' => $this->calendarRepository->supportsTodoStatus(),
            'planRemindersSupported' => $this->calendarRepository->supportsPlanBlockReminders(),
            'carryovers' => $this->calendarRepository->listTodoCarryovers($userId, $date),
            'carryoverSupported' => $this->calendarRepository->supportsTodoCarryover(),
            'planItems' => $planItems,
            'activityItems' => $items,
            'items' => $items,
            'pendingItems' => array_values(array_filter($items, static fn(array $item): bool => !$item['isCompleted'])),
            'completedItems' => array_values(array_filter($items, static fn(array $item): bool => $item['isCompleted'])),
            'blockTemplates' => array_map(static function (array $template) use ($usedRecurringTemplateIds): array {
                $template['isUsedOnDate'] = in_array((int) $template['id'], $usedRecurringTemplateIds, true);
                return $template;
            }, $this->planService->getBlockTemplates($userId)),
            'goalOptions' => $this->goalService->activeGoalOptions($userId),
        ];
    }

    public function updateStatus(int $userId, int $itemId, string $status): bool
    {
        return $this->calendarRepository->updateTodoStatus($userId, $itemId, $status);
    }

    public function saveStatus(int $userId, int $itemId, string $status, mixed $note = null): array
    {
        if ($itemId <= 0 || !in_array($status, ['pending','completed','cancelled','postponed','in_progress','external'], true)) return ['ok'=>false, 'code'=>422, 'message'=>'상태를 확인해 주세요.'];
        if ($note !== null) {
            if (!is_string($note) || !in_array($status, ['in_progress','postponed'], true) || mb_strlen($note) > 500) return ['ok'=>false, 'code'=>422, 'message'=>'이어가기 메모는 500자 이내로 입력해 주세요.'];
            $note = trim($note);
            if ($note !== '' && !$this->calendarRepository->supportsTodoFollowup()) return ['ok'=>false, 'code'=>503, 'message'=>'메모 저장을 위한 업데이트가 필요합니다.'];
        }
        if (!$this->calendarRepository->updateTodoStatus($userId, $itemId, $status, $note)) return ['ok'=>false, 'code'=>422, 'message'=>'상태를 변경하지 못했습니다.'];
        return ['ok'=>true, 'status'=>$this->calendarRepository->getTodoFollowup($userId, $itemId)['todo_status'] ?? $status];
    }

    public function getFollowup(int $userId, int $itemId): array
    {
        $item = $this->calendarRepository->getTodoFollowup($userId, $itemId);
        if ($item === null) return ['ok' => false, 'status' => 404, 'message' => '할 일을 찾을 수 없습니다.'];
        return ['ok' => true, 'itemId' => $itemId, 'note' => (string) ($item['followup_note'] ?? ''), 'sourceId' => $item['source_carryover_item_id'],
            'supported' => $this->calendarRepository->supportsTodoFollowup()];
    }

    public function saveFollowup(int $userId, array $input): array
    {
        $id = filter_var($input['daily_plan_item_id'] ?? null, FILTER_VALIDATE_INT);
        $note = is_string($input['note'] ?? null) ? trim($input['note']) : null;
        $length = $note === null ? false : preg_match_all('/./us', $note);
        if ($id === false || $id <= 0 || $length === false || $length > 500) {
            return ['ok' => false, 'status' => 422, 'message' => '이어가기 메모는 500자 이내로 입력해 주세요.'];
        }
        $current = $this->getFollowup($userId, (int) $id);
        if (!$current['ok']) return $current;
        if (!$current['supported']) return ['ok' => false, 'status' => 503, 'message' => '메모 저장을 위한 데이터베이스 업데이트가 필요합니다.'];
        if (!$this->calendarRepository->updateTodoFollowup($userId, (int) $id, $note)) return ['ok' => false, 'status' => 409, 'message' => '메모를 저장하지 못했습니다.'];
        return ['ok' => true, 'itemId' => (int) $id, 'note' => $note, 'supported' => true];
    }

    public function registerCarryover(int $userId, array $input): array
    {
        $id = filter_var($input['source_item_id'] ?? null, FILTER_VALIDATE_INT);
        $today = date('Y-m-d');
        if ($id === false || $id <= 0) return ['ok' => false, 'status' => 422, 'message' => '어제의 할 일을 확인해 주세요.'];
        $source = $this->calendarRepository->getTodoFollowup($userId, (int) $id);
        if ($source === null) return ['ok' => false, 'status' => 404, 'message' => '할 일을 찾을 수 없습니다.'];
        if ($source['calendar_date'] !== date('Y-m-d', strtotime('-1 day')) || !in_array($source['todo_status'], ['in_progress', 'postponed'], true)) return ['ok' => false, 'status' => 422, 'message' => '어제의 진행 중·연기한 할 일만 등록할 수 있습니다.'];
        if (!$this->calendarRepository->supportsTodoCarryover()) return ['ok' => false, 'status' => 503, 'message' => '이어 등록을 위한 데이터베이스 업데이트가 필요합니다.'];
        $created = $this->calendarRepository->registerTodoCarryover($userId, (int) $id, $today);
        if ($created === null) return ['ok' => false, 'status' => 409, 'message' => '오늘 할 일로 등록하지 못했습니다. 다시 확인해 주세요.'];
        return ['ok' => true, 'itemId' => $created, 'date' => $today, 'message' => '어제 기록을 유지하고 오늘 할 일로 등록했습니다.'];
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function createRecurring(int $userId, array $input): array
    {
        $input['duration_index'] = 6;
        $validation = $this->planService->validateBlockTemplateInput($userId, $input);
        if (!$validation['ok']) return ['ok' => false, 'message' => (string) (reset($validation['errors']) ?: '반복 할 일을 확인해 주세요.')];
        try {
            $id = $this->planService->createBlockTemplate($userId, $validation['data']);
        } catch (\Throwable $exception) {
            return ['ok' => false, 'message' => '반복 할 일을 추가하지 못했습니다.'];
        }
        if ($id === null) return ['ok' => false, 'message' => '반복 할 일을 추가하지 못했습니다.'];
        return ['ok' => true, 'message' => '반복 할 일을 추가했습니다.'];
    }

    /** @return array<string, mixed> */
    public function complete(int $userId, int $itemId, mixed $requestedStart, mixed $requestedEnd): array
    {
        return (new DashboardService())->changeStatus($userId, $itemId, 'completed');
    }

    /** @return array<string, mixed> */
    public function create(int $userId, array $input): array
    {
        if (array_key_exists('plan_block_template_id', $input)) {
            $templateId = filter_var($input['plan_block_template_id'], FILTER_VALIDATE_INT);
            if ($templateId === false || $templateId <= 0) {
                return ['ok' => false, 'message' => '사용할 수 있는 계획 블록을 찾을 수 없습니다.'];
            }
            $date = $this->normalizeDate(is_string($input['date'] ?? null) ? $input['date'] : date('Y-m-d'));
            if ($date === CalendarRepository::SOMEDAY_DATE) return ['ok' => false, 'message' => '날짜를 확인해 주세요.'];
            $result = $this->calendarRepository->useRecurringTemplate($userId, $date, (int) $templateId);
            if ($result === null) return ['ok' => false, 'message' => '사용할 수 있는 계획 블록을 찾을 수 없습니다.'];
            return [
                'ok' => true,
                'message' => '할 일을 추가했어요',
                'date' => $date,
                'item' => [
                    'id' => $result['itemId'],
                    'title' => (string) $result['item']['title'],
                    'importance' => (string) $result['item']['importance'],
                    'goalId' => $result['item']['goal_id'] === null ? null : (int) $result['item']['goal_id'],
                    'scheduleType' => 'unscheduled',
                ],
            ];
        }
        $someday = ($input['date_mode'] ?? '') === 'someday';
        $selectedDate = $input['date'] ?? date('Y-m-d');
        if (!$someday && (!is_string($selectedDate) || $this->normalizeDate($selectedDate) !== $selectedDate || $selectedDate >= CalendarRepository::SOMEDAY_DATE)) {
            return ['ok' => false, 'message' => '날짜를 확인해 주세요.'];
        }
        $validation = $this->calendarService->validateDailyPlanItemInput([
            'date' => $someday ? date('Y-m-d') : $selectedDate,
            'location_json' => $input['location_json'] ?? null,
            'title' => $input['title'] ?? '',
            'importance' => $input['importance'] ?? 'D',
            'goal_id' => $input['goal_id'] ?? '',
            'schedule_type' => 'unscheduled',
        ]);
        if (!$validation['ok']) {
            return ['ok' => false, 'message' => (string) (reset($validation['errors']) ?: '할 일 이름을 확인해주세요.')];
        }
        if ($someday) $validation['data']['date'] = CalendarRepository::SOMEDAY_DATE;
        if (($input['is_routine'] ?? null) === '1') {
            if ($someday) return ['ok' => false, 'message' => '루틴에는 시작일이 필요해요.'];
            $data = $validation['data'];
            $reminder = $this->validReminder($input['plan_reminder'] ?? null);
            if ($reminder === false) return ['ok' => false, 'message' => '알림 설정을 확인해 주세요.'];
            if (($input['agenda_form'] ?? '') === '1') $data['placementReminder'] = $reminder;
            $startInput = (string) ($input['routine_start_date'] ?? $data['date']);
            $data['date'] = $this->normalizeDate($startInput);
            $end = (string) ($input['routine_end_date'] ?? '');
            $startSlot = $input['routine_start_index'] ?? '';
            $endSlot = $input['routine_end_index'] ?? '';
            if ($startSlot !== '' || $endSlot !== '') {
                $startSlot = filter_var($startSlot, FILTER_VALIDATE_INT);
                $endSlot = filter_var($endSlot, FILTER_VALIDATE_INT);
                if ($startSlot === false || $endSlot === false || $startSlot < 0 || $endSlot > 144 || $startSlot >= $endSlot) {
                    return ['ok' => false, 'message' => '루틴의 시작 시간과 종료 시간을 확인해 주세요.'];
                }
                $data['routineRange'] = [$startSlot, $endSlot];
            }
            $itemId = null;
            $created = $data['date'] === $startInput && (new RoutineTodoService())->create($userId, $data, $end, $itemId);
            if (!$created) return ['ok' => false, 'message' => '루틴을 추가하지 못했습니다. 이름과 시작일, 종료일(최대 365일)을 확인해 주세요.'];
            return ['ok' => true, 'message' => '루틴을 추가했어요', 'date' => $data['date'], 'item' => $itemId === null ? null : ['id' => $itemId]];
        }
        $fromSheet = ($input['agenda_form'] ?? '') === '1';
        $starts = $fromSheet ? [] : ($input['plan_start'] ?? []);
        $ends = $fromSheet ? [] : ($input['plan_end'] ?? []);
        if (!is_array($starts) || !is_array($ends) || count($starts) !== count($ends) || count($starts) > 144) {
            return ['ok' => false, 'message' => '계획 시간을 확인해 주세요.'];
        }
        $ranges = [];
        $ends = array_values($ends);
        foreach (array_values($starts) as $index => $startValue) {
            $endValue = $ends[$index];
            $start = filter_var($startValue, FILTER_VALIDATE_INT);
            $end = filter_var($endValue, FILTER_VALIDATE_INT);
            if ($someday || $start === false || $end === false || $start < 0 || $end > 144 || $start >= $end) {
                return ['ok' => false, 'message' => '계획을 배치할 날짜와 시작·종료 시간을 확인해 주세요.'];
            }
            $ranges[] = [$start, $end];
        }
        usort($ranges, static fn(array $a, array $b): int => $a <=> $b);
        $lead = $input['plan_reminder'] ?? '';
        $reminder = $this->validReminder($lead);
        if ($reminder === false || (!$fromSheet && $reminder !== null && $ranges === [])) {
            return ['ok' => false, 'message' => '계획 시간과 알림 설정을 확인해 주세요.'];
        }
        $itemId = $this->calendarRepository->createAgendaTodo($userId, $validation['data'], $ranges, $reminder, $fromSheet);
        if ($itemId === null) {
            return ['ok' => false, 'message' => $ranges === [] ? '할 일을 추가하지 못했습니다.' : '겹치는 계획이 있거나 계획을 저장하지 못했어요.'];
        }

        return [
            'ok' => true,
            'message' => $ranges === [] ? '할 일을 추가했어요' : '계획에 배치했어요',
            'date' => $someday ? null : $validation['data']['date'],
            'item' => [
                'id' => $itemId,
                'title' => (string) $validation['data']['title'],
                'importance' => (string) $validation['data']['importance'],
                'goalId' => $validation['data']['goalId'] === null ? null : (int) $validation['data']['goalId'],
                'scheduleType' => $ranges === [] ? 'unscheduled' : 'timed',
            ],
        ];
    }

    public function getAgenda(int $userId, string $date): array
    {
        $upcoming = $someday = [];
        foreach ($this->calendarRepository->todoAgendaRows($userId, date('Y-m-d')) as $row) {
            $row['time'] = $row['first_start'] === null ? '' : $this->formatTime((int) $row['first_start']);
            if ($row['calendar_date'] === CalendarRepository::SOMEDAY_DATE) {
                $someday[] = $row;
            } elseif ($row['calendar_date'] !== $date) {
                $upcoming[$row['calendar_date']][] = $row;
            }
        }
        return ['upcoming' => $upcoming, 'someday' => $someday];
    }

    public function moveAgenda(int $userId, array $input, ?array &$receipt = null): array
    {
        $id = filter_var($input['daily_plan_item_id'] ?? null, FILTER_VALIDATE_INT);
        $expected = $input['source_date'] ?? null;
        $today = date('Y-m-d');
        $destination = $input['destination'] ?? null;
        $target = match ($destination) {
            'today' => $today,
            'someday' => CalendarRepository::SOMEDAY_DATE,
            'upcoming' => $input['target_date'] ?? null,
            default => null,
        };
        if (!$id || $id < 1 || !is_string($expected) || $expected < $today || $this->normalizeDate($expected) !== $expected
            || !is_string($target) || $this->normalizeDate($target) !== $target
            || ($destination === 'upcoming' && ($target <= $today || $target >= CalendarRepository::SOMEDAY_DATE))
            || !$this->calendarRepository->moveAgendaTodo($userId, $id, $expected, $target, $receipt)) {
            return ['ok' => false, 'message' => '할 일을 옮기지 못했어요. 목록을 새로 열어 확인해 주세요.'];
        }
        $label = match ($destination) {
            'today' => '오늘로',
            'someday' => '언젠가로',
            default => (new \DateTimeImmutable($target))->format('n월 j일') . '로',
        };
        return ['ok' => true, 'message' => '‘' . $receipt['title'] . '’을(를) ' . $label . ' 옮겼어요.', 'date' => $today];
    }

    public function undoAgendaMove(int $userId, array $receipt): bool
    {
        return $this->calendarRepository->undoAgendaMove($userId, $receipt);
    }

    public function getReviewAgenda(int $userId, string $date): array
    {
        $someday = array_values(array_filter($this->getAgenda($userId, $date)['someday'],
            static fn(array $item): bool => !in_array($item['todo_status'], ['completed', 'cancelled'], true)));
        $priority = array_flip(['A', 'B', 'C', 'D']);
        usort($someday, static fn(array $a, array $b): int =>
            [($priority[$a['importance']] ?? 4), $a['id']] <=> [($priority[$b['importance']] ?? 4), $b['id']]);
        $carried = [];
        $day = new \DateTimeImmutable($date);
        $reviewDay = $this->calendarRepository->findDay($userId, $date);
        $items = $reviewDay === null ? [] : $this->calendarRepository->getDailyPlanItems($userId, (int) $reviewDay['id'], includeAgenda: true);
        foreach ($items as $item) {
            if ($item['carryover_date'] === null || in_array($item['todo_status'], ['completed', 'cancelled'], true)) continue;
            $itemId = (int) $item['daily_plan_item_id'];
            $original = $this->calendarRepository->getTodoFollowup($userId, $itemId);
            $seen = [$itemId => true];
            while (!empty($original['source_carryover_item_id'])) {
                $sourceId = (int) $original['source_carryover_item_id'];
                if (isset($seen[$sourceId])) break;
                $source = $this->calendarRepository->getTodoFollowup($userId, $sourceId);
                if ($source === null) break;
                $seen[$sourceId] = true;
                $original = $source;
            }
            $days = (int) (new \DateTimeImmutable($original['calendar_date'] ?? $date))->diff($day)->format('%r%a');
            if ($days >= 3) $carried[] = ['id' => $itemId, 'title' => $item['title'], 'days' => $days];
        }
        return ['someday' => array_slice($someday, 0, 3), 'carried' => $carried];
    }

    /** @return array{ok: bool, message: string} */
    public function createToday(int $userId, mixed $title): array
    {
        return $this->create($userId, [
            'date' => date('Y-m-d'),
            'title' => $title,
            'importance' => 'D',
            'goal_id' => '',
        ]);
    }

    /** @return array{ok: bool, message: string} */
    public function updateToday(int $userId, array $input): array
    {
        $itemId = filter_var($input['daily_plan_item_id'] ?? null, FILTER_VALIDATE_INT);
        $item = $itemId === false || $itemId <= 0
            ? null
            : $this->calendarRepository->getDailyPlanItemForCompletion($userId, (int) $itemId);

        if ($item === null || $item['calendar_date'] < date('Y-m-d') || (new RoutineTodoRepository())->occurrence($userId, (int) $itemId) !== null) {
            return ['ok' => false, 'message' => '수정할 할 일을 찾을 수 없습니다.'];
        }

        $selectedDate = $input['date'] ?? '';
        $input['date'] = date('Y-m-d');
        $input['daily_plan_item_id'] = (int) $itemId;
        // This editor changes source details only; never accept schedule or link changes here.
        $input['schedule_type'] = 'unscheduled';
        unset($input['estimated_duration_minutes']);
        $validation = $this->calendarService->validateDailyPlanItemInput($input, true);
        if (!$validation['ok']) {
            return ['ok' => false, 'message' => (string) (reset($validation['errors']) ?: '할 일 내용을 확인해주세요.')];
        }

        $newDate = $input['schedule_someday_for'] ?? '';
        if (!is_string($newDate) || ($newDate !== '' && ($item['calendar_date'] !== CalendarRepository::SOMEDAY_DATE
            || $newDate === CalendarRepository::SOMEDAY_DATE || $this->normalizeDate($newDate) !== $newDate))) {
            return ['ok' => false, 'message' => '날짜를 확인해 주세요.'];
        }
        $data = $validation['data'];
        if (($input['sheet_edit'] ?? '') === '1') {
            $target = ($input['date_mode'] ?? '') === 'someday' ? CalendarRepository::SOMEDAY_DATE : $selectedDate;
            $minutes = $this->validReminder($input['plan_reminder'] ?? null);
            $convert = ($input['is_routine'] ?? '') === '1';
            if (!is_string($target) || $this->normalizeDate($target) !== $target || $minutes === false
                || ($convert && ($target < date('Y-m-d') || $target === CalendarRepository::SOMEDAY_DATE))) {
                return ['ok' => false, 'message' => '날짜, 알림 또는 루틴 상태를 확인해 주세요.'];
            }
            $tx = new RoutineTodoRepository();
            $ok = $tx->transaction(function () use ($tx, $userId, $itemId, $item, $data, $target, $minutes, $convert, $input): bool {
                $tx->lockOwner($userId);
                $current = $this->calendarRepository->getTodoFollowup($userId, (int) $itemId);
                if ($current === null || $current['calendar_date'] !== $item['calendar_date'] || $tx->occurrence($userId, (int) $itemId) !== null) return false;
                if ($convert && !in_array($current['todo_status'], ['pending','completed','cancelled'], true)) return false;
                if (!$this->calendarRepository->updateDailyPlanItemDetails($userId, (int) $itemId, $data['title'], $data['importance'], $data['goalId'], $data['locationChange'])) return false;
                if ($target !== $current['calendar_date'] && !$this->calendarRepository->moveAgendaTodo($userId, (int) $itemId, $current['calendar_date'], $target)) return false;
                if (array_key_exists('plan_reminder', $input)) (new \App\Models\TodoSheetRepository())->saveReminder((int) $itemId, $minutes);
                if (!$convert) return true;
                return (new RoutineTodoService())->create($userId, array_replace($data, [
                    'date' => $target, 'existingItemId' => (int) $itemId, 'existingStatus' => $current['todo_status'],
                ]), is_string($input['routine_end_date'] ?? null) ? $input['routine_end_date'] : '');
            });
            return $ok === true ? ['ok' => true, 'message' => '할 일을 수정했어요.', 'date' => $target === CalendarRepository::SOMEDAY_DATE ? null : $target]
                : ['ok' => false, 'message' => '할 일을 수정하지 못했어요.'];
        }
        if (!$this->calendarRepository->updateDailyPlanItemDetails($userId, (int) $itemId, $data['title'], $data['importance'], $data['goalId'],
            $data['locationChange'], $newDate === '' ? null : $newDate)) {
            return ['ok' => false, 'message' => '할 일을 수정하지 못했습니다.'];
        }

        return ['ok' => true, 'message' => '할 일을 수정했습니다.', 'date' => $newDate === '' ? null : $newDate];
    }

    /** @return array<string, mixed> */
    public function deleteToday(int $userId, int $itemId): array
    {
        if ((new RoutineTodoRepository())->occurrence($userId, $itemId) !== null) {
            return ['ok' => false, 'message' => '루틴 회차는 취소하거나 루틴 모음에서 관리해 주세요.'];
        }
        $item = $itemId > 0 ? $this->calendarRepository->getDailyPlanItemForCompletion($userId, $itemId) : null;
        if ($item === null || !in_array($item['calendar_date'], [date('Y-m-d'), CalendarRepository::SOMEDAY_DATE], true)) {
            return ['ok' => false, 'message' => '삭제할 오늘의 할 일을 찾을 수 없습니다.'];
        }
        if (!$this->calendarRepository->deleteDailyPlanItem($userId, $itemId)) {
            return ['ok' => false, 'message' => '할 일을 삭제하지 못했습니다.'];
        }
        return ['ok' => true, 'message' => '할 일을 삭제했습니다.'];
    }

    private function formatTime(int $index): string
    {
        return $index === 144
            ? '24:00'
            : sprintf('%02d:%02d', intdiv($index, 6), ($index % 6) * 10);
    }

    private function normalizeDate(string $date): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if ($parsed instanceof \DateTimeImmutable && $parsed->format('Y-m-d') === $date) {
                return $date;
            }
        }

        return date('Y-m-d');
    }
}
