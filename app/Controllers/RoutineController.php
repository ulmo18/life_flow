<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Services\GoalService;
use App\Services\DailyDateAppearanceService;
use App\Services\NotificationService;
use App\Services\RoutineService;
use DateTimeImmutable;

final class RoutineController
{
    private RoutineService $routineService;
    private GoalService $goalService;
    private NotificationService $notificationService;

    public function __construct()
    {
        $this->routineService = new RoutineService();
        $this->goalService = new GoalService();
        $this->notificationService = new NotificationService();
    }

    public function index(): void
    {
        $date = $this->normalizeDate(is_string($_GET['date'] ?? null) ? (string) $_GET['date'] : '');
        $today = date('Y-m-d');
        $this->render('pages/routine/today', [
            'title' => t('routine.today_title'),
            'date' => $date,
            'dailyDateClass' => (new DailyDateAppearanceService())->getClass($date),
            'todayDate' => $today,
            'prevDate' => (new DateTimeImmutable($date))->modify('-1 day')->format('Y-m-d'),
            'nextDate' => (new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d'),
            'isToday' => $date === $today,
            'isFuture' => $date > $today,
            'canEdit' => $date === $today,
            'routines' => $this->routineService->getRoutineListForDate($this->userId(), $date),
            'csrfToken' => Csrf::token(),
            'errors' => $_SESSION['errors'] ?? [],
            'flashSuccess' => $_SESSION['flash_success'] ?? null,
            'notificationSyncPayload' => !empty($_SESSION['notification_sync_routine'])
                ? $this->notificationService->buildRoutineSyncPayload($this->userId())
                : [],
            'pageStyles' => [
                $this->versionedAsset('/assets/css/components/routine-state.css'),
                $this->versionedAsset('/assets/css/pages/routine-today.css'),
            ],
            'pageScripts' => [
                '/assets/js/components/routine-state.js',
                $this->versionedAsset('/assets/js/pages/routine-today.js'),
            ],
        ]);

        unset($_SESSION['errors'], $_SESSION['flash_success'], $_SESSION['notification_sync_routine']);
    }

    public function manage(): void
    {
        $management = $this->routineService->getRoutineManagementData(
            $this->userId(),
            null,
            is_string($_GET['month'] ?? null) ? (string) $_GET['month'] : null
        );
        $this->render('pages/routine/index', [
            'title' => t('nav.routine_manage'),
            ...$management,
            'durationOptions' => $this->routineService->durationOptions(),
            'defaultDurationDays' => $this->routineService->defaultDurationDays(),
            'defaultReminderTime' => $this->routineService->defaultReminderTime(),
            'goalOptions' => $this->goalService->activeGoalOptions($this->userId()),
            'csrfToken' => Csrf::token(),
            'errors' => $_SESSION['errors'] ?? [],
            'old' => $_SESSION['old'] ?? [],
            'routineEditConflicts' => $_SESSION['routine_edit_conflicts'] ?? [],
            'flashSuccess' => $_SESSION['flash_success'] ?? null,
            'flashVariant' => $_SESSION['flash_variant'] ?? null,
            'notificationSyncPayload' => !empty($_SESSION['notification_sync_routine'])
                ? $this->notificationService->buildRoutineSyncPayload($this->userId())
                : [],
            'pageStyles' => [
                $this->versionedAsset('/assets/css/components/routine-state.css'),
                $this->versionedAsset('/assets/css/pages/routine.css'),
            ],
            'pageScripts' => [
                '/assets/js/components/routine-state.js',
                $this->versionedAsset('/assets/js/components/time-picker.js'),
                $this->versionedAsset('/assets/js/components/month-picker.js'), $this->versionedAsset('/assets/js/pages/routine.js'),
            ],
        ]);

        unset($_SESSION['errors'], $_SESSION['old'], $_SESSION['flash_success'], $_SESSION['flash_variant'], $_SESSION['notification_sync_routine'], $_SESSION['routine_edit_conflicts']);
    }

    public function store(): void
    {
        $returnPath = $this->manageReturnPath('active');
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $this->redirectWithErrors($returnPath, ['general' => '요청이 만료되었습니다. 다시 시도해주세요.']);
        }

        $validation = $this->routineService->validateInput($_POST, $this->userId());
        if (!$validation['ok']) {
            $this->redirectWithErrors($returnPath, $validation['errors'], $_POST);
        }

        if ($this->routineService->createRoutine($this->userId(), $validation['data']) === null) {
            $this->redirectWithErrors($returnPath, ['general' => '루틴 저장 중 오류가 발생했습니다.'], $_POST);
        }

        $_SESSION['flash_success'] = '루틴을 추가했습니다.';
        $_SESSION['notification_sync_routine'] = true;
        $this->redirect($returnPath);
    }

