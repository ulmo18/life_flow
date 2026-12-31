<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CalendarRepository;
use App\Models\RoutineRepository;
use App\Models\RoutineTodoRepository;
use App\Models\TodoSheetRepository;
use DateTimeImmutable;

final class RoutineTodoService
{
    private RoutineTodoRepository $todos;
    private RoutineRepository $routines;
    private CalendarRepository $calendar;

    public function __construct()
    {
        $this->todos = new RoutineTodoRepository();
        $this->routines = new RoutineRepository();
        $this->calendar = new CalendarRepository();
    }

    public function create(int $userId, array $data, string $endInput, ?int &$firstItemId = null): bool
    {
        if (!$this->todos->available() || mb_strlen($data['title']) > 60) return false;
        $today = date('Y-m-d');
        $start = new DateTimeImmutable($data['date']);
        $end = DateTimeImmutable::createFromFormat('!Y-m-d', $endInput);
        $indefinite = $endInput === '';
        if (!$indefinite && (!$end || $end->format('Y-m-d') !== $endInput || $end < $start)) return false;
        $duration = $indefinite ? 365 : (int) $start->diff($end)->days + 1;
        if ($duration > 365 || (!$indefinite && $endInput < $today)) return false;

        return $this->todos->transaction(function () use ($userId, $data, $today, $start, $indefinite, $duration, $end, &$firstItemId): bool {
            $this->todos->lockOwner($userId);
            $routineId = $this->routines->create($userId, $data['goalId'], $data['title'],
                $start->format('Y-m-d'), $duration, false, null);
            if ($routineId === null) return false;
            $this->todos->register($routineId, $today, $indefinite, $data['importance'], $data['routineRange'] ?? null);
            if (isset($data['existingItemId'])) {
                $itemId = (int) $data['existingItemId'];
                $this->todos->link($routineId, $data['date'], $itemId);
                if ($data['date'] === $today && in_array($data['existingStatus'], ['completed', 'cancelled'], true)) {
                    $this->routines->setLogState($userId, $routineId, $today, $data['existingStatus']);
                }
                (new TodoSheetRepository())->removeSnapshotsForRoutine($itemId);
            }
            $routine = $this->todos->template($userId, $routineId);
            if (!$indefinite && $duration <= 30) {
                for ($day = max($start, new DateTimeImmutable($today)); $day <= $end; $day = $day->modify('+1 day')) {
                    if ($this->ensureOccurrence($userId, $routine, $day->format('Y-m-d')) === null) return false;
                }
            } elseif ($start->format('Y-m-d') <= $today && $this->ensureOccurrence($userId, $routine, $today) === null) {
                return false;
            }
            if (array_key_exists('placementReminder', $data) && $start->format('Y-m-d') >= $today) {
                $firstItemId = $this->ensureOccurrence($userId, $routine, $data['date']);
                if ($firstItemId === null) return false;
                if ($data['placementReminder'] !== null) (new TodoSheetRepository())->saveReminder($firstItemId, $data['placementReminder']);
                (new \App\Models\LocationRepository())->applyChange($userId, 'todo', $firstItemId, $data['locationChange'] ?? []);
            }
            return true;
        }) === true;
    }

    public function ensureToday(int $userId, string $viewDate): void
    {
        $today = date('Y-m-d');
        if ($viewDate !== $today || !$this->todos->available()) return;
        $this->todos->transaction(function () use ($userId, $today): bool {
            $this->todos->lockOwner($userId);
            $this->todos->registerExisting($userId, $today);
            foreach ($this->todos->activeTemplateIds($userId) as $id) {
                $routine = $this->todos->template($userId, (int) $id);
                if ($this->includes($routine, $today) && $this->ensureOccurrence($userId, $routine, $today) === null) return false;
            }
            return true;
        });
    }

