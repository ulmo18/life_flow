<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Models\PinboardRepository;
use App\Services\PinboardService;
use InvalidArgumentException;
use Throwable;

final class PinboardController
{
    public function index(): void
    {
        $page = $this->page($_GET['page'] ?? null);
        $review = ($_GET['review'] ?? '') === '1';
        $service = new PinboardService();
        $entries = (new PinboardRepository())->pending($this->userId(), $page);
        $hasNext = count($entries) > 20;
        $entries = array_slice($entries, 0, 20);
        $failed = $_SESSION['pinboard_failed'] ?? [];
        $notice = $_SESSION['pinboard_notice'] ?? '';
        $recurringSuggestions = $_SESSION['pinboard_recurring'] ?? [];
        $captureFlash = self::takeCaptureFlash();
        unset($_SESSION['pinboard_notice']);
        $drafts = [];
        foreach ($entries as $entry) {
            $suggestion = $service->suggest($entry);
            $drafts[(int) $entry['id']] = $suggestion + ['checked' => true];
            if (isset($failed[(int) $entry['id']])) {
                $drafts[(int) $entry['id']] = array_replace($drafts[(int) $entry['id']], $failed[(int) $entry['id']]);
            }
        }
        $csrfToken = Csrf::token();
        $quickReturn = 'pinboard';
        $types = PinboardService::TYPES;
        $title = '핀보드';
        $pageStyles = ['/assets/css/pages/pinboard.css'];
        $pageScripts = ['/assets/js/pages/pinboard.js'];
        require __DIR__ . '/../Views/pages/pinboard.php';
    }

    public function capture(): void
    {
        $this->checkCsrf();
        $return = ($_POST['return_to'] ?? '') === 'dashboard' ? '/dashboard' : '/pinboard';
        $content = is_string($_POST['content'] ?? null) ? trim($_POST['content']) : '';
        if ($content === '' || mb_strlen($content) > 1000 || preg_match('/\R/u', $content) !== 0) {
            $_SESSION['pinboard_capture_error'] = '한 줄로 1~1,000자를 입력해 주세요.';
            $_SESSION['pinboard_capture_text'] = mb_substr($content, 0, 1000);
        } else {
            try {
                (new PinboardRepository())->capture($this->userId(), $content, date_default_timezone_get());
                $_SESSION['pinboard_capture_notice'] = '핀보드에 저장했어요.';
            } catch (Throwable $exception) {
                error_log('[pinboard] capture failed' . \App\Core\SecurityLog::exceptionDetails($exception));
                $_SESSION['pinboard_capture_error'] = '저장하지 못했습니다. 다시 시도해 주세요.';
                $_SESSION['pinboard_capture_text'] = $content;
            }
        }
        $this->redirect($return . '#pinboard-capture');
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
                    $text = trim($row['text']);
                    try {
                        if ($row['type'] === 'todo' && (new PinboardRepository())->shouldSuggestRecurring($this->userId(), $text, date('Y-m-d', strtotime('-29 days')))) {
                            $suggestions[$text] = $text;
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
        $this->redirect('/pinboard?review=1&page=' . $page);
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

    private function reviewDraft(array $row, bool $checked, ?string $error = null): array
    {
        $draft = ['checked' => $checked];
        if ($error !== null) $draft['error'] = $error;
        foreach (['type', 'text', 'date', 'start', 'end', 'repeats_yearly'] as $field) {
            if (is_string($row[$field] ?? null)) $draft[$field] = mb_substr($row[$field], 0, 1000);
        }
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
