<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PinboardRepository;
use App\Models\PersonalAnniversary;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class PinboardService
{
    public const TYPES = ['todo' => '할 일', 'plan' => '계획', 'actual' => '실제 일정', 'memo' => '메모', 'routine' => '루틴', 'goal' => '목표', 'anniversary' => '기념일'];

    public static function validDate(string $date): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts) === 1
            && (int) $parts[1] >= 1000
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    public function captureTime(array $entry): DateTimeImmutable
    {
        return (new DateTimeImmutable($entry['captured_at'], new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone($entry['captured_timezone']));
    }

    public function suggest(array $entry, ?DateTimeImmutable $captured = null): array
    {
        $captured ??= $this->captureTime($entry);
        $content = $entry['content'];
        $date = $captured->format('Y-m-d');
        $hasDate = true;
        if (preg_match('/\b\d{4}-\d{2}-\d{2}\b/', $content, $match) && self::validDate($match[0])) {
            $date = $match[0];
        } elseif (preg_match('/어제|내일|모레/u', $content, $match)) {
            $date = $captured->modify(match ($match[0]) { '어제' => '-1 day', '내일' => '+1 day', default => '+2 days' })->format('Y-m-d');
        } else {
            $hasDate = false;
        }
        preg_match_all('/(?:(오전|오후|아침|저녁|밤)\s*)?(?<![\d:])([01]?\d|2[0-4])(?::([0-5]\d)(?!\d)|\s*시(?!간)(?:\s*([0-5]?\d)\s*분)?)/u', $content, $clocks, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        $times = [];
        foreach ($clocks as $clock) {
            $hour = (int) $clock[2];
            $minute = (int) ($clock[3] ?? $clock[4] ?? 0);
            if ($hour <= 12 && $clock[1] !== null) {
                $hour = $hour % 12 + (in_array($clock[1], ['오후', '저녁', '밤'], true) ? 12 : 0);
            }
            if ($hour < 24 || $minute === 0) $times[] = intdiv($hour * 60 + $minute + 5, 10);
        }
        $type = match (true) {
            (bool) preg_match('/^(메모|참고)\s*[:：]/u', $content) => 'memo',
            (bool) preg_match('/다녀옴|다녀왔다|했음|했다|먹음|마침|끝냄|완료했/u', $content) => 'actual',
            (bool) preg_match('/기념일|생일|결혼식|돌잔치|제사/u', $content) => 'anniversary',
            (bool) preg_match('/매일|매주|하루에|루틴/u', $content) => 'routine',
            (bool) preg_match('/목표|올해|달성|개월 안에/u', $content) => 'goal',
            $times !== [] => 'plan',
            (bool) preg_match('/하기|가기|받기|사기|보내기|예약|제출|준비|챙기|해야|^할 일/u', $content) => 'todo',
            default => 'memo',
        };
        if ($type === 'anniversary' && !$hasDate) {
            $date = '';
            if (preg_match('/(?:(\d{4})년\s*)?(\d{1,2})월\s*(\d{1,2})일/u', $content, $match)) {
                $year = $match[1] !== '' ? (int) $match[1] : (int) $captured->format('Y');
                $candidate = sprintf('%04d-%02d-%02d', $year, (int) $match[2], (int) $match[3]);
                if (self::validDate($candidate)) $date = $candidate;
            }
        }
        $baseline = intdiv((int) $captured->format('G') * 60 + (int) $captured->format('i') + 5, 10);
        $duration = 6;
        if (preg_match('/(\d{1,2})시간(?:\s*(\d{1,2})분)?|(\d{1,3})분\s*(?:동안|간)/u', $content, $length)) {
            $minutes = (int) ($length[1] ?? 0) * 60 + (int) ($length[2] ?? 0) + (int) ($length[3] ?? 0);
            if ($minutes > 0) $duration = max(1, intdiv($minutes + 5, 10));
        }
        $start = $times[0] ?? ($type === 'actual' ? $baseline - $duration : $baseline);
        $end = $times[1] ?? $start + $duration;
        $warning = '';
        if ($start === 144 && count($times) < 2 && in_array($type, ['plan', 'actual'], true)) {
            $date = (new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d');
            $start = 0;
            $end = $duration;
            $warning = '반올림한 시작 시각이 다음 날 00:00입니다.';
        } elseif ($start < 0 || $end > 144 || $start >= $end) {
            $warning = '자정 경계 또는 시간 범위를 확인해 주세요.';
        }
        return [
            'type' => $type, 'text' => $content, 'date' => $date,
            'start' => $start >= 0 && $start < 144 ? $start : null,
            'end' => $end > 0 && $end <= 144 ? $end : null,
            'warning' => $warning,
            'repeats_yearly' => $type === 'anniversary' && preg_match('/매년|해마다/u', $content) ? '1' : '0',
            'capturedLabel' => $captured->format('Y-m-d H:i:s'),
            'capturedDate' => $captured->format('Y-m-d'),
            'capturedDayLabel' => $captured->format('n월 j일'),
            'capturedTimeLabel' => $captured->format('H:i'),
        ];
    }

    public function register(int $userId, int $id, array $draft): array
    {
        $type = $draft['type'] ?? '';
        $content = $type === 'memo' ? ($draft['memo_content'] ?? $draft['text'] ?? null) : ($draft['text'] ?? null);
        $text = is_string($content) ? trim($content) : '';
        $date = is_string($draft['date'] ?? null) ? $draft['date'] : '';
        if (!is_string($type) || !isset(self::TYPES[$type]) || $text === '') {
            throw new InvalidArgumentException('분류와 내용을 확인해 주세요.');
        }
        if (in_array($type, ['todo', 'plan', 'actual', 'routine', 'anniversary'], true) && !self::validDate($date)) {
            throw new InvalidArgumentException('날짜를 확인해 주세요.');
        }
        $repo = new PinboardRepository();
        $saved = $repo->register($userId, $id, $type, function () use ($userId, $type, $text, $date, $draft): void {
            if ($type === 'anniversary') {
                if (mb_strlen($text) > 80) throw new InvalidArgumentException('기념일 이름은 80자 이내로 입력해 주세요.');
                (new PersonalAnniversary())->save($userId, null, $text, $date, ($draft['repeats_yearly'] ?? '') === '1');
                return;
            }
            $targetId = $this->createTarget($userId, $type, $text, $date, $draft);
            if ($targetId === null) {
                throw new InvalidArgumentException('저장하지 못했습니다. 시간 겹침이나 입력 내용을 확인해 주세요.');
            }
        });
        return ['saved' => $saved];
    }

    private function createTarget(int $userId, string $type, string $text, string $date, array $draft): ?int
    {
        if ($type === 'memo') {
            $service = new MemoService();
            $validation = $service->validate(['content' => $text]);
            $this->requireValid($validation);
            return $service->create($userId, $validation['data']['content']);
        }
        if ($type === 'goal') {
            $service = new GoalService();
            $validation = $service->validateInput(['title' => $text, 'goal_type' => 'bucket'], $userId);
            $this->requireValid($validation);
            return $service->createGoal($userId, $validation['data']);
        }
        if ($type === 'routine') {
            $service = new RoutineService();
            $validation = $service->validateInput(['name' => $text, 'start_date' => $date, 'duration_days' => $service->defaultDurationDays()], $userId);
            $this->requireValid($validation);
            return $service->createRoutine($userId, $validation['data']);
        }
        if ($type === 'todo') {
            $result = (new TodoService())->create($userId, [
                'title' => $text, 'date' => $date,
                'importance' => $this->field($draft, 'importance', 'D'),
                'goal_id' => $this->field($draft, 'goal_id'),
            ]);
            if (!$result['ok']) throw new InvalidArgumentException($result['message']);
            return (int) $result['item']['id'];
        }
        $start = filter_var($draft['start'] ?? '', FILTER_VALIDATE_INT);
        $end = filter_var($draft['end'] ?? '', FILTER_VALIDATE_INT);
        if ($start === false || $end === false || $start < 0 || $end > 144 || $start >= $end) {
            throw new InvalidArgumentException('같은 날의 시작·종료 시간을 확인해 주세요.');
        }
        $service = new CalendarService();
        $input = ['title' => $text, 'date' => $date, 'schedule_type' => 'timed', 'start_index' => $start, 'end_index' => $end, 'importance' => 'D'];
        if ($type === 'actual') {
            $input['calendar_tag_id'] = $this->field($draft, 'calendar_tag_id');
            $input['memo'] = $this->field($draft, 'memo');
            $validation = $service->validateEventInput($userId, $input);
            $this->requireValid($validation);
            return $service->createActualEvent($userId, $validation['data']);
        }
        $input['importance'] = $this->field($draft, 'importance', 'D');
        $input['goal_id'] = $this->field($draft, 'goal_id');
        $validation = $service->validateDailyPlanItemInput($input);
        $this->requireValid($validation);
        return $service->createPlanItemWithBlock($userId, $validation['data']);
    }

    private function field(array $draft, string $key, string $default = ''): string
    {
        return is_string($draft[$key] ?? null) ? $draft[$key] : $default;
    }

    private function requireValid(array $validation): void
    {
        if (!$validation['ok']) throw new InvalidArgumentException((string) (reset($validation['errors']) ?: '입력 내용을 확인해 주세요.'));
    }
}
