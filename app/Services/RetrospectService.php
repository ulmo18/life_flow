<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\MemoRepository;
use App\Models\RetrospectRepository;
use DateTimeImmutable;
use DateTimeZone;

final class RetrospectService
{
    private RetrospectRepository $retrospectRepository;
    private MemoRepository $memoRepository;

    public function __construct()
    {
        $this->retrospectRepository = new RetrospectRepository();
        $this->memoRepository = new MemoRepository();
    }

    /** @return array<string, mixed> */
    public function getPageData(int $userId, ?string $requestedDate, ?string $requestedSort, bool $editPublished = false): array
    {
        $date = $this->normalizeDate($requestedDate);
        $sort = $this->normalizeSort($requestedSort);
        $isToday = $date === date('Y-m-d');
        $canEdit = $this->isEditableDate($date);
        $report = $this->retrospectRepository->findReport($userId, $date);
        $isSubmitted = $report !== null && (string) $report['status'] === 'submitted';
        $isEditingPublished = $isSubmitted && $canEdit && $editPublished;
        $useSnapshots = $isSubmitted && !$isEditingPublished;
        $isEmptyHistory = !$canEdit && !$isSubmitted;

        if ($useSnapshots) {
            $snapshot = $this->buildSnapshotFromReport($userId, $report, $sort);
        } elseif ($isEmptyHistory) {
            $snapshot = $this->emptySnapshot();
        } else {
            $snapshot = $this->buildLiveSnapshot($userId, $date, $sort);
        }

        $standaloneMemoItems = $useSnapshots
            ? $this->formatSnapshotMemoItems($this->retrospectRepository->listMemoItems((int) $report['id'], $userId))
            : $this->formatMemoItems($this->memoRepository->listForDate($userId, $date));
        $memoItems = $this->combineMemoItems($standaloneMemoItems, $snapshot['actualItems']);
        $routineItems = $this->withRoutineDetails($userId, $snapshot['routineItems'], $date);
        $scheduleItems = $this->buildScheduleItems($snapshot['planItems'], $snapshot['actualItems'], $sort);
        if ($sort === 'tag') {
            $tagMinutes = [];
            $untaggedMinutes = 0;
            foreach ($snapshot['actualItems'] as $actual) {
                $minutes = max(0, (int) ($actual['durationMinutes'] ?? 0));
                if (!empty($actual['tagPresent'])) {
                    $name = trim((string) ($actual['tag_name'] ?? ''));
                    $tagMinutes[$name] = ($tagMinutes[$name] ?? 0) + $minutes;
                } else {
                    $untaggedMinutes += $minutes;
                }
            }
            $multipleMinutes = 0;
            foreach ($scheduleItems as $row) {
                if ($row['tagGroupKind'] !== 'multiple') continue;
                foreach ($row['linkedActuals'] as $actual) $multipleMinutes += max(0, (int) $actual['durationMinutes']);
            }
            foreach ($scheduleItems as &$row) {
                $minutes = match ($row['tagGroupKind']) {
                    'tag' => $tagMinutes[$row['tagGroupLabel']] ?? 0,
                    'multiple' => $multipleMinutes,
                    default => $untaggedMinutes,
                };
                $row['tagTotalMinutes'] = $minutes;
                $row['tagTotalLabel'] = $this->formatMinutes($minutes);
            }
            unset($row);
        }
        $recordComposition = $this->buildRecordComposition(
            count($routineItems),
            count($snapshot['planItems']),
            count($snapshot['actualItems']),
            count($memoItems)
        );
        $isFuture = $date > date('Y-m-d');
        $texts = $this->textsFromReport($report);
        $hasDraftText = count(array_filter($texts, static fn(string $text): bool => trim($text) !== '')) > 0;
        $showEmptyGuide = $canEdit && !$isSubmitted && !$hasDraftText
            && $routineItems === [] && $snapshot['planItems'] === []
            && $snapshot['actualItems'] === [] && $memoItems === [];

        return [
            'date' => $date,
            'dateTitle' => $this->formatDateTitle($date),
            'dateSubTitle' => $this->formatDateSubTitle($date),
            'prevDate' => $this->shiftDate($date, '-1 day'),
            'nextDate' => $this->shiftDate($date, '+1 day'),
            'todayDate' => date('Y-m-d'),
            'isToday' => $isToday,
            'isEditingPublished' => $isEditingPublished,
            'canEdit' => $canEdit,
            'isFuture' => $isFuture,
            'futureMessageKey' => $isFuture ? 'retrospect.future_message_' . random_int(1, 4) : null,
            'isEmptyHistory' => $isEmptyHistory,
            'showEmptyGuide' => $showEmptyGuide,
            'sort' => $sort,
            'report' => $report,
            'texts' => $texts,
            'summary' => $snapshot['summary'],
            'planItems' => $snapshot['planItems'],
            'actualItems' => $snapshot['actualItems'],
            'activityComparisons' => $snapshot['activityComparisons'],
            'unplannedActualItems' => $snapshot['unplannedActualItems'],
            'scheduleItems' => $scheduleItems,
            'routineItems' => $routineItems,
            'memoItems' => $memoItems,
            'recordComposition' => $recordComposition,
            'statusLabel' => $isSubmitted ? '발행됨' : ($canEdit ? '작성중' : '회고 없음'),
        ];
    }

    /** @return array<string, mixed> */
    public function getHistoryData(int $userId, int $requestedPage, ?string $requestedMonth = null): array
    {
        $perPage = 20;
        $page = max(1, $requestedPage);
        $month = is_string($requestedMonth) ? $requestedMonth : '';
        $monthDate = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1 ? DateTimeImmutable::createFromFormat('!Y-m-d', $month . '-01') : false;
        if ($monthDate === false || $monthDate->format('Y-m') !== $month) {
            $month = '';
            $monthDate = false;
        }
        $rows = $this->retrospectRepository->listPublishedReports($userId, $perPage + 1, ($page - 1) * $perPage, $monthDate ? $monthDate->format('Y-m-d') : null, $monthDate ? $monthDate->format('Y-m-t') : null);
        $hasNext = count($rows) > $perPage;
        if ($hasNext) {
            array_pop($rows);
        }

        return [
            'items' => array_map(function (array $row): array {
                $texts = $this->textsFromReport($row);
                $snippet = $texts['today_review'] !== ''
                    ? $texts['today_review']
                    : ($texts['today_thoughts'] !== '' ? $texts['today_thoughts'] : $texts['tomorrow_plan']);

                return [
                    'date' => (string) $row['report_date'],
                    'dateTitle' => $this->formatDateTitle((string) $row['report_date']),
                    'dateSubTitle' => $this->formatDateSubTitle((string) $row['report_date']),
                    'monthLabel' => (new DateTimeImmutable((string) $row['report_date']))->format('Y년 n월'),
                    'texts' => $texts,
                    'snippet' => mb_strlen($snippet) > 90 ? mb_substr($snippet, 0, 90) . '…' : $snippet,
                    'planAchievementRate' => (int) $row['plan_achievement_rate'],
                    'planAchievementLabel' => $this->planAchievementLabel((int) $row['plan_total_count'], (int) $row['plan_achievement_rate'], !empty($row['has_ambiguous_links'])),
                    'routineAchievementRate' => (int) $row['routine_achievement_rate'],
                    'submittedAt' => (string) ($row['submitted_at'] ?? ''),
                ];
            }, $rows),
            'page' => $page,
            'month' => $month,
            'hasPrevious' => $page > 1,
            'hasNext' => $hasNext,
        ];
    }

    /** @return array<string, mixed>|null */
    public function getPublishedReportData(int $userId, ?string $requestedDate): ?array
    {
        $date = $this->normalizeDate($requestedDate);
        $report = $this->retrospectRepository->findReport($userId, $date);
        if ($report === null || (string) $report['status'] !== 'submitted') {
            return null;
        }

        return $this->buildPublishedReportData($userId, $report);
    }

