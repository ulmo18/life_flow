<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\CalendarRepository;
use App\Models\RetrospectRepository;
use App\Models\GoalRepository;
use DateTimeImmutable;

final class DashboardService
{
    /** @return array<string, mixed> */
    public function getData(int $userId, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable('now');
        $date = $now->format('Y-m-d');
        $todo = (new TodoService())->getDateData($userId, $date);
        $reviews = new RetrospectRepository();
        $calendar = new CalendarRepository();
        $day = $calendar->findDay($userId, $date);
        $events = [];
        $plannedGoals = [];
        foreach ($todo['planItems'] as $item) {
            if (($item['status'] ?? '') === 'cancelled') continue;
            if (!empty($item['goalId'])) $plannedGoals[$item['goalId']] = true;
            if (($item['status'] ?? '') === 'completed') continue;
            $events[] = ['id' => (int) $item['id'], 'title' => (string) $item['title'], 'kind' => 'plan',
                'start' => $item['startIndex'], 'end' => $item['endIndex']];
        }
        foreach ($day === null ? [] : $calendar->getActualEvents($userId, (int) $day['id']) as $event) {
            if ($event['schedule_type'] !== 'timed') continue;
            $events[] = ['id' => (int) $event['id'], 'title' => (string) $event['title'], 'kind' => 'actual',
                'start' => $event['start_index'], 'end' => $event['end_index']];
        }
        $nearest = $this->nearestEvent($events, ((int) $now->format('H') * 60 + (int) $now->format('i')) * 60 + (int) $now->format('s'));
        $items = [];
        foreach ($todo['items'] as $item) {
            if ($item['sourceUnavailable']) continue;
            $starts = array_column($item['planBlocks'], 'startIndex');
            $item['dashboardStart'] = $starts === [] ? $item['startIndex'] : min($starts);
            $item['startLabel'] = $item['dashboardStart'] === null ? '' : $this->clock($item['dashboardStart']);
            $items[] = $item;
        }
        usort($items, static fn(array $a, array $b): int =>
            [$a['dashboardStart'] ?? PHP_INT_MAX, $a['id']] <=> [$b['dashboardStart'] ?? PHP_INT_MAX, $b['id']]);
        $eligible = array_filter($items, static fn(array $item): bool => $item['todoStatus'] !== 'cancelled');
        $done = count(array_filter($eligible, static fn(array $item): bool => $item['isCompleted']));
        $goals = new GoalRepository();
        $activeGoals = $goals->listActiveOptions($userId);
        $goalTypes = array_column($activeGoals, 'goal_type', 'id');
        $goalColors = ['bucket' => '#85724e', 'yearly' => '#546f80', 'half_year' => '#815c73', 'quarterly' => '#9b6049', 'monthly' => '#57734f'];
        foreach ($items as &$item) {
            $item['goalColor'] = $goalColors[$goalTypes[$item['goalId'] ?? 0] ?? ''] ?? '#85724e';
        }
        unset($item);
        $reminder = null;
        foreach ([...$goals->listFocused($userId), ...$activeGoals] as $goal) {
            if (!isset($plannedGoals[$goal['id']])) { $reminder = $goal['title']; break; }
        }
        return [
            'date' => $date,
            'dateLabel' => $now->format('n월 j일') . ' ' . ['일','월','화','수','목','금','토'][(int) $now->format('w')] . '요일',
            'items' => $items,
            'done' => $done,
            'total' => count($eligible),
            'goalReminder' => $reminder,
            'review' => $reviews->findLatestSubmittedReport($userId, $date),
            'showFinish' => (int) $now->format('G') >= 21 || ($eligible !== [] && $done === count($eligible)),
            'nearestEvent' => $nearest,
        ];
    }

    public function changeStatus(int $userId, int $itemId, string $status): array
    {
        $calendar = new CalendarRepository();
        $date = date('Y-m-d');
        $item = $calendar->getTodoFollowup($userId, $itemId);
        if ($item === null || $item['calendar_date'] !== $date || !in_array($status, ['completed', 'pending', 'cancelled'], true)) {
            return ['ok' => false, 'message' => '오늘 항목을 확인해 주세요.'];
        }
        if ($status !== 'completed') {
            return $calendar->updateTodoStatus($userId, $itemId, $status)
                ? ['ok' => true] : ['ok' => false, 'message' => '상태를 변경하지 못했어요.'];
        }
        $energy = new ExecutionEnergyService();
        $result = $calendar->completeDashboardTodo($userId, $itemId, $date, static function (int $eventId) use ($energy, $userId): void {
            $energy->saveDefaultEventSetting($userId, $eventId);
        });
        if ($result !== true) return ['ok' => false, 'message' => '완료하지 못했어요. 겹치는 실제 일정이나 항목 상태를 확인해 주세요.'];
        $hasTime = $calendar->getDailyPlanBlocks($userId, $itemId) !== []
            || ($calendar->getDailyPlanItemForCompletion($userId, $itemId)['start_index'] ?? null) !== null;
        return ['ok' => true, 'message' => $hasTime ? '계획대로 완료했어요.' : '완료했어요.'];
    }

    /** @param array<int, array<string, mixed>> $events */
    private function nearestEvent(array $events, int $nowSeconds): ?array
    {
        $ranked = [];
        foreach ($events as $event) {
            if ($event['start'] === null || $event['end'] === null) continue;
            $start = (int) $event['start'] * 600;
            $end = (int) $event['end'] * 600;
            if ($start < 0 || $end > 86400 || $start >= $end) continue;
            $ongoing = $start <= $nowSeconds && $nowSeconds < $end;
            if ($end <= $nowSeconds) continue;
            $event['state'] = $ongoing ? 'ongoing' : 'upcoming';
            $event['startLabel'] = $this->clock((int) $event['start']);
            $event['endLabel'] = $this->clock((int) $event['end']);
            $ranked[] = ['event' => $event, 'rank' => [$ongoing ? 0 : 1, $ongoing ? 0 : $start,
                $event['kind'] === 'actual' ? 0 : 1, $start, $event['id']]];
        }
        usort($ranked, static fn(array $a, array $b): int => $a['rank'] <=> $b['rank']);
        return $ranked[0]['event'] ?? null;
    }

    private function clock(int $index): string
    {
        return sprintf('%02d:%02d', intdiv($index, 6), ($index % 6) * 10);
    }
}
