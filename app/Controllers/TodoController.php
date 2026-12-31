<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Services\DailyDateAppearanceService;
use App\Services\TodoService;
use App\Services\NotificationService;
use App\Services\RoutineService;
use DateTimeImmutable;

final class TodoController
{
    private TodoService $todoService;

    public function __construct()
    {
        $this->todoService = new TodoService();
    }

    public function index(): void
    {
        $date = $this->normalizeDate(is_string($_GET['date'] ?? null) ? (string) $_GET['date'] : '');
        $today = date('Y-m-d');
        if ($date === \App\Models\CalendarRepository::SOMEDAY_DATE) $date = $today;
        $todo = $this->todoService->getDateData($this->userId(), $date);
        $agenda = $this->todoService->getAgenda($this->userId(), $date);
        $routineService = new RoutineService();
        $routineEditors = [];
        foreach (array_unique(array_column($todo['activityItems'], 'routineId')) as $routineId) {
            if ($routineId === null) continue;
            $routine = $routineService->getRoutineSummary($this->userId(), $routineId);
            if ($routine !== null) {
                $routine['canManage'] = $routine['status'] === 'active';
                $routine['statusLabel'] = $routine['canManage'] ? '진행 중' : '종료';
                $routineEditors[] = $routine;
            }
        }
        $this->render('pages/todo/index', [
            'title' => t('todo.title'),
            'todo' => $todo,
            'agenda' => $agenda,
            'routineEditors' => $routineEditors,
            'routineGoalOptions' => $routineEditors === [] ? [] : (new \App\Services\GoalService())->activeGoalOptions($this->userId()),
            'defaultReminderTime' => $routineService->defaultReminderTime(),
            'old' => $_SESSION['old'] ?? [],
            'routineEditConflicts' => $_SESSION['routine_edit_conflicts'] ?? [],
            'dailyDateClass' => (new DailyDateAppearanceService())->getClass($date),
            'todayDate' => $today,
            'prevDate' => (new DateTimeImmutable($date))->modify('-1 day')->format('Y-m-d'),
            'nextDate' => (new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d'),
            'isToday' => $date === $today,
            'isFuture' => $date > $today,
            'canEdit' => $date === $today,
            'activeTab' => ($_GET['tab'] ?? '') === 'recurring' ? 'recurring' : 'items',
            'csrfToken' => Csrf::token(),
            'reminderMinuteOptions' => NotificationService::PLAN_LEAD_MINUTES,
            'notificationSettings' => (new NotificationService())->settings($this->userId()),
            'flashSuccess' => $_SESSION['flash_success'] ?? null,
            'agendaMoveToast' => $this->agendaMoveToast(),
            'errors' => $_SESSION['errors'] ?? [],
            'kakaoMapKey' => (string) (getenv('KAKAO_MAP_JS_KEY') ?: ''),
            'pageStyles' => [
                $this->versionedAsset('/assets/css/components/location-fields.css'),
                $this->versionedAsset('/assets/css/components/todo-sheet.css'),
                $this->versionedAsset('/assets/css/pages/todo.css'),
                $this->versionedAsset('/assets/css/pages/routine.css'),
            ],
            'pageScripts' => [$this->versionedAsset('/assets/js/components/location-fields.js'), $this->versionedAsset('/assets/js/components/plan-reminder.js'), $this->versionedAsset('/assets/js/components/todo-followup.js'), $this->versionedAsset('/assets/js/components/time-picker.js'), $this->versionedAsset('/assets/js/pages/routine.js'), $this->versionedAsset('/assets/js/pages/todo.js')],
        ]);
        unset($_SESSION['flash_success'], $_SESSION['errors'], $_SESSION['old'], $_SESSION['routine_edit_conflicts']);
    }

    public function complete(): void
    {
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $this->respond(['ok' => false, 'message' => t('todo.invalid')], 403);
        }

        $itemId = filter_var($_POST['daily_plan_item_id'] ?? null, FILTER_VALIDATE_INT);
        $result = $itemId === false || $itemId <= 0
            ? ['ok' => false, 'status' => 422, 'message' => t('todo.invalid')]
            : $this->todoService->complete(
                $this->userId(),
                (int) $itemId,
                $_POST['start_index'] ?? null,
                $_POST['end_index'] ?? null
            );

        if ($this->isJsonRequest()) {
            $this->respond($result, (int) ($result['status'] ?? ($result['ok'] ? 200 : 422)));
        }

        if (!empty($result['ok'])) {
            $_SESSION['flash_success'] = (string) $result['message'];
        } else {
            $_SESSION['errors'] = ['general' => (string) $result['message']];
        }
        header('Location: /todo');
        exit;
    }