    public function getTryLinkData(int $userId, string $date): array
    {
        $report = $this->retrospectRepository->findReport($userId, $date);
        if ($report === null || $report['status'] !== 'submitted') return ['linked' => [], 'unavailable' => [], 'available' => [], 'hasTry' => false];
        $linked = [];
        $available = [];
        try {
            foreach ($this->retrospectRepository->listTryEvents($userId, (int) $report['id'], $date) as $event) {
                $event['timeRange'] = $event['start_index'] === null || $event['end_index'] === null ? '시간 미정' : $this->formatTimeRange((int) $event['start_index'], (int) $event['end_index']);
                $event['tryChanged'] = $event['link_id'] !== null && (string) $event['try_text_snapshot'] !== (string) ($report['tomorrow_plan'] ?? '');
                if ($event['link_id'] !== null) $linked[] = $event;
                else $available[] = $event;
            }
            return ['linked' => $linked, 'unavailable' => $this->retrospectRepository->listUnavailableTryEvents($userId, (int) $report['id'], $date), 'available' => $available, 'hasTry' => trim((string) ($report['tomorrow_plan'] ?? '')) !== ''];
        } catch (\Throwable $exception) {
            error_log('[retrospect] try link data unavailable');
            return ['linked' => [], 'unavailable' => [], 'available' => [], 'hasTry' => false, 'error' => '연결 정보를 불러오지 못했습니다. 잠시 후 다시 시도해 주세요.'];
        }
    }