    public function quickStore(): void
    {
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $this->redirectWithErrors('/routine', ['general' => '요청이 만료되었습니다. 다시 시도해주세요.']);
        }

        $validation = $this->routineService->validateInput([
            'name' => $_POST['name'] ?? '',
            'start_date' => date('Y-m-d'),
            'duration_days' => $this->routineService->defaultDurationDays(),
        ], $this->userId());
        if (!$validation['ok']) {
            $message = (string) (reset($validation['errors']) ?: '루틴명을 확인해주세요.');
            $this->redirectWithErrors('/routine', ['general' => $message]);
        }

        if ($this->routineService->createRoutine($this->userId(), $validation['data']) === null) {
            $this->redirectWithErrors('/routine', ['general' => '루틴을 추가하지 못했습니다. 다시 시도해주세요.']);
        }

        $_SESSION['flash_success'] = '루틴을 추가했습니다.';
        $_SESSION['notification_sync_routine'] = true;
        $this->redirect('/routine');
    }

    public function update(): void
    {
        $returnPath = $this->manageReturnPath();
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $this->redirectWithErrors($returnPath, ['general' => '요청이 만료되었습니다. 다시 시도해주세요.']);
        }

        $routineId = (int) ($_POST['routine_id'] ?? 0);
        $validation = $this->routineService->validateInput($_POST, $this->userId(), true);
        if ($routineId <= 0 || !$validation['ok']) {
            $this->redirectWithErrors($returnPath, $validation['errors'] ?: ['general' => '수정할 루틴을 찾을 수 없습니다.'], $_POST);
        }

        if (array_key_exists('routine_period_end', $_POST)) {
            $data = $validation['data'];
            $data['endInput'] = (string) $_POST['routine_period_end'];
            $importance = (string) ($_POST['importance'] ?? 'D');
            $data['importance'] = in_array($importance, ['A', 'B', 'C', 'D'], true) ? $importance : 'D';
            if (isset($_POST['routine_start_index'], $_POST['routine_end_index'])) {
                $start = $_POST['routine_start_index'];
                $end = $_POST['routine_end_index'];
                $data['routineRange'] = null;
                if ($start !== '' || $end !== '') {
                    $start = filter_var($start, FILTER_VALIDATE_INT);
                    $end = filter_var($end, FILTER_VALIDATE_INT);
                    if ($start === false || $end === false || $start < 0 || $end > 144 || $start >= $end) {
                        $this->redirectWithErrors($returnPath, ['general' => '루틴의 시작 시간과 종료 시간을 확인해 주세요.'], $_POST);
                    }
                    $data['routineRange'] = [$start, $end];
                }
            }
            $choices = is_array($_POST['occurrence_choices'] ?? null) ? $_POST['occurrence_choices'] : [];
            $result = (new \App\Services\RoutineTodoService())->updateTemplate($this->userId(), $routineId, $data, $choices);
            if (!$result['ok']) {
                $_SESSION['routine_edit_conflicts'] = $result['conflicts'] ?? [];
                $this->redirectWithErrors($returnPath, ['general' => isset($result['conflicts'])
                    ? '기간 밖에 배정된 회차를 어떻게 처리할지 선택해 주세요.'
                    : '루틴 수정 내용을 확인해 주세요.'], $_POST);
            }
        } elseif (!$this->routineService->updateRoutine($this->userId(), $routineId, $validation['data'])) {
            $this->redirectWithErrors($returnPath, ['general' => '루틴 수정 중 오류가 발생했습니다.'], $_POST);
        }

        $_SESSION['flash_success'] = '루틴을 수정했습니다.';
        $_SESSION['notification_sync_routine'] = true;
        $this->redirect($returnPath);
    }

    public function delete(): void
    {
        $returnPath = $this->manageReturnPath();
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $this->redirectWithErrors($returnPath, ['general' => '요청이 만료되었습니다. 다시 시도해주세요.']);
        }

        $routineId = (int) ($_POST['routine_id'] ?? 0);
        if ($routineId <= 0 || !$this->routineService->deleteRoutine($this->userId(), $routineId)) {
            $this->redirectWithErrors($returnPath, ['general' => '루틴 삭제에 실패했습니다.']);
        }

        $_SESSION['flash_success'] = '루틴을 삭제했습니다.';
        $_SESSION['notification_sync_routine'] = true;
        $this->redirect($returnPath);
    }

    public function extend(): void
    {
        $returnPath = $this->manageReturnPath();
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $this->redirectWithErrors($returnPath, ['general' => '요청이 만료되었습니다. 다시 시도해주세요.']);
        }

        $routineId = (int) ($_POST['routine_id'] ?? 0);
        $extensionDays = (int) ($_POST['extension_days'] ?? 0);
        if ($routineId <= 0 || !$this->routineService->extendRoutine($this->userId(), $routineId, $extensionDays)) {
            $this->redirectWithErrors($returnPath, ['general' => '루틴 기간을 연장할 수 없습니다.']);
        }

        $_SESSION['flash_success'] = '루틴 기간을 연장했습니다.';
        $_SESSION['notification_sync_routine'] = true;
        $this->redirect($returnPath);
    }

    public function finish(): void
    {
        $returnPath = $this->manageReturnPath('completed');
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $this->redirectWithErrors($returnPath, ['general' => '요청이 만료되었습니다. 다시 시도해주세요.']);
        }

        $routineId = (int) ($_POST['routine_id'] ?? 0);
        $status = (string) ($_POST['status'] ?? '');
        $choices = is_array($_POST['occurrence_choices'] ?? null) ? $_POST['occurrence_choices'] : [];
        $result = $routineId > 0 && in_array($status, ['completed', 'stopped'], true)
            ? (new \App\Services\RoutineTodoService())->finish($this->userId(), $routineId, $status, $choices) : ['ok' => false];
        if (isset($result['conflicts'])) {
            $_SESSION['routine_edit_conflicts'] = $result['conflicts'];
            $this->redirectWithErrors($this->manageReturnPath(), ['general' => '종료 전에 배정한 미래 회차의 처리 방법을 선택해 주세요.'], $_POST);
        }
        if (!($result['ok'] ?? ($routineId > 0 && $this->routineService->finishRoutine($this->userId(), $routineId, $status)))) {
            $this->redirectWithErrors($returnPath, ['general' => '루틴을 마무리할 수 없습니다.']);
        }

        $_SESSION['flash_success'] = $status === 'completed'
            ? '루틴을 완료로 마무리했습니다.'
            : '루틴을 중단했습니다.';
        $_SESSION['notification_sync_routine'] = true;
        $this->redirect($returnPath);
    }

    public function toggle(): void
    {
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            if ($this->isJsonRequest()) {
                $this->respondJson(['ok' => false, 'message' => '요청이 만료되었습니다. 다시 시도해주세요.'], 403);
            }

            $this->redirectWithErrors($this->redirectBackPath(), ['general' => '요청이 만료되었습니다. 다시 시도해주세요.']);
        }

        $routineId = (int) ($_POST['routine_id'] ?? 0);
        $date = $this->normalizeDate((string) ($_POST['date'] ?? date('Y-m-d')));
        $returnTo = (string) ($_POST['return_to'] ?? '');
        $today = date('Y-m-d');
        $canChangeDate = $date === $today
            || ($date < $today && $returnTo === 'manage' && ($_POST['confirm_past'] ?? '') === '1');
        $managementResult = null;
        if ($routineId > 0 && $canChangeDate && $returnTo === 'manage') {
            $managementResult = $this->routineService->cycleManagementState(
                $this->userId(),
                $routineId,
                $date,
                is_string($_POST['return_month'] ?? null) ? (string) $_POST['return_month'] : null
            );
            $nextState = is_array($managementResult) ? (string) $managementResult['state'] : null;
        } else {
            $nextState = $routineId > 0 && $canChangeDate
                ? $this->routineService->cycleRoutineState($this->userId(), $routineId, $date)
                : null;
        }

        if ($nextState === null) {
            if ($this->isJsonRequest()) {
                $message = $canChangeDate
                    ? '루틴 실행 상태 변경에 실패했습니다.'
                    : ($date > $today ? '미래 루틴 상태는 변경할 수 없습니다.' : '루틴 모음에서 과거 기록 변경을 확인해 주세요.');
                $this->respondJson(['ok' => false, 'message' => $message], 422);
            }

            $this->redirectWithErrors($this->redirectBackPath($date), ['general' => '루틴 실행 상태 변경에 실패했습니다.']);
        }

        if ($this->isJsonRequest()) {
            $toggleReturnTo = (string) ($_POST['return_to'] ?? '');
            $includeRoutineDailyData = in_array($toggleReturnTo, ['', 'routine'], true);
            $this->respondJson([
                'ok' => true,
                'message' => !empty($managementResult['message']) ? (string) $managementResult['message'] : $this->stateMessage($nextState),
                'celebration' => !empty($managementResult['celebration']),
                'routineId' => $routineId,
                'date' => $date,
                'state' => $nextState,
                'routine' => $toggleReturnTo === 'manage' && is_array($managementResult)
                    ? $managementResult['routine']
                    : ($toggleReturnTo === 'routine'
                    ? $this->routineService->getRoutineDayItem($this->userId(), $routineId, $date)
                    : $this->routineService->getRoutineSummary($this->userId(), $routineId, $includeRoutineDailyData)),
                'pageSummary' => $toggleReturnTo === ''
                    ? $this->routineService->getRoutinePageSummary($this->userId())
                    : null,
            ]);
        }

        $_SESSION['flash_success'] = !empty($managementResult['message']) ? (string) $managementResult['message'] : $this->stateMessage($nextState);
        $_SESSION['flash_variant'] = !empty($managementResult['celebration']) ? 'celebration' : '';
        $this->redirect($this->redirectBackPath($date));
    }

    private function stateMessage(string $state): string
    {
        if ($state === 'O') {
            return '루틴을 완료로 표시했습니다.';
        }

        if ($state === 'X') {
            return '루틴을 미완료로 표시했습니다.';
        }

        return '루틴 상태를 미진행으로 되돌렸습니다.';
    }

    private function redirectBackPath(?string $date = null): string
    {
        $returnTo = (string) ($_POST['return_to'] ?? '');
        if ($returnTo === 'calendar') {
            $date = $this->normalizeDate($date ?? (string) ($_POST['date'] ?? date('Y-m-d')));
            return '/calendar?date=' . rawurlencode($date);
        }

        if ($returnTo === 'retrospect') {
            $date = $this->normalizeDate($date ?? (string) ($_POST['date'] ?? date('Y-m-d')));
            return '/retrospect?date=' . rawurlencode($date);
        }

        if ($returnTo === 'retrospect_goals') {
            return '/goal/review';
        }

        if ($returnTo === 'manage') {
            return $this->manageReturnPath();
        }

        $date = $this->normalizeDate($date ?? (string) ($_POST['date'] ?? date('Y-m-d')));
        return '/routine?date=' . rawurlencode($date);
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

    private function manageReturnPath(?string $forcedStatus = null): string
    {
        $todoDate = $_POST['routine_return_date'] ?? null;
        if (is_string($todoDate) && $todoDate === $this->normalizeDate($todoDate)) {
            return '/todo?date=' . rawurlencode($todoDate);
        }
        $status = $forcedStatus ?? (string) ($_POST['return_status'] ?? 'all');
        $status = in_array($status, ['active', 'completed'], true) ? $status : 'all';
        $month = (string) ($_POST['return_month'] ?? date('Y-m'));
        if (preg_match('/^\d{4}-\d{2}$/', $month) !== 1) {
            $month = date('Y-m');
        }
        return '/manage/routines?status=' . rawurlencode($status) . '&month=' . rawurlencode($month);
    }

    private function isJsonRequest(): bool
    {
        $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
        $requestedWith = (string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');

        return stripos($accept, 'application/json') !== false || strtolower($requestedWith) === 'xmlhttprequest';
    }

    /** @param array<string, mixed> $payload */
    private function respondJson(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /** @param array<string, string> $errors */
    private function redirectWithErrors(string $path, array $errors, array $old = []): void
    {
        $_SESSION['errors'] = $errors;
        if ($old !== []) {
            $_SESSION['old'] = $old;
        }

        $this->redirect($path);
    }

    private function userId(): int
    {
        return (int) ($_SESSION['user_id'] ?? 0);
    }

    private function render(string $viewPath, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        require __DIR__ . '/../Views/' . $viewPath . '.php';
    }

    private function redirect(string $path): void
    {
        header('Location: ' . $path);
        exit;
    }

    private function versionedAsset(string $publicPath): string
    {
        $filePath = dirname(__DIR__, 2) . '/public' . $publicPath;
        $version = is_file($filePath) ? filemtime($filePath) : false;

        return $version === false ? $publicPath : $publicPath . '?v=' . $version;
    }
}