    public function withStateChange(int $userId, int $routineId, string $date, callable $change): ?string
    {
        if (!$this->todos->available()) return $change();
        return $this->todos->transaction(function () use ($userId, $routineId, $date, $change): ?string {
            $this->todos->lockOwner($userId);
            $this->todos->registerExisting($userId, date('Y-m-d'));
            $routine = $this->todos->template($userId, $routineId);
            $itemId = null;
            if ($routine !== null && $date >= $routine['effective_from'] && $this->includes($routine, $date)) {
                $itemId = $this->ensureOccurrence($userId, $routine, $date);
                if ($itemId === null) return null;
            }
            $state = $change();
            if ($state === null) return null;
            $status = match ($state) { 'O' => 'completed', 'X' => 'cancelled', default => 'pending' };
            if ($itemId !== null && !$this->calendar->updateTodoStatus($userId, $itemId, $status, routineConfirmed: true)) return null;
            return $state;
        });
    }

    public function updateTemplate(int $userId, int $routineId, array $data, array $choices): array
    {
        if (!$this->todos->available()) return ['ok' => false];
        $today = date('Y-m-d');
        $result = $this->todos->transaction(function () use ($userId, $routineId, $data, $choices, $today): ?array {
            $this->todos->lockOwner($userId);
            $routine = $this->todos->template($userId, $routineId);
            if ($routine === null || $routine['status'] !== 'active') return null;
            $endInput = $data['endInput'];
            $end = DateTimeImmutable::createFromFormat('!Y-m-d', $endInput);
            $start = new DateTimeImmutable($routine['start_date']);
            $indefinite = $endInput === '';
            if (!$indefinite && (!$end || $end->format('Y-m-d') !== $endInput || $end < $start || $endInput < $today)) return null;
            $duration = $indefinite ? 365 : (int) $start->diff($end)->days + 1;
            if ($duration > 365) return null;

            $future = $this->todos->futureOccurrences($userId, $routineId, $today);
            $requiresChoice = [];
            foreach ($future as $occurrence) {
                if ($indefinite || $occurrence['occurrence_date'] <= $endInput) continue;
                $itemId = (int) $occurrence['item_id'];
                $blocks = $this->calendar->getDailyPlanBlocks($userId, $itemId);
                if ($blocks !== [] || $occurrence['todo_status'] !== 'pending'
                    || !empty($this->calendar->getDailyPlanItemForCompletion($userId, $itemId)['linked_event_id'])) {
                    $requiresChoice[$itemId] = $occurrence + ['blocks' => $blocks];
                }
            }
            foreach ($requiresChoice as $itemId => $occurrence) {
                if (!in_array($choices[$itemId] ?? null, ['keep', 'delete'], true)) {
                    return ['ok' => false, 'conflicts' => $requiresChoice];
                }
            }

            if (!$this->routines->update($userId, $routineId, $data['goalId'], $data['name'], $routine['start_date'],
                $duration, $data['reminderEnabled'], $data['reminderTime'])) return null;
            $previousRange = $routine['start_index'] === null ? null : [(int) $routine['start_index'], (int) $routine['end_index']];
            $range = array_key_exists('routineRange', $data) ? $data['routineRange'] : $previousRange;
            $this->todos->updateTemplate($routineId, $indefinite, $data['importance'], $range);
            foreach ($future as $occurrence) {
                $itemId = (int) $occurrence['item_id'];
                if ($indefinite || $occurrence['occurrence_date'] <= $endInput) {
                    $this->todos->updateOccurrence($itemId, $data['name'], $data['importance'], $data['goalId']);
                    if ($range !== null && $range !== $previousRange && $this->calendar->getDailyPlanBlocks($userId, $itemId) === []) {
                        $this->calendar->tryRoutinePlanPlacement($userId, $itemId, $occurrence['occurrence_date'], $range[0], $range[1]);
                    }
                } elseif (isset($requiresChoice[$itemId]) && ($choices[$itemId] ?? null) === 'keep') {
                    $this->todos->unlink($itemId);
                } else {
                    $this->todos->removeOccurrence($userId, $itemId);
                }
            }
            if (!$indefinite && $duration <= 30) {
                $updated = $this->todos->template($userId, $routineId);
                for ($day = max($start, (new DateTimeImmutable($today))->modify('+1 day')); $day <= $end; $day = $day->modify('+1 day')) {
                    if ($this->ensureOccurrence($userId, $updated, $day->format('Y-m-d')) === null) return null;
                }
            }
            return ['ok' => true];
        });
        return $result ?? ['ok' => false];
    }