    public function changeTryEventLink(int $userId, string $date, int $id, bool $remove): bool
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($id <= 0 || !$parsed || $parsed->format('Y-m-d') !== $date) return false;
        try {
            return $remove ? $this->retrospectRepository->unlinkTryEvent($userId, $date, $id) : $this->retrospectRepository->linkTryEvent($userId, $date, $id);
        } catch (\Throwable $exception) {
            error_log('[retrospect] try link change failed');
            return false;
        }
    }

    /** @return array<string, mixed>|null */
    public function getLatestPublishedReportData(int $userId): ?array
    {
        $report = $this->retrospectRepository->findLatestSubmittedReport($userId);
        return $report === null ? null : $this->buildPublishedReportData($userId, $report);
    }

    /** @param array<string, mixed> $report @return array<string, mixed> */
    private function buildPublishedReportData(int $userId, array $report): array
    {
        $date = (string) $report['report_date'];

        $snapshot = $this->buildSnapshotFromReport($userId, $report, 'time');
        $standaloneMemos = $this->formatSnapshotMemoItems(
            $this->retrospectRepository->listMemoItems((int) $report['id'], $userId)
        );
        $memoItems = $this->combineMemoItems($standaloneMemos, $snapshot['actualItems']);
        $routineItems = $snapshot['routineItems'];
        $composition = $this->buildRecordComposition(
            count($routineItems),
            count($snapshot['planItems']),
            count($snapshot['actualItems']),
            count($memoItems)
        );

        try {
            $feedback = (new RetrospectFeedbackService())->generate($snapshot['planItems'], $snapshot['actualItems'], $routineItems, $date);
        } catch (\Throwable $exception) {
            error_log('[retrospect] feedback generation failed');
            $feedback = null;
        }
        $feedbackRule = (string) ($feedback['rule'] ?? '');
        $feedbackPrompt = match ($feedbackRule) {
            'linked_a_records', 'linked_b_records' => '이 활동들 가운데 다음에도 시간을 남겨두고 싶은 것은 무엇인가요?',
            'linked_c_records', 'linked_d_records', 'linked_plan_duration' => '오늘의 기록에서 다음에는 다르게 시간을 쓰고 싶은 부분이 있나요?',
            'actual_records' => '오늘 보낸 시간 중 다음에도 이어가고 싶은 순간은 무엇인가요?',
            'routine_60_days' => '이 루틴을 이어오는 데 도움이 된 것은 무엇인가요?',
            'routine_period_comparison' => '두 기간의 차이를 보며 앞으로 어떻게 이어가고 싶은가요?',
            default => '',
        };
        $feedbackIsSchedule = in_array($feedbackRule, ['linked_a_records', 'linked_b_records', 'linked_c_records', 'linked_d_records', 'linked_plan_duration', 'actual_records'], true);

        $editorialLines = [
            '오늘의 기록은 내일을 위한 작은 이정표가 됩니다.',
            '지나온 하루를 돌아보는 일도 앞으로 나아가는 한 걸음입니다.',
            '작은 순간을 살피면 나에게 소중한 방향이 보입니다.',
            '오늘을 적어 두면 다음 걸음을 고르는 힘이 됩니다.',
        ];
        $editorialLine = $editorialLines[((int) (new DateTimeImmutable($date))->format('z')) % count($editorialLines)];

        $completedGoalIds = [];
        foreach ($this->buildMilestoneItems($userId, $date) as $item) {
            if ($item['type'] === 'goal') $completedGoalIds[(int) $item['id']] = true;
        }
        $goalReviews = $completedGoalIds === [] ? [] : array_values(array_filter(
            $this->getGoalReviewData($userId)['goals'],
            static fn(array $goal): bool => isset($completedGoalIds[$goal['id']])
        ));

        return [
            'date' => $date,
            'editorialLine' => $editorialLine,
            'dateTitle' => $this->formatDateTitle($date),
            'dateSubTitle' => $this->formatDateSubTitle($date),
            'submittedAt' => $this->formatSubmittedAt((string) ($report['submitted_at'] ?? '')),
            'canEdit' => $this->isEditableDate($date),
            'texts' => $this->textsFromReport($report),
            'summary' => $snapshot['summary'],
            'planItems' => $snapshot['planItems'],
            'actualItems' => $snapshot['actualItems'],
            'activityComparisons' => $snapshot['activityComparisons'],
            'unplannedActualItems' => $snapshot['unplannedActualItems'],
            'scheduleItems' => $this->buildScheduleItems($snapshot['planItems'], $snapshot['actualItems'], 'time'),
            'routineItems' => $routineItems,
            'memoItems' => $memoItems,
            'recordComposition' => $composition,
            'feedback' => $feedback,
            'feedbackPrompt' => $feedbackPrompt,
            'feedbackIsSchedule' => $feedbackIsSchedule,
            'goalReviews' => $goalReviews,
            'milestones' => $this->retrospectRepository->listMilestoneItems((int) $report['id'], $userId),
            'adjacent' => $this->retrospectRepository->findAdjacentPublishedDates($userId, $date),
        ];
    }

    /** @return array<string, mixed> */
    public function getGoalReviewData(int $userId): array
    {
        $historyRows = $this->retrospectRepository->listCompletedGoalActivityHistory($userId);
        $goalHistory = [];
        $statusLabels = ['pending' => '미정', 'in_progress' => '진행 중', 'completed' => '완료', 'cancelled' => '취소', 'postponed' => '연기', 'external' => '위임'];
        foreach ($historyRows['plans'] as $row) {
            $id = (int) $row['goal_id'];
            $minutes = ((int) $row['end_index'] - (int) $row['start_index']) * 10;
            $goalHistory[$id]['plans'][] = $minutes;
            $goalHistory[$id]['timeline'][] = ['kind' => '계획', 'date' => (string) $row['calendar_date'], 'order' => (int) $row['start_index'], 'title' => (string) $row['title'], 'time' => $this->formatTimeRange((int) $row['start_index'], (int) $row['end_index']), 'detail' => '현재 상태: ' . ($statusLabels[(string) $row['current_status']] ?? '미정')];
        }
        foreach ($historyRows['actuals'] as $row) {
            $id = (int) $row['goal_id'];
            $timed = $row['start_index'] !== null && $row['end_index'] !== null;
            $minutes = $timed ? ((int) $row['end_index'] - (int) $row['start_index']) * 10 : 0;
            $goalHistory[$id]['actuals'][] = $minutes;
            if ($row['block_id'] !== null) $goalHistory[$id]['blockActualCount'] = ($goalHistory[$id]['blockActualCount'] ?? 0) + 1;
            $goalHistory[$id]['timeline'][] = ['kind' => '실제', 'date' => (string) $row['calendar_date'], 'order' => $timed ? (int) $row['start_index'] : 145, 'title' => (string) $row['title'], 'time' => $timed ? $this->formatTimeRange((int) $row['start_index'], (int) $row['end_index']) : '시간 미정', 'detail' => $row['block_id'] !== null ? '계획 연결: ' . (string) $row['plan_title'] : '할 일 연결 · 계획 블록 미지정'];
        }
        foreach ($historyRows['routines'] as $row) {
            $id = (int) $row['goal_id'];
            $goalHistory[$id]['routines'][(int) $row['routine_id']] = (string) $row['name'];
            if ($row['log_date'] === null) continue;
            $done = (int) $row['is_done'] === 1;
            if ($done) $goalHistory[$id]['routineDone'] = ($goalHistory[$id]['routineDone'] ?? 0) + 1;
            $goalHistory[$id]['timeline'][] = ['kind' => '루틴', 'date' => (string) $row['log_date'], 'order' => 144, 'title' => (string) $row['name'], 'time' => '', 'detail' => $done ? '완료' : '미완료'];
        }
        foreach ($goalHistory as &$history) {
            if (!isset($history['timeline'])) continue;
            usort($history['timeline'], static fn(array $a, array $b): int => strcmp($a['date'], $b['date']) ?: ($a['order'] <=> $b['order']) ?: strcmp($a['kind'], $b['kind']) ?: strcmp($a['title'], $b['title']));
        }
        unset($history);
        $planMap = [];
        foreach ($this->retrospectRepository->listGoalPlanProgress($userId) as $row) {
            $planMap[(int) $row['goal_id']] = $row;
        }

        $routineMap = [];
        foreach ($this->retrospectRepository->listGoalRoutineProgress($userId) as $row) {
            $routineMap[(int) $row['goal_id']] = $row;
        }

        $goals = [];
        foreach ($this->retrospectRepository->listGoalReviewGoals($userId) as $goal) {
            $goalId = (int) $goal['id'];
            $plan = $planMap[$goalId] ?? [];
            $routine = $routineMap[$goalId] ?? [];
            $planCount = (int) ($plan['plan_count'] ?? 0);
            $linkedPlanCount = max((int) ($goal['linked_plan_count'] ?? 0), $planCount);
            $executedPlanCount = (int) ($plan['executed_plan_count'] ?? 0);
            $routineCount = (int) ($routine['routine_count'] ?? 0);
            $doneDayCount = (int) ($routine['done_day_count'] ?? 0);

            if ($linkedPlanCount === 0 && $routineCount === 0) {
                $feedback = '목표를 실행할 계획이나 루틴을 연결해보세요.';
            } elseif ($linkedPlanCount > 0 && $planCount === 0 && $routineCount === 0) {
                $feedback = '연결된 계획을 캘린더 기준 계획으로 선택해 실행을 시작해보세요.';
            } elseif ($executedPlanCount === 0 && $doneDayCount === 0) {
                $feedback = '연결된 실행 항목은 있지만 아직 완료 기록이 없습니다.';
            } elseif ($planCount > 0 && $executedPlanCount < $planCount) {
                $feedback = '아직 실행 기록이 없는 계획을 다음 일정에 배치해보세요.';
            } else {
                $feedback = '실행 기록이 이어지고 있습니다. 다음 기간에도 유지할 행동을 확인해보세요.';
            }

            $goalType = (string) $goal['goal_type'];
            $goalTypeLabels = [
                'bucket' => '버킷',
                'yearly' => '연간',
                'half_year' => '반기',
                'quarterly' => '분기',
                'monthly' => '월간',
            ];
            $goalStatus = (string) $goal['status'];
            $goalStatusLabels = [
                'active' => '진행 중',
                'completed' => '완료',
                'paused' => '보류',
                'archived' => '보관',
            ];
            $goals[] = [
                'id' => $goalId,
                'type' => $goalTypeLabels[$goalType] ?? $goalType,
                'title' => (string) $goal['title'],
                'status' => $goalStatus,
                'statusLabel' => $goalStatusLabels[$goalStatus] ?? $goalStatus,
                'periodStartDate' => $goal['period_start_date'] === null ? null : (string) $goal['period_start_date'],
                'periodEndDate' => $goal['period_end_date'] === null ? null : (string) $goal['period_end_date'],
                'planCount' => $planCount,
                'linkedPlanCount' => $linkedPlanCount,
                'executedPlanCount' => $executedPlanCount,
                'planExecutionRate' => $this->percentage($executedPlanCount, $planCount),
                'actualEventCount' => (int) ($plan['actual_event_count'] ?? 0),
                'routineCount' => $routineCount,
                'routineDoneDayCount' => $doneDayCount,
                'feedback' => $feedback,
                'history' => $goalHistory[$goalId]['timeline'] ?? [],
                'historyPlanCount' => count($goalHistory[$goalId]['plans'] ?? []),
                'historyPlanMinutes' => array_sum($goalHistory[$goalId]['plans'] ?? []),
                'historyActualCount' => count($goalHistory[$goalId]['actuals'] ?? []),
                'historyBlockActualCount' => (int) ($goalHistory[$goalId]['blockActualCount'] ?? 0),
                'historyActualMinutes' => array_sum($goalHistory[$goalId]['actuals'] ?? []),
                'historyRoutineCount' => count($goalHistory[$goalId]['routines'] ?? []),
                'historyRoutineDone' => (int) ($goalHistory[$goalId]['routineDone'] ?? 0),
                'historyRoutineNames' => array_values($goalHistory[$goalId]['routines'] ?? []),
            ];
        }

        return ['goals' => $goals];
    }

    /** @return array<string, mixed>|null */
    public function getPublishedPreview(int $userId, string $date): ?array
    {
        $date = $this->normalizeDate($date);
        $report = $this->retrospectRepository->findReport($userId, $date);
        if ($report === null || (string) $report['status'] !== 'submitted') {
            return null;
        }

        return [
            'date' => $date,
            'dateTitle' => $this->formatDateTitle($date),
            'dateSubTitle' => $this->formatDateSubTitle($date),
            'planAchievementRate' => (int) $report['plan_achievement_rate'],
            'routineAchievementRate' => (int) $report['routine_achievement_rate'],
            'linkedActualTimeLabel' => $this->formatMinutes((int) $report['linked_actual_minutes']),
            'texts' => $this->textsFromReport($report),
            'submittedAt' => (string) ($report['submitted_at'] ?? ''),
        ];
    }

    /** @return array<string, mixed>|null */
    public function getLatestPublishedPreview(int $userId, ?string $maxDate = null): ?array
    {
        $date = $maxDate === null ? null : $this->normalizeDate($maxDate);
        $report = $this->retrospectRepository->findLatestSubmittedReport($userId, $date);
        if ($report === null) {
            return null;
        }

        return [
            'date' => (string) $report['report_date'],
            'dateTitle' => $this->formatDateTitle((string) $report['report_date']),
            'dateSubTitle' => $this->formatDateSubTitle((string) $report['report_date']),
            'planAchievementRate' => (int) $report['plan_achievement_rate'],
            'routineAchievementRate' => (int) $report['routine_achievement_rate'],
            'linkedActualTimeLabel' => $this->formatMinutes((int) $report['linked_actual_minutes']),
            'texts' => $this->textsFromReport($report),
            'submittedAt' => (string) ($report['submitted_at'] ?? ''),
        ];
    }

    /** @return array{ok: bool, errors: array<string, string>, data: array<string, string>} */
    public function validateTextInput(array $input): array
    {
        $data = [
            'today_review' => trim((string) ($input['today_review'] ?? '')),
            'today_thoughts' => trim((string) ($input['today_thoughts'] ?? '')),
            'tomorrow_plan' => trim((string) ($input['tomorrow_plan'] ?? '')),
        ];
        $errors = [];

        foreach ($data as $field => $value) {
            if (mb_strlen($value) > 2000) {
                $errors[$field] = '각 회고 입력은 2000자 이내로 입력해주세요.';
            }
        }

        return [
            'ok' => $errors === [],
            'errors' => $errors,
            'data' => $data,
        ];
    }

    /** @param array{today_review: string, today_thoughts: string, tomorrow_plan: string} $texts */
    public function saveDraft(int $userId, string $date, array $texts): bool
    {
        $date = $this->normalizeDate($date);
        if (!$this->isEditableDate($date)) {
            return false;
        }

        $this->retrospectRepository->saveDraft($userId, $date, $texts);

        return true;
    }

    /** @param array{today_review: string, today_thoughts: string, tomorrow_plan: string} $texts */
    public function publish(int $userId, string $date, array $texts): bool
    {
        $date = $this->normalizeDate($date);
        if (!$this->isEditableDate($date)) {
            return false;
        }

        $snapshot = $this->buildLiveSnapshot($userId, $date, 'time');
        foreach ($snapshot['routineItems'] as &$routineItem) {
            $routineItem['completedDates'] = $this->retrospectRepository->routineCompletionDates($userId, (int) $routineItem['id'], $date);
        }
        unset($routineItem);
        $memoItems = $this->memoRepository->listForDate($userId, $date);
        $milestoneItems = $this->buildMilestoneItems($userId, $date);

        return $this->retrospectRepository->publishReport(
            $userId,
            $date,
            $snapshot['summary'],
            $snapshot['planItems'],
            $snapshot['actualItems'],
            $snapshot['routineItems'],
            $memoItems,
            $milestoneItems,
            $texts
        );
    }

    public function republish(int $userId, string $date): bool
    {
        $date = $this->normalizeDate($date);
        if (!$this->isEditableDate($date)) {
            return false;
        }

        $report = $this->retrospectRepository->findReport($userId, $date);
        if ($report === null || (string) $report['status'] !== 'submitted') {
            return false;
        }

        return $this->publish($userId, $date, $this->textsFromReport($report));
    }

    public function normalizeDate(?string $date): string
    {
        if (is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if ($parsed instanceof DateTimeImmutable && $parsed->format('Y-m-d') === $date) {
                return $date;
            }
        }

        return date('Y-m-d');
    }

    private function normalizeSort(?string $sort): string
    {
        return in_array($sort, ['time', 'tag'], true) ? $sort : 'importance';
    }

    /** @return array<string, mixed> */
    private function emptySnapshot(): array
    {
        return [
            'summary' => [
                'planTotalCount' => 0,
                'planLinkedCount' => 0,
                'planUnlinkedCount' => 0,
                'planAchievementRate' => 0,
                'routineTotalCount' => 0,
                'routineDoneCount' => 0,
                'routineAchievementRate' => 0,
                'linkedActualMinutes' => 0,
                'linkedActualCount' => 0,
                'linkedActualTimeLabel' => '0분',
                'plannedMinutes' => 0,
                'actualMinutes' => 0,
                'unplannedActualMinutes' => 0,
            ],
            'planItems' => [],
            'actualItems' => [],
            'routineItems' => [],
            'activityComparisons' => [],
            'unplannedActualItems' => [],
        ];
    }

    /** @return array<string, mixed> */
    private function buildLiveSnapshot(int $userId, string $date, string $sort): array
    {
        $planBlocks = $this->formatPlanItems($this->retrospectRepository->listPlanBlocksForDay($userId, $date));
        $actualItems = $this->formatActualItems($this->retrospectRepository->listActualEventsForDay($userId, $date, $sort));
        $routineItems = $this->formatRoutineItems($this->retrospectRepository->listRoutinesForDate($userId, $date));
        $comparison = $this->buildPlanActualComparison($planBlocks, $actualItems);
        foreach ($planBlocks as &$item) {
            $item['is_linked'] = isset($comparison['linkedPlanBlockIds'][(int) $item['plan_block_id']]);
        }
        unset($item);

        $planTotal = count($planBlocks);
        $planLinked = 0;
        $planCompleted = 0;
        $activePlanTotal = 0;
        foreach ($planBlocks as $item) {
            if (!empty($item['is_linked'])) $planLinked++;
            if (($item['manualStatus'] ?? 'pending') === 'cancelled') continue;
            $activePlanTotal++;
            if (($item['manualStatus'] ?? 'pending') === 'completed') $planCompleted++;
        }

        $routineDone = 0;
        foreach ($routineItems as $item) {
            if ($item['state'] === 'O') {
                $routineDone++;
            }
        }

        return [
            'summary' => [
                'planTotalCount' => $planTotal,
                'planLinkedCount' => $planLinked,
                'planUnlinkedCount' => max(0, $planTotal - $planLinked),
                'planAchievementRate' => $this->percentage($planCompleted, $activePlanTotal),
                'planAchievementLabel' => $this->planAchievementLabel($planTotal, $this->percentage($planCompleted, $activePlanTotal), $comparison['hasAmbiguousLinks']),
                'routineTotalCount' => count($routineItems),
                'routineDoneCount' => $routineDone,
                'routineAchievementRate' => $this->percentage($routineDone, count($routineItems)),
                'linkedActualMinutes' => $comparison['linkedActualMinutes'],
                'linkedActualCount' => $comparison['linkedActualCount'],
                'linkedActualTimeLabel' => $this->formatMinutes($comparison['linkedActualMinutes']),
                'plannedMinutes' => $comparison['plannedMinutes'],
                'actualMinutes' => $comparison['actualMinutes'],
                'unplannedActualMinutes' => $comparison['unplannedActualMinutes'],
            ],
            'planItems' => $planBlocks,
            'actualItems' => $actualItems,
            'routineItems' => $routineItems,
            'activityComparisons' => $comparison['activities'],
            'unplannedActualItems' => $comparison['unplannedActuals'],
        ];
    }

    /** @param array<string, mixed> $report */
    private function buildSnapshotFromReport(int $userId, array $report, string $sort): array
    {
        $reportId = (int) $report['id'];
        $summary = [
            'planTotalCount' => (int) $report['plan_total_count'],
            'planLinkedCount' => (int) $report['plan_linked_count'],
            'planUnlinkedCount' => (int) $report['plan_unlinked_count'],
            'planAchievementRate' => (int) $report['plan_achievement_rate'],
            'routineTotalCount' => (int) $report['routine_total_count'],
            'routineDoneCount' => (int) $report['routine_done_count'],
            'routineAchievementRate' => (int) $report['routine_achievement_rate'],
            'linkedActualMinutes' => (int) $report['linked_actual_minutes'],
            'linkedActualCount' => (int) $report['linked_actual_count'],
            'linkedActualTimeLabel' => $this->formatMinutes((int) $report['linked_actual_minutes']),
            'plannedMinutes' => 0,
            'actualMinutes' => 0,
            'unplannedActualMinutes' => 0,
        ];

        $plans = $this->formatSnapshotPlanItems($this->retrospectRepository->listPlanItems($reportId, $userId));
        $actuals = $this->formatSnapshotActualItems($this->retrospectRepository->listActualItems($reportId, $userId, $sort));
        $comparison = $this->buildPlanActualComparison($plans, $actuals);
        $summary['planAchievementLabel'] = $this->planAchievementLabel($summary['planTotalCount'], $summary['planAchievementRate'], $comparison['hasAmbiguousLinks']);
        $summary['plannedMinutes'] = $comparison['plannedMinutes'];
        $summary['actualMinutes'] = $comparison['actualMinutes'];
        $summary['unplannedActualMinutes'] = $comparison['unplannedActualMinutes'];
        $summary['plannedTimeLabel'] = $this->formatMinutes($comparison['plannedMinutes']);
        $summary['actualTimeLabel'] = $this->formatMinutes($comparison['actualMinutes']);
        $summary['unplannedActualTimeLabel'] = $this->formatMinutes($comparison['unplannedActualMinutes']);
        $summary['linkedActualMinutes'] = $comparison['linkedActualMinutes'];
        $summary['linkedActualCount'] = $comparison['linkedActualCount'];
        $summary['linkedActualTimeLabel'] = $this->formatMinutes($comparison['linkedActualMinutes']);

        return [
            'summary' => $summary,
            'planItems' => $plans,
            'actualItems' => $actuals,
            'routineItems' => $this->formatSnapshotRoutineItems($this->retrospectRepository->listRoutineItems($reportId, $userId)),
            'activityComparisons' => $comparison['activities'],
            'unplannedActualItems' => $comparison['unplannedActuals'],
        ];
    }

    /** @param array<int, array<string, mixed>> $items */
    private function formatPlanItems(array $items): array
    {
        return array_map(function (array $item): array {
            $isTimed = $item['start_index'] !== null && $item['end_index'] !== null;
            return [
                'plan_group_id' => (int) $item['plan_group_id'],
                'plan_block_id' => (int) $item['plan_block_id'],
                'plan_template_id' => (int) $item['plan_template_id'],
                'title' => (string) $item['title'],
                'start_index' => $isTimed ? (int) $item['start_index'] : null,
                'end_index' => $isTimed ? (int) $item['end_index'] : null,
                'importance' => $this->normalizeImportance((string) ($item['importance'] ?? 'D')),
                'manualStatus' => (string) ($item['manual_status'] ?? 'pending'),
                'isRoutine' => !empty($item['is_routine']),
                'goalTitle' => (string) ($item['goal_title'] ?? ''),
                'is_linked' => false,
                'sort_order' => (int) $item['sort_order'],
                'timeRange' => $isTimed
                    ? $this->formatTimeRange((int) $item['start_index'], (int) $item['end_index'])
                    : '시간 미정',
            ];
        }, $items);
    }

    /** @param array<int, array<string, mixed>> $items */
    private function formatActualItems(array $items): array
    {
        return array_map(function (array $item): array {
            $start = (int) $item['start_index'];
            $end = (int) $item['end_index'];
            $tagColor = $this->normalizeHexColor((string) ($item['tag_color'] ?? ''));

            return [
                'id' => (int) $item['id'],
                'calendar_day_id' => (int) $item['calendar_day_id'],
                'title' => (string) $item['title'],
                'memo' => (string) ($item['memo'] ?? ''),
                'start_index' => $start,
                'end_index' => $end,
                'plan_template_id' => $item['plan_template_id'] === null ? null : (int) $item['plan_template_id'],
                'dailyPlanBlockId' => $item['daily_plan_block_id'] === null ? null : (int) $item['daily_plan_block_id'],
                'plan_importance' => $item['plan_importance'] === null ? null : $this->normalizeImportance((string) $item['plan_importance']),
                'tag_name' => (string) ($item['tag_name'] ?? '태그 없음'),
                'tagPresent' => $item['tag_name'] !== null,
                'tag_color' => $tagColor,
                'tag_text_color' => $this->contrastTextColor($tagColor),
                'is_linked' => $item['plan_template_id'] !== null,
                'durationMinutes' => ($end - $start) * 10,
                'durationLabel' => $this->formatMinutes(($end - $start) * 10),
                'timeRange' => $this->formatTimeRange($start, $end),
                'sort_order' => (int) ($item['tag_sort_order'] ?? 999),
                'energy_group_name' => (string) ($item['energy_group_name'] ?? ''),
                'energy_effect_type' => (string) ($item['energy_effect_type'] ?? ''),
                'energy_value' => $item['energy_value'] === null ? null : (int) $item['energy_value'],
            ];
        }, $items);
    }

    /** @param array<int, array<string, mixed>> $items */
    private function formatRoutineItems(array $items): array
    {
        $formatted = [];
        foreach ($items as $index => $item) {
            $state = $item['state'] === null ? 'blank' : ((int) $item['state'] === 1 ? 'O' : 'X');
            $formatted[] = [
                'id' => (int) $item['id'],
                'name' => (string) $item['name'],
                'goalTitle' => (string) ($item['goal_title'] ?? ''),
                'startDate' => (string) ($item['start_date'] ?? ''),
                'durationDays' => (int) ($item['duration_days'] ?? 0),
                'endedAt' => $item['ended_at'] === null ? null : (string) $item['ended_at'],
                'state' => $state,
                'stateLabel' => $this->routineStateLabel($state),
                'sort_order' => $index + 1,
            ];
        }

        return $formatted;
    }

    /** @param array<int, array<string, mixed>> $items */
    private function formatSnapshotPlanItems(array $items): array
    {
        return array_map(function (array $item): array {
            $isTimed = $item['start_index'] !== null && $item['end_index'] !== null;
            return [
                'plan_template_id' => (int) ($item['plan_template_id'] ?? 0),
                'plan_block_id' => $item['plan_block_id'] === null ? 0 : (int) $item['plan_block_id'],
                'title' => (string) $item['title_snapshot'],
                'start_index' => $isTimed ? (int) $item['start_index'] : null,
                'end_index' => $isTimed ? (int) $item['end_index'] : null,
                'importance' => $this->normalizeImportance((string) ($item['importance_snapshot'] ?? 'D')),
                'goalTitle' => (string) ($item['goal_title_snapshot'] ?? ''),
                'is_linked' => (int) $item['is_linked'] === 1,
                'isRoutine' => !empty($item['is_routine_snapshot']),
                'timeRange' => $isTimed
                    ? $this->formatTimeRange((int) $item['start_index'], (int) $item['end_index'])
                    : '시간 미정',
            ];
        }, $items);
    }

    /** @param array<int, array<string, mixed>> $items */
    private function formatSnapshotActualItems(array $items): array
    {
        return array_map(function (array $item): array {
            $start = (int) $item['start_index'];
            $end = (int) $item['end_index'];
            $importance = $item['plan_importance_snapshot'] === null
                ? null
                : $this->normalizeImportance((string) $item['plan_importance_snapshot']);
            $tagColor = $this->normalizeHexColor((string) ($item['tag_color_snapshot'] ?? ''));

            return [
                'sourceEventId' => $item['calendar_event_id'] === null ? null : (int) $item['calendar_event_id'],
                'title' => (string) $item['title_snapshot'],
                'memo' => (string) ($item['memo_snapshot'] ?? ''),
                'start_index' => $start,
                'end_index' => $end,
                'tag_name' => (string) ($item['tag_name_snapshot'] ?? '태그 없음'),
                // Older snapshots represented an untagged event with this label and fallback color.
                'tagPresent' => $item['tag_name_snapshot'] !== null && $item['tag_name_snapshot'] !== ''
                    && ($item['tag_name_snapshot'] !== '태그 없음' || strtoupper((string) ($item['tag_color_snapshot'] ?? '')) !== '#8EA4A2'),
                'tag_color' => $tagColor,
                'tag_text_color' => $this->contrastTextColor($tagColor),
                'plan_importance' => $importance,
                'plan_template_id' => $item['plan_template_id_snapshot'] === null ? null : (int) $item['plan_template_id_snapshot'],
                'dailyPlanBlockId' => $item['daily_plan_block_id_snapshot'] === null ? null : (int) $item['daily_plan_block_id_snapshot'],
                'is_linked' => (int) $item['is_linked'] === 1,
                'durationMinutes' => ($end - $start) * 10,
                'durationLabel' => $this->formatMinutes(($end - $start) * 10),
                'timeRange' => $this->formatTimeRange($start, $end),
                'energy_group_name' => (string) ($item['energy_group_name_snapshot'] ?? ''),
                'energy_effect_type' => (string) ($item['energy_effect_type_snapshot'] ?? ''),
                'energy_value' => $item['energy_value_snapshot'] === null ? null : (int) $item['energy_value_snapshot'],
            ];
        }, $items);
    }

    /** @param array<int, array<string, mixed>> $items */
    private function formatSnapshotRoutineItems(array $items): array
    {
        return array_map(function (array $item): array {
            $state = (string) $item['state_snapshot'];
            $completedSnapshot = isset($item['completed_dates_snapshot']) ? json_decode((string) $item['completed_dates_snapshot'], true) : null;
            $versionedSnapshot = is_array($completedSnapshot) && ($completedSnapshot['version'] ?? null) === 2;

            return [
                'id' => (int) $item['routine_id'],
                'name' => (string) $item['routine_name_snapshot'],
                'goalTitle' => (string) ($item['goal_title_snapshot'] ?? ''),
                'startDate' => '',
                'durationDays' => 0,
                'endedAt' => null,
                'state' => $state,
                'completedDates' => $versionedSnapshot ? ($completedSnapshot['dates'] ?? null) : $completedSnapshot,
                'completedDatesStart' => $versionedSnapshot ? ($completedSnapshot['startDate'] ?? null) : null,
                'stateLabel' => $this->routineStateLabel($state),
            ];
        }, $items);
    }

    /** @param array<int, array<string, mixed>> $items
     *  @return array<int, array<string, mixed>>
     */
    private function withRoutineDetails(int $userId, array $items, string $date): array
    {
        foreach ($items as &$item) {
            $detail = $this->retrospectRepository->findRoutineDetail($userId, (int) $item['id']);
            if ($detail !== null) {
                if ((string) ($item['goalTitle'] ?? '') === '') {
                    $item['goalTitle'] = (string) ($detail['goal_title'] ?? '');
                }
                $item['startDate'] = (string) $detail['start_date'];
                $item['durationDays'] = (int) $detail['duration_days'];
                $item['endedAt'] = $detail['ended_at'] === null ? null : (string) $detail['ended_at'];
            }

            $startDate = (string) ($item['startDate'] ?? '');
            $durationDays = (int) ($item['durationDays'] ?? 0);
            if ($startDate === '' || $durationDays < 1) {
                $item['periodGroups'] = [];
                $item['streakCount'] = 0;
                continue;
            }

            $plannedEnd = (new DateTimeImmutable($startDate))->modify('+' . ($durationDays - 1) . ' days')->format('Y-m-d');
            $endDate = !empty($item['endedAt']) && (string) $item['endedAt'] < $plannedEnd
                ? (string) $item['endedAt']
                : $plannedEnd;
            $states = $this->retrospectRepository->listRoutineLogStates($userId, (int) $item['id'], $startDate, $endDate);
            $groups = [];
            for ($cursor = new DateTimeImmutable($startDate); $cursor <= new DateTimeImmutable($endDate); $cursor = $cursor->modify('+1 day')) {
                $key = $cursor->format('Y-m');
                if (!isset($groups[$key])) {
                    $groups[$key] = [
                        'label' => $cursor->format('Y년 n월'),
                        'leadingBlankCount' => (int) $cursor->modify('first day of this month')->format('N') - 1,
                        'cells' => [],
                    ];
                }
                $cellDate = $cursor->format('Y-m-d');
                $state = $states[$cellDate] ?? null;
                $groups[$key]['cells'][] = [
                    'date' => $cellDate,
                    'day' => $cursor->format('j'),
                    'state' => $state === 1 ? 'O' : ($state === 0 ? 'X' : ''),
                ];
            }

            $streak = 0;
            if ($date >= $startDate && $date <= $endDate) {
                for ($cursor = new DateTimeImmutable($date); $cursor >= new DateTimeImmutable($startDate); $cursor = $cursor->modify('-1 day')) {
                    if (($states[$cursor->format('Y-m-d')] ?? null) !== 1) {
                        break;
                    }
                    $streak++;
                }
            }

            $item['endDate'] = $endDate;
            $item['periodGroups'] = array_values($groups);
            $item['streakCount'] = $streak;
        }
        unset($item);

        return $items;
    }

    /**
     * Groups by the copied daily-plan-item id, while preferring an exact
     * daily-plan-block id when an Actual was copied from a specific block.
     * Each Actual enters this pass once, even when both legacy and block links exist.
     *
     * @param array<int, array<string, mixed>> $plans
     * @param array<int, array<string, mixed>> $actuals
     * @return array<string, mixed>
     */
    private function buildPlanActualComparison(array $plans, array $actuals): array
    {
        $resolvedLinks = $this->resolvePlanBlockLinks($plans, $actuals);
        $activities = [];
        $planByBlock = [];
        foreach ($plans as $plan) {
            $activityId = (int) ($plan['plan_template_id'] ?? 0);
            if ($activityId <= 0) continue;
            if (!isset($activities[$activityId])) {
                $activities[$activityId] = [
                    'activityId' => $activityId,
                    'title' => (string) $plan['title'],
                    'plannedMinutes' => 0,
                    'actualMinutes' => 0,
                    'differenceMinutes' => 0,
                    'plans' => [],
                    'actuals' => [],
                ];
            }
            $duration = $plan['start_index'] === null || $plan['end_index'] === null
                ? 0 : ((int) $plan['end_index'] - (int) $plan['start_index']) * 10;
            $plan['durationMinutes'] = $duration;
            $activities[$activityId]['plannedMinutes'] += $duration;
            $activities[$activityId]['plans'][] = $plan;
            $blockId = (int) ($plan['plan_block_id'] ?? 0);
            if ($blockId > 0) $planByBlock[$blockId] = $activityId;
        }

        $unplannedActuals = [];
        $linkedActualMinutes = 0;
        $linkedActualCount = 0;
        foreach ($actuals as $actual) {
            $activityId = null;
            $blockId = (int) ($actual['dailyPlanBlockId'] ?? 0);
            if ($blockId > 0 && isset($planByBlock[$blockId])) {
                $activityId = $planByBlock[$blockId];
            } else {
                $legacyItemId = (int) ($actual['plan_template_id'] ?? 0);
                if ($legacyItemId > 0 && isset($activities[$legacyItemId])) $activityId = $legacyItemId;
            }
            if ($activityId === null) {
                $unplannedActuals[] = $actual;
                continue;
            }
            $activities[$activityId]['actualMinutes'] += (int) $actual['durationMinutes'];
            $activities[$activityId]['actuals'][] = $actual;
            $linkedActualMinutes += (int) $actual['durationMinutes'];
            $linkedActualCount++;
        }

        $linkedPlanBlockIds = [];
        foreach ($activities as &$activity) {
            $activity['differenceMinutes'] = $activity['actualMinutes'] - $activity['plannedMinutes'];
            foreach ($activity['plans'] as &$plan) {
                $plan['hasActual'] = false;
                $plan['hasAmbiguousActual'] = false;
                $blockId = (int) ($plan['plan_block_id'] ?? 0);
                if (!empty($resolvedLinks['byBlock'][$blockId])) {
                    $plan['hasActual'] = true;
                    $linkedPlanBlockIds[$blockId] = true;
                }
                foreach ($resolvedLinks['ambiguous'] as $actual) {
                    if ((int) ($actual['plan_template_id'] ?? 0) === $activity['activityId']) {
                        $plan['hasAmbiguousActual'] = true;
                        break;
                    }
                }
            }
            unset($plan);
        }
        unset($activity);

        return [
            'activities' => array_values($activities),
            'unplannedActuals' => $unplannedActuals,
            'plannedMinutes' => array_sum(array_column($activities, 'plannedMinutes')),
            'actualMinutes' => array_sum(array_map(static fn(array $actual): int => (int) $actual['durationMinutes'], $actuals)),
            'linkedActualMinutes' => $linkedActualMinutes,
            'linkedActualCount' => $linkedActualCount,
            'unplannedActualMinutes' => array_sum(array_map(static fn(array $actual): int => (int) $actual['durationMinutes'], $unplannedActuals)),
            'linkedPlanBlockIds' => $linkedPlanBlockIds,
            'hasAmbiguousLinks' => $resolvedLinks['ambiguous'] !== [],
        ];
    }

    /** Resolve exact block links first; item-only links are attributable only when one block exists. */
    private function resolvePlanBlockLinks(array $plans, array $actuals): array
    {
        $blocks = [];
        $byItem = [];
        foreach ($plans as $plan) {
            $blockId = (int) ($plan['plan_block_id'] ?? 0);
            $itemId = (int) ($plan['plan_template_id'] ?? 0);
            if ($blockId <= 0) continue;
            $blocks[$blockId] = true;
            if ($itemId > 0) $byItem[$itemId][$blockId] = true;
        }
        $byBlock = [];
        $ambiguous = [];
        $unplanned = [];
        foreach ($actuals as $actual) {
            $blockId = (int) ($actual['dailyPlanBlockId'] ?? 0);
            $itemId = (int) ($actual['plan_template_id'] ?? 0);
            if ($blockId > 0 && isset($blocks[$blockId])) {
                $byBlock[$blockId][] = $actual;
            } elseif ($blockId === 0 && $itemId > 0 && count($byItem[$itemId] ?? []) === 1) {
                $onlyBlock = (int) array_key_first($byItem[$itemId]);
                $byBlock[$onlyBlock][] = $actual;
            } elseif ($itemId > 0 && !empty($byItem[$itemId])) {
                $ambiguous[] = $actual;
            } else {
                $unplanned[] = $actual;
            }
        }
        return ['byBlock' => $byBlock, 'ambiguous' => $ambiguous, 'unplanned' => $unplanned];
    }

    private function planAchievementLabel(int $planTotal, int $rate, bool $ambiguous): string
    {
        return $planTotal === 0 ? '계획 없음' : ($ambiguous ? '블록 미확인' : $rate . '%');
    }

    /** @param array<int, array<string, mixed>> $plans
     *  @param array<int, array<string, mixed>> $actuals
     *  @return array<int, array<string, mixed>>
     */
    private function buildScheduleItems(array $plans, array $actuals, string $sort): array
    {
        $resolvedLinks = $this->resolvePlanBlockLinks($plans, $actuals);
        $actualByPlan = $resolvedLinks['byBlock'];
        $unplanned = array_merge($resolvedLinks['unplanned'], array_map(static function (array $actual): array { $actual['linkAmbiguous'] = true; return $actual; }, $resolvedLinks['ambiguous']));
        foreach ($actualByPlan as &$entries) {
            usort($entries, static fn(array $left, array $right): int => [(int) $left['start_index'], (int) $left['end_index']] <=> [(int) $right['start_index'], (int) $right['end_index']]);
        }
        unset($entries);

        $rows = [];
        foreach ($plans as $plan) {
            $planId = (int) (($plan['plan_block_id'] ?? 0) ?: ($plan['plan_template_id'] ?? 0));
            $linkedActuals = $actualByPlan[$planId] ?? [];
            $actual = $linkedActuals[0] ?? null;
            $planStart = $plan['start_index'] ?? null;
            $planEnd = $plan['end_index'] ?? null;
            $actualStart = is_array($actual) ? (int) $actual['start_index'] : null;
            $actualEnd = is_array($actual) ? (int) $actual['end_index'] : null;
            $planDuration = $planStart === null || $planEnd === null ? null : ((int) $planEnd - (int) $planStart) * 10;
            $actualDuration = $actualStart === null || $actualEnd === null ? null : ($actualEnd - $actualStart) * 10;
            $linkedActualMinutes = array_sum(array_map(static fn(array $entry): int => (int) ($entry['durationMinutes'] ?? 0), $linkedActuals));
            $hasDifference = $actual !== null && ($planStart === null || $planEnd === null
                || (int) $planStart !== $actualStart || (int) $planEnd !== $actualEnd);

            $rows[] = [
                'kind' => 'plan',
                'isRoutine' => !empty($plan['isRoutine']),
                'title' => (string) $plan['title'],
                'importance' => (string) $plan['importance'],
                'goalTitle' => (string) ($plan['goalTitle'] ?? ''),
                'planTimeRange' => (string) $plan['timeRange'],
                'planDurationMinutes' => $planDuration,
                'planDurationLabel' => $planDuration === null ? null : $this->formatMinutes($planDuration),
                'actualTitle' => $actual === null ? '' : (string) $actual['title'],
                'actualTimeRange' => $actual === null ? '' : (string) $actual['timeRange'],
                'actualMemo' => $actual === null ? '' : (string) ($actual['memo'] ?? ''),
                'tagName' => $actual === null ? '' : (string) ($actual['tag_name'] ?? ''),
                'tagColor' => $actual === null ? '' : (string) ($actual['tag_color'] ?? ''),
                'energyGroupName' => $actual === null ? '' : (string) ($actual['energy_group_name'] ?? ''),
                'energyEffectType' => $actual === null ? '' : (string) ($actual['energy_effect_type'] ?? ''),
                'energyValue' => $actual === null ? null : $actual['energy_value'],
                'isLinked' => $actual !== null,
                'linkedActualCount' => count($linkedActuals),
                'linkedActualMinutes' => $linkedActualMinutes,
                'linkedActualTimeLabel' => $this->formatMinutes($linkedActualMinutes),
                'linkedActuals' => array_map(fn(array $entry): array => [
                    'title' => (string) $entry['title'],
                    'timeRange' => (string) $entry['timeRange'],
                    'memo' => (string) ($entry['memo'] ?? ''),
                    'tagName' => (string) ($entry['tag_name'] ?? ''),
                    'tagPresent' => (bool) ($entry['tagPresent'] ?? false),
                    'durationMinutes' => (int) ($entry['durationMinutes'] ?? 0),
                    'durationLabel' => $this->formatMinutes((int) ($entry['durationMinutes'] ?? 0)),
                    'tagColor' => (string) ($entry['tag_color'] ?? ''),
                    'energyEffectType' => (string) ($entry['energy_effect_type'] ?? ''),
                    'energyValue' => $entry['energy_value'],
                ], $linkedActuals),
                'hasDifference' => $hasDifference,
                'isLongDuration' => $planDuration !== null && $planDuration >= 60,
                'durationDifferenceLabel' => $actual === null || $planDuration === null
                    ? ''
                    : $this->formatDurationDifference($actualDuration - $planDuration),
                'startDifferenceLabel' => $actual === null || $planStart === null
                    ? ''
                    : $this->formatDurationDifference(($actualStart - (int) $planStart) * 10),
                'endDifferenceLabel' => $actual === null || $planEnd === null
                    ? ''
                    : $this->formatPointDifference(($actualEnd - (int) $planEnd) * 10),
                'sortTime' => $actualStart ?? ($planStart === null ? 1000 : (int) $planStart),
            ];
        }

        foreach ($unplanned as $actual) {
            $rows[] = [
                'kind' => 'actual',
                'linkAmbiguous' => !empty($actual['linkAmbiguous']),
                'title' => (string) $actual['title'],
                'importance' => '',
                'goalTitle' => '',
                'planTimeRange' => '',
                'actualTitle' => (string) $actual['title'],
                'actualTimeRange' => (string) $actual['timeRange'],
                'actualDurationLabel' => $this->formatMinutes((int) $actual['durationMinutes']),
                'actualMemo' => (string) ($actual['memo'] ?? ''),
                'tagName' => (string) ($actual['tag_name'] ?? ''),
                'tagPresent' => (bool) ($actual['tagPresent'] ?? false),
                'tagColor' => (string) ($actual['tag_color'] ?? ''),
                'energyGroupName' => (string) ($actual['energy_group_name'] ?? ''),
                'energyEffectType' => (string) ($actual['energy_effect_type'] ?? ''),
                'energyValue' => $actual['energy_value'],
                'isLinked' => false,
                'linkedActualCount' => 0,
                'hasDifference' => false,
                'isLongDuration' => false,
                'durationDifferenceLabel' => '',
                'startDifferenceLabel' => '',
                'endDifferenceLabel' => '',
                'sortTime' => (int) $actual['start_index'],
            ];
        }

        if ($sort === 'tag') {
            foreach ($rows as &$row) {
                $names = $row['kind'] === 'plan'
                    ? array_values(array_unique(array_filter(array_map(static fn(array $actual): string => !empty($actual['tagPresent']) ? trim((string) ($actual['tagName'] ?? '')) : '', $row['linkedActuals']), static fn(string $name): bool => $name !== '')))
                    : (!empty($row['tagPresent']) ? [trim((string) $row['tagName'])] : []);
                $row['tagGroupKind'] = count($names) > 1 ? 'multiple' : (count($names) === 1 ? 'tag' : 'none');
                $row['tagGroupLabel'] = count($names) > 1 ? '여러 태그' : ($names[0] ?? '태그 없음');
            }
            unset($row);
        }
        usort($rows, static function (array $left, array $right) use ($sort): int {
            if ($sort === 'time') {
                return [$left['sortTime'], $left['kind'] === 'actual' ? 1 : 0]
                    <=> [$right['sortTime'], $right['kind'] === 'actual' ? 1 : 0];
            }
            if ($sort === 'tag') {
                $rank = ['tag' => 0, 'multiple' => 1, 'none' => 2];
                return [$rank[$left['tagGroupKind']], $left['tagGroupLabel'], $left['sortTime'], $left['title']]
                    <=> [$rank[$right['tagGroupKind']], $right['tagGroupLabel'], $right['sortTime'], $right['title']];
            }
            $leftRank = $left['kind'] === 'plan' ? ord((string) $left['importance']) - ord('A') : 10;
            $rightRank = $right['kind'] === 'plan' ? ord((string) $right['importance']) - ord('A') : 10;
            return [$leftRank, $left['sortTime']] <=> [$rightRank, $right['sortTime']];
        });

        return $rows;
    }

    /** @param array<int, array<string, mixed>> $items */
    private function formatMemoItems(array $items): array
    {
        return array_map(function (array $item): array {
            $timeLabel = $this->formatMemoTime((string) $item['created_at']);

            return [
                'content' => (string) $item['content'],
                'createdAt' => (string) $item['created_at'],
                'timeLabel' => $timeLabel,
                'sortMinute' => $this->timeLabelToMinutes($timeLabel),
                'source' => 'standalone',
                'sourceLabel' => '메모',
                'scheduleTitle' => '',
            ];
        }, $items);
    }

    /** @param array<int, array<string, mixed>> $items */
    private function formatSnapshotMemoItems(array $items): array
    {
        return array_map(function (array $item): array {
            $timeLabel = $this->formatMemoTime((string) $item['created_at_snapshot']);

            return [
                'content' => (string) $item['content_snapshot'],
                'createdAt' => (string) $item['created_at_snapshot'],
                'timeLabel' => $timeLabel,
                'sortMinute' => $this->timeLabelToMinutes($timeLabel),
                'source' => 'standalone',
                'sourceLabel' => '메모',
                'scheduleTitle' => '',
            ];
        }, $items);
    }

    /**
     * Calendar event memos keep their event lifecycle, while Retrospect presents them
     * beside standalone notes as one chronological reading surface.
     *
     * @param array<int, array<string, mixed>> $standaloneItems
     * @param array<int, array<string, mixed>> $actualItems
     * @return array<int, array<string, mixed>>
     */
    private function combineMemoItems(array $standaloneItems, array $actualItems): array
    {
        $items = $standaloneItems;
        foreach ($actualItems as $actual) {
            $content = (string) ($actual['memo'] ?? '');
            if (trim($content) === '') {
                continue;
            }

            $startIndex = (int) ($actual['start_index'] ?? 0);
            $items[] = [
                'content' => $content,
                'createdAt' => '',
                'timeLabel' => $this->indexToTime($startIndex),
                'sortMinute' => $startIndex * 10,
                'source' => 'schedule',
                'sourceLabel' => '일정 메모',
                'scheduleTitle' => (string) ($actual['title'] ?? ''),
            ];
        }

        usort($items, static function (array $left, array $right): int {
            return [(int) ($left['sortMinute'] ?? 0), (string) ($left['source'] ?? '')]
                <=> [(int) ($right['sortMinute'] ?? 0), (string) ($right['source'] ?? '')];
        });

        return $items;
    }

    private function formatMemoTime(string $createdAt): string
    {
        if ($createdAt === '') {
            return '';
        }

        return (new DateTimeImmutable($createdAt, new \DateTimeZone('UTC')))
            ->setTimezone(new \DateTimeZone(date_default_timezone_get()))
            ->format('H:i');
    }

    /** @return array<int, array<string, mixed>> */
    private function buildMilestoneItems(int $userId, string $date): array
    {
        // Goal completion timestamps are persisted from PHP in the active user time zone.
        $start = new DateTimeImmutable($date . ' 00:00:00');
        $end = $start->modify('+1 day');
        $items = $this->retrospectRepository->listMilestoneCandidates(
            $userId,
            $date,
            $start->format('Y-m-d H:i:s'),
            $end->format('Y-m-d H:i:s')
        );

        return array_map(static function (array $item): array {
            if ((string) $item['type'] === 'goal') {
                $item['feedback'] = '목표를 완성한 날이에요. 여기까지 이어온 선택과 실행을 다음 방향의 힘으로 남겨보세요.';
                return $item;
            }

            $duration = max(1, (int) ($item['durationDays'] ?? 1));
            $done = max(0, (int) ($item['doneCount'] ?? 0));
            $rate = (int) round(($done / $duration) * 100);
            $item['feedback'] = $duration . '일의 루틴 기간을 마쳤고 ' . $done . '일을 실천했어요. 달성률 ' . $rate . '%의 기록을 다음 루틴을 설계하는 기준으로 활용해보세요.';
            return $item;
        }, $items);
    }

    private function formatSubmittedAt(string $submittedAt): string
    {
        if ($submittedAt === '') {
            return '';
        }

        return (new DateTimeImmutable($submittedAt, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone(date_default_timezone_get()))
            ->format('Y.m.d H:i');
    }

    private function timeLabelToMinutes(string $time): int
    {
        if (preg_match('/^(\d{2}):(\d{2})$/', $time, $matches) !== 1) {
            return 0;
        }

        return ((int) $matches[1] * 60) + (int) $matches[2];
    }

    private function formatDurationDifference(int $minutes): string
    {
        if ($minutes === 0) {
            return '0분';
        }

        return ($minutes > 0 ? '+' : '-') . abs($minutes) . '분';
    }

    private function formatPointDifference(int $minutes): string
    {
        if ($minutes === 0) {
            return '같음';
        }

        return abs($minutes) . '분 ' . ($minutes > 0 ? '늦음' : '빠름');
    }

    private function isEditableDate(string $date): bool
    {
        $today = date('Y-m-d');
        $yesterday = (new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d');

        return $date === $today || $date === $yesterday;
    }

    /** @param array<string, mixed>|null $report */
    private function textsFromReport(?array $report): array
    {
        return [
            'today_review' => (string) ($report['today_review'] ?? ''),
            'today_thoughts' => (string) ($report['today_thoughts'] ?? ''),
            'tomorrow_plan' => (string) ($report['tomorrow_plan'] ?? ''),
        ];
    }

    private function percentage(int $count, int $total): int
    {
        return $total > 0 ? (int) round(($count / $total) * 100) : 0;
    }

    /** @return array{total: int, routine: int, plan: int, actual: int, memo: int} */
    private function buildRecordComposition(
        int $routineCount,
        int $planCount,
        int $actualCount,
        int $memoCount
    ): array
    {
        $counts = [
            'routine' => max(0, $routineCount),
            'plan' => max(0, $planCount),
            'actual' => max(0, $actualCount),
            'memo' => max(0, $memoCount),
        ];
        $total = array_sum($counts);
        $percentages = ['routine' => 0, 'plan' => 0, 'actual' => 0, 'memo' => 0];

        if ($total > 0) {
            $remainders = [];
            foreach ($counts as $key => $count) {
                $exact = ($count / $total) * 100;
                $percentages[$key] = (int) floor($exact);
                $remainders[$key] = $exact - $percentages[$key];
            }

            arsort($remainders, SORT_NUMERIC);
            $pointsToDistribute = 100 - array_sum($percentages);
            foreach (array_keys($remainders) as $key) {
                if ($pointsToDistribute <= 0) {
                    break;
                }
                $percentages[$key]++;
                $pointsToDistribute--;
            }
        }

        return ['total' => $total] + $percentages;
    }

    private function formatMinutes(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $remaining = $minutes % 60;

        if ($hours <= 0) {
            return $remaining . '분';
        }

        return $hours . '시간 ' . $remaining . '분';
    }

    private function formatDateTitle(string $date): string
    {
        return (new DateTimeImmutable($date))->format('m.d');
    }

    private function formatDateSubTitle(string $date): string
    {
        return (new DateTimeImmutable($date))->format('D');
    }

    private function shiftDate(string $date, string $modifier): string
    {
        return (new DateTimeImmutable($date))->modify($modifier)->format('Y-m-d');
    }

    private function formatTimeRange(int $startIndex, int $endIndex): string
    {
        return $this->indexToTime($startIndex) . ' ~ ' . $this->indexToTime($endIndex);
    }

    private function indexToTime(int $index): string
    {
        $minutes = $index * 10;
        $hour = intdiv($minutes, 60);
        $minute = $minutes % 60;

        return sprintf('%02d:%02d', $hour, $minute);
    }

    private function normalizeImportance(string $importance): string
    {
        $importance = strtoupper(trim($importance));

        return in_array($importance, ['A', 'B', 'C', 'D'], true) ? $importance : 'D';
    }

    private function normalizeHexColor(string $color): string
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1 ? $color : '#8EA4A2';
    }

    private function contrastTextColor(string $color): string
    {
        $channels = array_map(static function (string $channel): float {
            $value = hexdec($channel) / 255;
            return $value <= 0.03928
                ? $value / 12.92
                : (($value + 0.055) / 1.055) ** 2.4;
        }, [substr($color, 1, 2), substr($color, 3, 2), substr($color, 5, 2)]);
        $luminance = (0.2126 * $channels[0]) + (0.7152 * $channels[1]) + (0.0722 * $channels[2]);

        return $luminance >= 0.21 ? '#1D1D18' : '#FFFFFF';
    }

    private function routineStateLabel(string $state): string
    {
        if ($state === 'O') {
            return '완료';
        }

        if ($state === 'X') {
            return '미완료';
        }

        return '미기록';
    }
}
