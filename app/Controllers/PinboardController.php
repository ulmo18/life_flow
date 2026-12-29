<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Models\CalendarTagRepository;
use App\Models\PinboardRepository;
use App\Services\GoalService;
use App\Services\PinboardService;
use App\Services\RoutineService;
use InvalidArgumentException;
use Throwable;

final class PinboardController
{
    private const HISTORY_LABELS = ['applied' => '반영', 'deleted' => '삭제', 'cancelled' => '취소'];

    public function index(): void
    {
        $page = $this->page($_GET['page'] ?? null);
        $tabs = ['current' => '현재', 'history' => '이력'];
        $historyLabels = self::HISTORY_LABELS;
        $requestedTab = $_GET['tab'] ?? '';
        if (is_string($requestedTab) && isset($historyLabels[$requestedTab])) {
            $query = $page > 1 ? '&page=' . $page : '';
            $this->redirect('/pinboard?tab=history' . $query);
        }
        $tab = is_string($requestedTab) && isset($tabs[$requestedTab]) ? $requestedTab : 'current';
        $isCurrent = $tab === 'current';
        $review = $isCurrent && ($_GET['review'] ?? '') === '1';
        $openEntry = filter_var($_GET['entry'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $service = new PinboardService();
        $repository = new PinboardRepository();
        $entries = $isCurrent ? $repository->pending($this->userId(), $page) : $repository->history($this->userId(), null, $page);
        $hasNext = count($entries) > 20;
        $entries = array_slice($entries, 0, 20);
        $failed = $_SESSION['pinboard_failed'] ?? [];
        $notice = $_SESSION['pinboard_notice'] ?? '';
        $recurringSuggestions = $isCurrent ? ($_SESSION['pinboard_recurring'] ?? []) : [];
        $captureFlash = self::takeCaptureFlash();
        unset($_SESSION['pinboard_notice']);
        $drafts = [];
        $entryGroups = [];
        foreach ($entries as $entry) {
            $captureTime = $service->captureTime($entry);
            $entryGroups[$captureTime->format('Y-m-d')][] = $entry + [
                'timeLabel' => $captureTime->format('H:i'), 'dayLabel' => $captureTime->format('n월 j일'),
            ];
            if (!$isCurrent) continue;
            $suggestion = $service->suggest($entry, $captureTime);
            $drafts[(int) $entry['id']] = $suggestion + ['checked' => true];
            $drafts[(int) $entry['id']]['suggestedType'] = $suggestion['type'];
            if (isset($failed[(int) $entry['id']])) {
                $drafts[(int) $entry['id']] = array_replace($drafts[(int) $entry['id']], $failed[(int) $entry['id']]);
            }
        }
        $csrfToken = Csrf::token();
        $types = PinboardService::TYPES;
        $showsClassification = $isCurrent && $entries !== [];
        $goalOptions = $showsClassification ? (new GoalService())->activeGoalOptions($this->userId()) : [];
        $calendarTags = $showsClassification ? (new CalendarTagRepository())->listVisibleTags($this->userId()) : [];
        $routineDuration = $showsClassification ? (new RoutineService())->defaultDurationDays() : 0;
        $title = '핀보드';
        $pageStyles = ['/assets/css/pages/pinboard.css?v=' . filemtime(__DIR__ . '/../../public/assets/css/pages/pinboard.css')];
        $pageScripts = [
            '/assets/js/components/time-picker.js?v=' . filemtime(__DIR__ . '/../../public/assets/js/components/time-picker.js'),
            '/assets/js/pages/pinboard.js?v=' . filemtime(__DIR__ . '/../../public/assets/js/pages/pinboard.js'),
        ];
        require __DIR__ . '/../Views/pages/pinboard.php';
    }

    public function capture(): void
    {
        $json = str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
        if ($json && !Csrf::verify(is_string($_POST['_csrf_token'] ?? null) ? $_POST['_csrf_token'] : null)) {
            $this->captureJson(false, '요청이 만료되었습니다. 다시 시도해 주세요.', 403);
        }
        if (!$json) $this->checkCsrf();
        $return = ($_POST['return_to'] ?? '') === 'dashboard' ? '/dashboard' : '/pinboard';
        $content = is_string($_POST['content'] ?? null) ? trim(str_replace(["\r\n", "\r"], "\n", $_POST['content'])) : '';
        $error = '';
        $status = 422;
        if ($content === '' || mb_strlen($content) > 1000) {
            $error = '1~1,000자를 입력해 주세요.';
        } else {
            try {
                (new PinboardRepository())->capture($this->userId(), $content, date_default_timezone_get());
            } catch (Throwable $exception) {
                error_log('[pinboard] capture failed' . \App\Core\SecurityLog::exceptionDetails($exception));
                $error = '저장하지 못했습니다. 다시 시도해 주세요.';
                $status = 500;
            }
        }
        $notice = '핀보드에 저장했어요.';
        if ($json) $this->captureJson($error === '', $error === '' ? $notice : $error, $error === '' ? 201 : $status);
        if ($error === '') {
            $_SESSION['pinboard_capture_notice'] = $notice;
            if (($_POST['open_pinboard'] ?? '') === '1') $this->redirect('/pinboard');
        } else {
            $_SESSION['pinboard_capture_error'] = $error;
            $_SESSION['pinboard_capture_text'] = mb_substr($content, 0, 1000);
        }
        $this->redirect($return . ($return === '/dashboard' ? '#pinboard-capture' : ''));
    }

    private function captureJson(bool $ok, string $message, int $status): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['ok' => $ok, 'message' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function takeCaptureFlash(): array
    {
        $flash = ['text' => $_SESSION['pinboard_capture_text'] ?? '', 'error' => $_SESSION['pinboard_capture_error'] ?? '', 'notice' => $_SESSION['pinboard_capture_notice'] ?? ''];
        unset($_SESSION['pinboard_capture_text'], $_SESSION['pinboard_capture_error'], $_SESSION['pinboard_capture_notice']);
        return $flash;
    }

    public function register(): void
    {
        $this->checkCsrf();
        $page = $this->page($_POST['page'] ?? null);
        $rows = is_array($_POST['rows'] ?? null) ? array_slice($_POST['rows'], 0, 20, true) : [];
        $service = new PinboardService();
        $saved = 0;
        $failed = [];
        $suggestions = [];
        foreach ($rows as $id => $row) {
            if (!is_int($id) || $id < 1 || !is_array($row)) continue;
            if (($row['selected'] ?? '') !== '1') {
                $failed[$id] = $this->reviewDraft($row, false);
                continue;
            }
            try {
                $result = $service->register($this->userId(), $id, $row);
                if ($result['saved']) {
                    $saved++;
                    try {
                        if ($row['type'] === 'todo') {
                            $text = trim($row['text']);
                            if ((new PinboardRepository())->shouldSuggestRecurring($this->userId(), $text, date('Y-m-d', strtotime('-29 days')))) {
                                $suggestions[$text] = $text;
                            }
                        }
                    } catch (Throwable $exception) {
                        error_log('[pinboard] recurring suggestion failed' . \App\Core\SecurityLog::exceptionDetails($exception));
                    }
                }
            } catch (InvalidArgumentException $exception) {
                $failed[$id] = $this->reviewDraft($row, true, $exception->getMessage());
            } catch (Throwable $exception) {
                error_log('[pinboard] register failed' . \App\Core\SecurityLog::exceptionDetails($exception));
                $failed[$id] = $this->reviewDraft($row, true, '저장에 실패했습니다. 다시 시도해 주세요.');
            }
        }
        $previousFailures = $_SESSION['pinboard_failed'] ?? [];
        foreach ($rows as $id => $row) {
            if (is_array($row) && ($row['selected'] ?? '') === '1') unset($previousFailures[$id]);
        }
        $_SESSION['pinboard_failed'] = array_slice($failed + $previousFailures, 0, 100, true);
        $_SESSION['pinboard_recurring'] = array_values(array_unique([...($_SESSION['pinboard_recurring'] ?? []), ...$suggestions]));
        $errorCount = count(array_filter($failed, static fn(array $draft): bool => isset($draft['error'])));
        $_SESSION['pinboard_notice'] = $saved > 0 || $errorCount > 0
            ? "등록 {$saved}개 · 확인 필요 {$errorCount}개"
            : '등록할 미분류 기록을 선택해 주세요.';
        $manual = ($_POST['classification_mode'] ?? '') === 'manual';
        $query = $manual ? '?page=' . $page : '?review=1&page=' . $page;
        if ($manual && $errorCount > 0) $query .= '&entry=' . (int) array_key_first($failed);
        $this->redirect('/pinboard' . $query);
    }

    public function recurring(): void
    {
        $this->checkCsrf();
        $title = $_POST['title'] ?? null;
        $choices = $_SESSION['pinboard_recurring'] ?? [];
        if (is_string($title) && in_array($title, $choices, true)
            && (new PinboardRepository())->shouldSuggestRecurring($this->userId(), $title, date('Y-m-d', strtotime('-29 days')))) {
            $result = (new \App\Services\TodoService())->createRecurring($this->userId(), ['title' => $title, 'importance' => 'D']);
            $_SESSION['pinboard_notice'] = $result['message'];
            if ($result['ok']) $_SESSION['pinboard_recurring'] = array_diff($choices, [$title]);
        }
        $this->redirect('/pinboard');
    }

    public function changeEntryStatus(): void
    {
        $this->checkCsrf();
        $id = filter_var($_POST['entry_id'] ?? null, FILTER_VALIDATE_INT);
        $action = $_POST['action'] ?? '';
        $tab = match ($action) {
            'restore_deleted' => 'deleted',
            'restore_cancelled' => 'cancelled',
            default => 'current',
        };
        $updated = false;
        if ($id !== false && $id > 0) {
            try {
                $repository = new PinboardRepository();
                $updated = match ($action) {
                    'deleted', 'cancelled' => $repository->dismiss($this->userId(), $id, $action),
                    'restore_deleted', 'restore_cancelled' => $repository->restore($this->userId(), $id, $tab),
                    default => false,
                };
            } catch (Throwable $exception) {
                error_log('[pinboard] status change failed' . \App\Core\SecurityLog::exceptionDetails($exception));
            }
        }
        if ($updated) unset($_SESSION['pinboard_failed'][$id]);
        $_SESSION['pinboard_notice'] = $updated ? match ($action) {
            'deleted' => '핀보드 기록을 삭제했어요.',
            'cancelled' => '핀보드 기록의 분류를 취소했어요.',
            default => '현재 목록으로 되돌렸어요.',
        } : '기록 상태를 변경하지 못했어요.';
        $this->redirect($tab === 'current' ? '/pinboard' : '/pinboard?tab=history');
    }

    private function reviewDraft(array $row, bool $checked, ?string $error = null): array
    {
        $draft = ['checked' => $checked];
        if ($error !== null) $draft['error'] = $error;
        foreach (['type', 'text', 'date', 'start', 'end', 'repeats_yearly', 'importance', 'goal_id', 'calendar_tag_id', 'memo', 'memo_content'] as $field) {
            if (is_string($row[$field] ?? null)) $draft[$field] = mb_substr($row[$field], 0, $field === 'memo_content' ? 10000 : 1000);
        }
        if (!isset(PinboardService::TYPES[$draft['type'] ?? ''])) unset($draft['type']);
        return $draft;
    }

    private function page(mixed $value): int
    {
        return max(1, min(100000, filter_var($value, FILTER_VALIDATE_INT) ?: 1));
    }

    private function userId(): int
    {
        return (int) $_SESSION['user_id'];
    }

    private function checkCsrf(): void
    {
        if (!Csrf::verify(is_string($_POST['_csrf_token'] ?? null) ? $_POST['_csrf_token'] : null)) {
            http_response_code(403);
            exit('요청이 만료되었습니다. 다시 시도해 주세요.');
        }
    }

    private function redirect(string $path): never
    {
        header('Location: ' . $path, true, 303);
        exit;
    }
}