    public function finish(int $userId, int $routineId, string $status, array $choices = []): ?array
    {
        if (!$this->todos->available() || $this->todos->template($userId, $routineId) === null) return null;
        $today = date('Y-m-d');
        $result = $this->todos->transaction(function () use ($userId, $routineId, $status, $today, $choices): ?array {
            $this->todos->lockOwner($userId);
            $future = $this->todos->futureOccurrences($userId, $routineId, $today);
            $conflicts = [];
            foreach ($future as $occurrence) {
                $itemId = (int) $occurrence['item_id'];
                $blocks = $this->calendar->getDailyPlanBlocks($userId, $itemId);
                if ($blocks !== [] || $occurrence['todo_status'] !== 'pending'
                    || !empty($this->calendar->getDailyPlanItemForCompletion($userId, $itemId)['linked_event_id'])) {
                    $conflicts[$itemId] = $occurrence + ['blocks' => $blocks];
                }
            }
            foreach ($conflicts as $itemId => $occurrence) {
                if (!in_array($choices[$itemId] ?? null, ['keep', 'delete'], true)) return ['ok' => false, 'conflicts' => $conflicts];
            }
            if (!$this->routines->finish($userId, $routineId, $status, $today)) return null;
            foreach ($future as $occurrence) {
                $itemId = (int) $occurrence['item_id'];
                if (isset($conflicts[$itemId]) && ($choices[$itemId] ?? null) === 'keep') {
                    $this->todos->unlink($itemId);
                } else {
                    $this->todos->removeOccurrence($userId, $itemId);
                }
            }
            return ['ok' => true];
        });
        return $result ?? ['ok' => false];
    }

    private function includes(array $routine, string $date): bool
    {
        if ($date < $routine['start_date'] || (!empty($routine['ended_at']) && $date > $routine['ended_at'])) return false;
        if ((int) $routine['is_indefinite'] === 1) return true;
        $end = (new DateTimeImmutable($routine['start_date']))->modify('+' . ((int) $routine['duration_days'] - 1) . ' days');
        return $date <= $end->format('Y-m-d');
    }

    private function ensureOccurrence(int $userId, array $routine, string $date): ?int
    {
        $routineId = (int) $routine['id'];
        $itemId = $this->todos->itemId($routineId, $date);
        if ($itemId !== null) return $itemId;
        $goalId = $routine['goal_id'] === null ? null : (int) $routine['goal_id'];
        $itemId = $this->calendar->createDailyPlanItem(
            $userId, $date, $routine['name'], $routine['importance'], $goalId, null, null, null
        );
        if ($itemId === null) return null;
        if ($routine['start_index'] !== null && $routine['end_index'] !== null) {
            $this->calendar->tryRoutinePlanPlacement($userId, $itemId, $date, (int) $routine['start_index'], (int) $routine['end_index']);
        }
        $this->todos->link($routineId, $date, $itemId);
        $existing = $date <= date('Y-m-d') ? $this->routines->listLogStates($userId, $routineId, $date, $date) : [];
        if (array_key_exists($date, $existing)
            && !$this->calendar->updateTodoStatus($userId, $itemId, $existing[$date] === 1 ? 'completed' : 'cancelled', routineConfirmed: true)) {
            return null;
        }
        return $itemId;
    }
}