    public function store(): void
    {
        $returnPath = $this->returnPath($_POST['return_to'] ?? null, $_POST['view_date'] ?? ($_POST['date'] ?? null));
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            if ($this->isJsonRequest()) {
                $this->respond(['ok' => false, 'message' => t('todo.invalid')], 403);
            }
            $_SESSION['errors'] = ['general' => t('todo.invalid')];
            header('Location: ' . $returnPath);
            exit;
        }
        $result = $this->todoService->create($this->userId(), $_POST);
        if ($result['ok'] && ($_POST['agenda_form'] ?? '') === '1') $_SESSION['flash_success'] = $result['message'];
        if ($this->isJsonRequest()) {
            $this->respond($result, (int) ($result['status'] ?? ($result['ok'] ? 201 : 422)));
        }
        if ($result['ok']) {
            $_SESSION['flash_success'] = $result['message'];
            if (empty($_POST['return_to']) && isset($result['date'])) {
                $returnPath = $this->returnPath(null, $result['date']);
                if (($_POST['agenda_form'] ?? '') === '1' && ($_POST['after_save'] ?? '') === 'place') {
                    $returnPath = '/calendar?mode=plan&place=1&date=' . rawurlencode($result['date']);
                    if (!empty($result['item']['id'])) $returnPath .= '&place_item=' . (int) $result['item']['id'];
                }
            }
        } else {
            $_SESSION['errors'] = ['general' => $result['message']];
        }
        header('Location: ' . $returnPath);
        exit;
    }

    public function update(): void
    {
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $_SESSION['errors'] = ['general' => t('todo.invalid')];
            header('Location: /todo');
            exit;
        }

        $result = $this->todoService->updateToday($this->userId(), $_POST);
        if ($result['ok']) {
            $_SESSION['flash_success'] = $result['message'];
        } else {
            $_SESSION['errors'] = ['general' => $result['message']];
        }
        if ($this->isJsonRequest()) {
            if (!$result['ok']) unset($_SESSION['errors']);
            $this->respond($result, $result['ok'] ? 200 : 422);
        }

        header('Location: ' . $this->returnPath(null, $result['date'] ?? ($_POST['view_date'] ?? null)));
        exit;
    }

    public function updateStatus(): void
    {
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $this->respond(['ok' => false, 'message' => '요청이 만료되었습니다.'], 403);
        }
        $itemId = filter_var($_POST['daily_plan_item_id'] ?? null, FILTER_VALIDATE_INT);
        $status = is_string($_POST['status'] ?? null) ? $_POST['status'] : '';
        try {
            $result = $this->todoService->saveStatus($this->userId(), (int) $itemId, $status, array_key_exists('note', $_POST) ? $_POST['note'] : null);
            if (!$result['ok']) $this->respond($result, $result['code']);
        } catch (\Throwable $exception) {
            error_log('[todo] status update failed: ' . \App\Core\SecurityLog::exceptionDetails($exception));
            $this->respond(['ok' => false, 'message' => '상태를 변경하지 못했습니다. 다시 시도해 주세요.'], 500);
        }
        $this->respond($result, 200);
    }

    public function showFollowup(): void
    {
        $id = filter_var($_GET['daily_plan_item_id'] ?? null, FILTER_VALIDATE_INT);
        $result = $this->todoService->getFollowup($this->userId(), $id === false ? 0 : (int) $id);
        $this->respond($result, $result['status'] ?? 200);
    }

    public function saveFollowup(): void
    {
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) $this->respond(['ok' => false, 'message' => '요청이 만료되었습니다.'], 403);
        $result = $this->todoService->saveFollowup($this->userId(), $_POST);
        $this->respond($result, $result['status'] ?? 200);
    }

    public function registerCarryover(): void
    {
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) $this->respond(['ok' => false, 'message' => '요청이 만료되었습니다.'], 403);
        $result = $this->todoService->registerCarryover($this->userId(), $_POST);
        if ($result['ok']) $_SESSION['flash_success'] = $result['message'];
        $this->respond($result, $result['status'] ?? 200);
    }

    public function moveAgenda(): void
    {
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $this->respond(['ok' => false, 'message' => '요청이 만료되었습니다.'], 403);
        }
        $receipt = null;
        $result = $this->todoService->moveAgenda($this->userId(), $_POST, $receipt);
        if ($result['ok']) {
            $token = bin2hex(random_bytes(16));
            $_SESSION['todo_agenda_move'] = ['token' => $token, 'user' => $this->userId(), 'receipt' => $receipt,
                'message' => $result['message'], 'expires' => time() + 10];
            $result['undoToken'] = $token;
        }
        $this->respond($result, $result['ok'] ? 200 : 422);
    }

    private function agendaMoveToast(): ?array
    {
        $move = $_SESSION['todo_agenda_move'] ?? null;
        if ($move === null || $move['user'] !== $this->userId() || $move['expires'] <= time()
            || ($_GET['moved'] ?? null) !== $move['token']) return null;
        return ['token' => $move['token'], 'message' => $move['message']];
    }

    public function undoAgendaMove(): void
    {
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) $this->respond(['ok' => false], 403);
        $move = $_SESSION['todo_agenda_move'] ?? null;
        $ok = $move !== null && $move['user'] === $this->userId() && $move['expires'] > time()
            && ($_POST['undo_token'] ?? null) === $move['token']
            && $this->todoService->undoAgendaMove($this->userId(), $move['receipt']);
        if ($ok) {
            unset($_SESSION['todo_agenda_move']);
            $_SESSION['flash_success'] = '할 일 이동을 되돌렸어요.';
        }
        $this->respond(['ok' => $ok, 'message' => '이동을 되돌릴 수 없어요.'], $ok ? 200 : 422);
    }

    public function favorite(): void
    {
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) $this->respond(['ok' => false], 403);
        $result = $this->todoService->saveFavorite($this->userId(), $_POST);
        $this->respond($result, $result['ok'] ? 200 : (isset($result['replaceId']) ? 409 : 422));
    }

    public function sheetSettings(): void
    {
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        $result = $this->todoService->sheetSettings($this->userId(), (int) $id);
        $this->respond($result, $result['ok'] ? 200 : 404);
    }

    public function delete(): void
    {
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $this->respond(['ok' => false, 'message' => '요청이 만료되었습니다.'], 403);
        }
        $itemId = filter_var($_POST['daily_plan_item_id'] ?? null, FILTER_VALIDATE_INT);
        $result = $this->todoService->deleteToday($this->userId(), $itemId === false ? 0 : (int) $itemId);
        $this->respond($result, $result['ok'] ? 200 : 422);
    }

    public function storeRecurring(): void
    {
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) $this->respond(['ok' => false, 'message' => '요청이 만료되었습니다.'], 403);
        $result = $this->todoService->createRecurring($this->userId(), $_POST);
        if ($result['ok']) $_SESSION['flash_success'] = $result['message'];
        $this->respond($result, $result['ok'] ? 201 : 422);
    }

    private function userId(): int
    {
        return (int) ($_SESSION['user_id'] ?? 0);
    }

    private function normalizeDate(string $date): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if ($parsed instanceof DateTimeImmutable && $parsed->format('Y-m-d') === $date) {
                return $date;
            }
        }

        return date('Y-m-d');
    }

    private function returnPath(mixed $returnTo, mixed $date): string
    {
        if ($returnTo !== 'calendar') {
            return is_string($date) && $date !== ''
                ? '/todo?date=' . rawurlencode($this->normalizeDate($date))
                : '/todo';
        }
        $selectedDate = $this->normalizeDate(is_string($date) ? $date : '');
        return '/calendar?date=' . rawurlencode($selectedDate) . '&mode=plan';
    }

    private function isJsonRequest(): bool
    {
        return stripos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false
            || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
    }

    /** @param array<string, mixed> $payload */
    private function respond(array $payload, int $status): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function render(string $viewPath, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        require __DIR__ . '/../Views/' . $viewPath . '.php';
    }

    private function versionedAsset(string $publicPath): string
    {
        $filePath = dirname(__DIR__, 2) . '/public' . $publicPath;
        $version = is_file($filePath) ? filemtime($filePath) : false;

        return $version === false ? $publicPath : $publicPath . '?v=' . $version;
    }
}
