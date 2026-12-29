<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Services\RetrospectService;
use App\Services\ExecutionEnergyService;
use App\Services\DailyDateAppearanceService;
use App\Services\TodoService;

final class RetrospectController
{
    private RetrospectService $retrospectService;
    private ExecutionEnergyService $executionEnergyService;

    public function __construct()
    {
        $this->retrospectService = new RetrospectService();
        $this->executionEnergyService = new ExecutionEnergyService();
    }

    public function index(): void
    {
        $date = is_string($_GET['date'] ?? null) ? (string) $_GET['date'] : null;
        $sort = is_string($_GET['sort'] ?? null) ? (string) $_GET['sort'] : null;
        $requestedView = (string) ($_GET['view'] ?? 'daily');
        if ($requestedView === 'goals') {
            $this->redirect('/goal/review');
            return;
        }
        $view = in_array($requestedView, ['daily', 'history'], true) ? $requestedView : 'daily';
        $page = max(1, (int) ($_GET['page'] ?? 1));

        $retrospect = $this->retrospectService->getPageData($this->userId(), $date, $sort, ($_GET['edit'] ?? '') === '1');
        $historyMonth = is_string($_GET['month'] ?? null) ? $_GET['month'] : '';
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $historyMonth) || substr($historyMonth, 0, 4) === '0000') {
            $historyMonth = substr((string) ($date !== null && $date !== '' ? $retrospect['date'] : $retrospect['todayDate']), 0, 7);
        }
        $this->render('pages/retrospect/index', [
            'title' => t('nav.retrospect'),
            'retrospect' => $retrospect,
            'reviewAgenda' => $view === 'daily' && $retrospect['canEdit'] ? (new TodoService())->getReviewAgenda($this->userId(), $retrospect['date']) : [],
            'dailyDateClass' => (new DailyDateAppearanceService())->getClass((string) $retrospect['date']),
            'executionEnergy' => $view === 'daily' ? $this->executionEnergyService->getDayData($this->userId(), $date) : [],
            'selectedView' => $view,
            'history' => $view === 'history' ? $this->retrospectService->getHistoryData($this->userId(), $page, $historyMonth) : ['items' => []],
            'csrfToken' => Csrf::token(),
            'errors' => $_SESSION['errors'] ?? [],
            'flashSuccess' => $_SESSION['flash_success'] ?? null,
            'pageStyles' => [$this->versionedAsset('/assets/css/components/routine-state.css'), $this->versionedAsset('/assets/css/pages/retrospect.css')],
            'pageScripts' => ['/assets/js/components/routine-state.js', $this->versionedAsset('/assets/js/components/month-picker.js'), $this->versionedAsset('/assets/js/pages/retrospect.js')],
        ]);

        unset($_SESSION['errors'], $_SESSION['flash_success']);
    }

    public function goalReview(): void
    {
        $this->render('pages/goal/review', [
            'title' => '목표 회고',
            'goalReview' => $this->retrospectService->getGoalReviewData($this->userId()),
            'pageStyles' => [$this->versionedAsset('/assets/css/pages/goal.css'), $this->versionedAsset('/assets/css/pages/retrospect.css')],
            'pageScripts' => [$this->versionedAsset('/assets/js/pages/goal-review.js')],
        ]);
    }

    public function scheduleSort(): void
    {
        $date = is_string($_GET['date'] ?? null) ? $_GET['date'] : '';
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $sort = is_string($_GET['sort'] ?? null) ? $_GET['sort'] : '';
        if (!$parsed || $parsed->format('Y-m-d') !== $date || !in_array($sort, ['importance', 'time', 'tag'], true)) {
            $this->respondJson(['ok' => false, 'message' => '날짜 또는 정렬 방식을 확인해 주세요.'], 422);
        }
        $bufferLevel = ob_get_level();
        try {
            $retrospect = $this->retrospectService->getPageData($this->userId(), $date, $sort, ($_GET['edit'] ?? '') === '1');
            $report = $retrospect['report'] ?? null;
            if ((!empty($retrospect['isEmptyHistory']) || !empty($retrospect['showEmptyGuide']))
                || (is_array($report) && ($report['status'] ?? '') === 'submitted' && empty($retrospect['isEditingPublished']))) {
                $this->respondJson(['ok' => false, 'message' => '일정 목록을 표시할 수 없습니다.'], 422);
            }
            $editQuery = !empty($retrospect['isEditingPublished']) ? '&amp;edit=1' : '';
            ob_start();
            require dirname(__DIR__) . '/Views/pages/retrospect/schedule-panel.php';
            $panel = (string) ob_get_clean();
            ob_start();
            require dirname(__DIR__) . '/Views/pages/retrospect/schedule-details.php';
            $details = (string) ob_get_clean();
            $this->respondJson(['ok' => true, 'panel' => $panel, 'details' => $details]);
        } catch (\Throwable $exception) {
            while (ob_get_level() > $bufferLevel) ob_end_clean();
            error_log('[retrospect] schedule sorting failed');
            $this->respondJson(['ok' => false, 'message' => '일정 정렬에 실패했습니다. 다시 시도해 주세요.'], 500);
        }
    }

    public function report(): void
    {
        $date = is_string($_GET['date'] ?? null) ? (string) $_GET['date'] : null;
        $report = $date === null || $date === ''
            ? $this->retrospectService->getLatestPublishedReportData($this->userId())
            : $this->retrospectService->getPublishedReportData($this->userId(), $date);
        if ($report === null) {
            $_SESSION['errors'] = ['general' => '이 날짜에 발행된 회고가 없습니다.'];
            $this->redirect($this->retrospectPath($date));
        }

        $this->render('pages/retrospect/report', [
            'title' => '발행 회고',
            'publishedReport' => $report,
            'dailyDateClass' => (new DailyDateAppearanceService())->getClass((string) $report['date']),
            'flashSuccess' => $_SESSION['flash_success'] ?? null,
            'pageStyles' => [$this->versionedAsset('/assets/css/pages/retrospect.css'), $this->versionedAsset('/assets/css/pages/retrospect-report.css')],
        ]);
        unset($_SESSION['flash_success']);
    }

    public function reportPreview(): void
    {
        $date = is_string($_GET['date'] ?? null) ? (string) $_GET['date'] : null;
        $report = $date === null || $date === ''
            ? $this->retrospectService->getLatestPublishedReportData($this->userId())
            : $this->retrospectService->getPublishedReportData($this->userId(), $date);

        if ($report === null) {
            $this->respondJson(['ok' => false, 'message' => '발행된 회고를 찾을 수 없습니다.'], 404);
        }

        ob_start();
        $embeddedReport = true;
        require dirname(__DIR__) . '/Views/pages/retrospect/report-content.php';
        $html = (string) ob_get_clean();

        $this->respondJson([
            'ok' => true,
            'date' => (string) $report['date'],
            'dateTitle' => (string) $report['dateTitle'],
            'html' => $html,
            'previous' => $report['adjacent']['previous'] ?? null,
            'next' => $report['adjacent']['next'] ?? null,
        ]);
    }

    public function saveDraft(): void
    {
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            if ($this->isJsonRequest()) {
                $this->respondJson(['ok' => false, 'message' => '요청이 만료되었습니다. 다시 시도해주세요.'], 403);
            }
            $this->redirectWithErrors($this->retrospectPath($_POST['date'] ?? null), ['general' => '요청이 만료되었습니다. 다시 시도해주세요.']);
        }

        $date = $this->retrospectService->normalizeDate(is_string($_POST['date'] ?? null) ? (string) $_POST['date'] : null);
        $validation = $this->retrospectService->validateTextInput($_POST);
        if (!$validation['ok']) {
            if ($this->isJsonRequest()) {
                $this->respondJson(['ok' => false, 'message' => '각 회고 입력은 2000자 이내로 입력해주세요.'], 422);
            }
            $this->redirectWithErrors($this->retrospectPath($date), $validation['errors']);
        }

        if (!$this->retrospectService->saveDraft($this->userId(), $date, $validation['data'])) {
            if ($this->isJsonRequest()) {
                $this->respondJson(['ok' => false, 'message' => '오늘과 어제의 회고만 저장할 수 있습니다.'], 422);
            }
            $this->redirectWithErrors($this->retrospectPath($date), ['general' => '오늘과 어제의 회고만 저장할 수 있습니다.']);
        }

        if ($this->isJsonRequest()) {
            $this->respondJson(['ok' => true, 'message' => '임시 저장했습니다.']);
        }

        $_SESSION['flash_success'] = '오늘의 회고 메모를 저장했습니다.';
        $this->redirect($this->retrospectPath($date));
    }

    public function publish(): void
    {
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $this->redirectWithErrors($this->retrospectPath($_POST['date'] ?? null), ['general' => '요청이 만료되었습니다. 다시 시도해주세요.']);
        }

        $date = $this->retrospectService->normalizeDate(is_string($_POST['date'] ?? null) ? (string) $_POST['date'] : null);
        $validation = $this->retrospectService->validateTextInput($_POST);
        if (!$validation['ok']) {
            $this->redirectWithErrors($this->retrospectPath($date), $validation['errors']);
        }

        if (!$this->retrospectService->publish($this->userId(), $date, $validation['data'])) {
            $this->redirectWithErrors($this->retrospectPath($date), ['general' => '회고 발행에 실패했습니다.']);
        }

        $_SESSION['flash_success'] = '오늘의 회고를 발행했습니다.';
        $this->redirect($this->reportPath($date));
    }

    public function republish(): void
    {
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $this->redirectWithErrors($this->retrospectPath($_POST['date'] ?? null), ['general' => '요청이 만료되었습니다. 다시 시도해주세요.']);
        }

        $date = $this->retrospectService->normalizeDate(is_string($_POST['date'] ?? null) ? (string) $_POST['date'] : null);
        if (!$this->retrospectService->republish($this->userId(), $date)) {
            $this->redirectWithErrors($this->retrospectPath($date), ['general' => '회고 재발행에 실패했습니다.']);
        }

        $_SESSION['flash_success'] = '회고를 최신 일정으로 재발행했습니다.';
        $this->redirect($this->reportPath($date));
    }

    /** @param array<string, string> $errors */
    private function redirectWithErrors(string $path, array $errors): void
    {
        $_SESSION['errors'] = $errors;
        $this->redirect($path);
    }

    private function retrospectPath(mixed $date = null, ?string $sort = null): string
    {
        $date = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : date('Y-m-d');
        $path = '/retrospect?date=' . rawurlencode($date);
        if (in_array($sort, ['time', 'tag'], true)) {
            $path .= '&sort=' . rawurlencode($sort);
        }

        return $path;
    }

    private function reportPath(string $date): string
    {
        return '/retrospect/report?date=' . rawurlencode($date);
    }

    private function userId(): int
    {
        return (int) ($_SESSION['user_id'] ?? 0);
    }

    private function redirect(string $path): void
    {
        header('Location: ' . $path);
        exit;
    }

    private function isJsonRequest(): bool
    {
        return stripos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false
            || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
    }

    /** @param array<string, mixed> $payload */
    private function respondJson(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function versionedAsset(string $path): string
    {
        $file = dirname(__DIR__, 2) . '/public' . $path;
        return is_file($file) ? $path . '?v=' . filemtime($file) : $path;
    }

    private function render(string $viewPath, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        require __DIR__ . '/../Views/' . $viewPath . '.php';
    }
}
