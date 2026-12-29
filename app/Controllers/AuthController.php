<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\I18n;
use App\Core\Database;
use App\Core\RequestSecurity;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\UserPreferenceRepository;
use App\Services\GoogleOAuthService;
use App\Services\LoginRateLimitService;
use App\Services\NotificationService;
use App\Services\RememberMeService;
use Throwable;

final class AuthController
{
    private const RECENT_LOGIN_COOKIE = 'lf_recent_login_method';

    private RememberMeService $rememberMeService;
    private GoogleOAuthService $googleOAuthService;
    private NotificationService $notificationService;

    public function __construct()
    {
        $this->rememberMeService = new RememberMeService();
        $this->googleOAuthService = new GoogleOAuthService();
        $this->notificationService = new NotificationService();
    }

    public function showRegister(): void
    {
        $googleRegistration = $this->getPendingGoogleRegistration();
        $old = $_SESSION['old'] ?? [];
        if ($googleRegistration !== null) {
            $old = array_merge([
                'email' => $googleRegistration['email'],
                'nickname' => $googleRegistration['nickname'],
            ], $old);
        }

        $this->render('auth/register', [
            'errors' => $_SESSION['errors'] ?? [],
            'old' => $old,
            'csrfToken' => Csrf::token(),
            'googleConfigured' => $this->googleOAuthService->isConfigured(),
            'googleRegistration' => $googleRegistration,
        ]);

        unset($_SESSION['errors'], $_SESSION['old']);
    }

    public function register(): void
    {
        $googleRegistration = $this->getPendingGoogleRegistration();
        $isGoogleRegistration = $googleRegistration !== null;
        $email = $isGoogleRegistration
            ? (string) $googleRegistration['email']
            : trim((string) ($_POST['email'] ?? ''));
        $password = $isGoogleRegistration ? '' : (string) ($_POST['password'] ?? '');
        $passwordConfirm = $isGoogleRegistration ? '' : (string) ($_POST['password_confirm'] ?? '');
        $nickname = trim((string) ($_POST['nickname'] ?? ''));
        $termsAgreed = isset($_POST['terms_agreed']) && $_POST['terms_agreed'] === '1';
        $privacyAgreed = isset($_POST['privacy_agreed']) && $_POST['privacy_agreed'] === '1';

        $errors = $this->validateRegisterInput(
            $email,
            $password,
            $passwordConfirm,
            $nickname,
            $termsAgreed,
            $isGoogleRegistration
        );

        $userModel = new User();
        if (!isset($errors['email']) && $userModel->existsByEmail($email)) {
            $errors['email'] = '이미 사용 중인 이메일입니다.';
        }

        if ($errors !== []) {
            $this->redirectWithErrors('/register', $errors, [
                'email' => $email,
                'nickname' => $nickname,
                'terms_agreed' => $termsAgreed,
                'privacy_agreed' => $privacyAgreed,
            ]);
        }

        if ($isGoogleRegistration) {
            $db = Database::connection();

            try {
                $db->beginTransaction();
                $userId = $userModel->createGoogleUser($email, $nickname, $privacyAgreed);
                $linked = $userId !== null && (new SocialAccount())->create(
                    $userId,
                    'google',
                    (string) $googleRegistration['provider_user_id'],
                    $email
                );

                if ($userId === null || !$linked) {
                    $db->rollBack();
                    $this->redirectWithErrors('/register', [
                        'general' => 'Google 회원가입 처리 중 오류가 발생했습니다.',
                    ], [
                        'email' => $email,
                        'nickname' => $nickname,
                        'terms_agreed' => $termsAgreed,
                        'privacy_agreed' => $privacyAgreed,
                    ]);
                }

                $db->commit();
            } catch (Throwable $exception) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }

                error_log('[google_oauth] registration failed: ' . \App\Core\SecurityLog::exceptionDetails($exception));
                $this->redirectWithErrors('/register', [
                    'general' => 'Google 회원가입 처리 중 오류가 발생했습니다.',
                ], [
                    'email' => $email,
                    'nickname' => $nickname,
                    'terms_agreed' => $termsAgreed,
                    'privacy_agreed' => $privacyAgreed,
                ]);
            }

            unset($_SESSION['pending_google_registration']);
            session_regenerate_id(true);
            $this->setAuthenticatedUserSession([
                'id' => $userId,
                'email' => $email,
                'nickname' => $nickname,
                'session_version' => 0,
            ]);
            $this->setRecentLoginMethodCookie('google');
            $this->redirect('/dashboard');
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $created = $userModel->create($email, $passwordHash, $nickname, $privacyAgreed);

        if (!$created) {
            $this->redirectWithErrors('/register', [
                'general' => '회원가입 처리 중 오류가 발생했습니다.',
            ], [
                'email' => $email,
                'nickname' => $nickname,
                'terms_agreed' => $termsAgreed,
                'privacy_agreed' => $privacyAgreed,
            ]);
        }

        // TODO: 회원가입 이후 이메일 인증 발송/검증 플로우를 연결합니다.
        $_SESSION['flash_success'] = '회원가입이 완료되었습니다. 로그인해 주세요.';
        $this->redirect('/login');
    }

    public function showLogin(): void
    {
        $path = dirname(__DIR__, 2) . '/config/deploy-version.php';
        $version = is_file($path) ? require $path : null;
        $commit = is_array($version) ? ($version['commit'] ?? null) : null;
        $this->render('auth/login', [
            'errors' => $_SESSION['errors'] ?? [],
            'old' => $_SESSION['old'] ?? [],
            'flashSuccess' => $_SESSION['flash_success'] ?? null,
            'csrfToken' => Csrf::token(),
            'googleConfigured' => $this->googleOAuthService->isConfigured(),
            'recentLoginMethod' => $this->getRecentLoginMethod(),
            'deployVersion' => is_string($commit) && preg_match('/\A[a-f0-9]{12,40}\z/', $commit) === 1
                ? substr($commit, 0, 12)
                : null,
        ]);

        unset($_SESSION['errors'], $_SESSION['old'], $_SESSION['flash_success']);
    }

    public function login(): void
    {
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $rememberMe = isset($_POST['remember_me']) && $_POST['remember_me'] === '1';

        $errors = $this->validateLoginInput($email, $password);

        $userModel = new User();
        $user = null;
        if ($errors === []) {
            $limiter = new LoginRateLimitService();
            $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
            try {
                $allowed = $limiter->allowAttempt($email, $ip);
            } catch (Throwable $exception) {
                error_log('[auth] login rate limit unavailable');
                $allowed = false;
                $errors['general'] = '로그인 보안 기능을 사용할 수 없습니다. 잠시 후 다시 시도해 주세요.';
            }
            if (!$allowed && $errors === []) {
                $errors['general'] = '로그인 시도가 너무 많습니다. 최대 15분 후 다시 시도해 주세요.';
            } elseif ($allowed) {
                $user = $userModel->findByEmail($email);
                $isValidUser = $user !== null
                    && (int) $user['is_active'] === 1
                    && password_verify($password, (string) $user['password_hash']);
                if (!$isValidUser) $errors['general'] = '이메일 또는 비밀번호가 올바르지 않습니다.';
            }
        }

        if ($errors !== []) {
            $this->redirectWithErrors('/login', $errors, ['email' => $email]);
        }

        session_regenerate_id(true);
        $this->setAuthenticatedUserSession($user);
        try {
            $limiter->clearSuccessfulLogin($email, $ip);
        } catch (Throwable $exception) {
            error_log('[auth] login rate limit reset failed');
            $_SESSION = [];
            session_regenerate_id(true);
            $this->redirectWithErrors('/login', ['general' => '로그인 보안 기능을 사용할 수 없습니다. 잠시 후 다시 시도해 주세요.']);
        }

        if ($rememberMe) {
            $this->rememberMeService->issueToken((int) $user['id']);
        } else {
            $this->rememberMeService->clearTokenFromCookie();
        }

        $this->setRecentLoginMethodCookie('password');
        $this->redirect('/dashboard');
    }

    public function redirectToGoogle(): void
    {
        if (!$this->googleOAuthService->isConfigured()) {
            error_log('[google_oauth] not configured: missing GOOGLE_* env values');
            $this->redirectWithErrors('/login', [
                'general' => 'Google 로그인이 아직 설정되지 않았습니다.',
            ]);
        }

        $state = $this->googleOAuthService->createState();
        unset($_SESSION['pending_google_registration']);
        $_SESSION['google_oauth_state'] = $state;

        $this->redirect($this->googleOAuthService->getAuthorizationUrl($state));
    }

    public function handleGoogleCallback(): void
    {
        $expectedState = (string) ($_SESSION['google_oauth_state'] ?? '');
        unset($_SESSION['google_oauth_state']);

        $incomingState = (string) ($_GET['state'] ?? '');
        if ($expectedState === '' || $incomingState === '' || !hash_equals($expectedState, $incomingState)) {
            error_log('[google_oauth] invalid state on callback');
            $this->redirectWithErrors('/login', ['general' => 'Google 로그인 state 검증에 실패했습니다.']);
        }

        if (!empty($_GET['error'])) {
            error_log('[google_oauth] callback error');
            $this->redirectWithErrors('/login', ['general' => 'Google 로그인 과정이 취소되었거나 실패했습니다.']);
        }

        $code = (string) ($_GET['code'] ?? '');
        if ($code === '') {
            error_log('[google_oauth] callback missing code');
            $this->redirectWithErrors('/login', ['general' => 'Google 로그인 코드가 없습니다.']);
        }

        $googleUser = $this->googleOAuthService->fetchUserByCode($code);
        if ($googleUser === null) {
            error_log('[google_oauth] failed to fetch google user by code');
            $this->redirectWithErrors('/login', ['general' => 'Google 사용자 정보를 가져오지 못했습니다.']);
        }

        if (($googleUser['provider_user_id'] ?? '') === '' || ($googleUser['email'] ?? '') === '') {
            $this->redirectWithErrors('/login', ['general' => 'Google 계정 이메일 정보를 확인할 수 없습니다.']);
        }

        if (($googleUser['email_verified'] ?? false) !== true) {
            $this->redirectWithErrors('/login', ['general' => '이메일 인증된 Google 계정만 사용할 수 있습니다.']);
        }

        $userModel = new User();
        $socialAccountModel = new SocialAccount();

        $social = $socialAccountModel->findByProviderAndProviderUserId('google', (string) $googleUser['provider_user_id']);
        $userId = null;

        if ($social !== null) {
            $userId = (int) $social['user_id'];
        } else {
            $existingUser = $userModel->findByEmail((string) $googleUser['email']);

            if ($existingUser !== null) {
                $this->redirectWithErrors('/login', ['general' => '같은 이메일의 계정이 이미 있습니다. 기존 로그인 방법을 이용해 주세요.']);
            } else {
                $nickname = trim((string) ($googleUser['name'] ?? ''));
                if ($nickname === '') {
                    $nickname = 'google_user';
                }

                $_SESSION['pending_google_registration'] = [
                    'provider_user_id' => (string) $googleUser['provider_user_id'],
                    'email' => (string) $googleUser['email'],
                    'nickname' => mb_substr($nickname, 0, 50),
                    'expires_at' => time() + 600,
                ];
                $this->redirect('/register');
            }

        }

        $user = $userModel->findById((int) $userId);
        if ($user === null || (int) $user['is_active'] !== 1) {
            $this->redirectWithErrors('/login', ['general' => '비활성 계정은 로그인할 수 없습니다.']);
        }

        session_regenerate_id(true);
        $this->setAuthenticatedUserSession($user);

        $this->setRecentLoginMethodCookie('google');
        $this->redirect('/dashboard');
    }

    public function logout(): void
    {
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $this->redirectWithErrors('/login', ['csrf' => '잘못된 요청입니다. 다시 시도해 주세요.']);
        }

        $this->rememberMeService->clearTokenFromCookie();
        $this->destroySession();
        $this->redirect('/login');
    }

    public function dashboard(): void
    {
        $this->render('pages/dashboard', [
            'captureFlash' => PinboardController::takeCaptureFlash(),
            'statusFlash' => $_SESSION['dashboard_status'] ?? null,
            'csrfToken' => Csrf::token(),
            'dashboard' => (new \App\Services\DashboardService())->getData((int) ($_SESSION['user_id'] ?? 0)),
            'pageStyles' => ['/assets/css/pages/dashboard.css?v=' . filemtime(dirname(__DIR__, 2) . '/public/assets/css/pages/dashboard.css')],
            'pageScripts' => ['/assets/js/pages/dashboard.js?v=' . filemtime(dirname(__DIR__, 2) . '/public/assets/js/pages/dashboard.js')],
        ]);
        unset($_SESSION['dashboard_status']);
    }

    public function dashboardStatus(): void
    {
        $token = $_POST['_csrf_token'] ?? null;
        if (!Csrf::verify(is_string($token) ? $token : null)) {
            http_response_code(403);
            return;
        }
        $id = filter_var($_POST['item_id'] ?? null, FILTER_VALIDATE_INT);
        $status = $_POST['status'] ?? '';
        try {
            $result = $id > 0 && is_string($status)
                ? (new \App\Services\DashboardService())->changeStatus((int) $_SESSION['user_id'], $id, $status)
                : ['ok' => false, 'message' => '항목을 확인해 주세요.'];
        } catch (Throwable $exception) {
            error_log('[dashboard] status change failed' . \App\Core\SecurityLog::exceptionDetails($exception));
            $result = ['ok' => false, 'message' => '상태를 변경하지 못했어요. 다시 시도해 주세요.'];
        }
        $_SESSION['dashboard_status'] = $result;
        header('Location: /dashboard', true, 303);
    }

    public function retrospect(): void
    {
        $this->render('pages/retrospect');
    }

    public function goal(): void
    {
        $this->render('pages/goal');
    }

    public function plan(): void
    {
        $this->render('pages/plan');
    }

    public function settings(): void
    {
        $theme = $this->currentTheme();
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $preferences = (new UserPreferenceRepository())->get($userId);
        $draft = $_SESSION['settings_draft'] ?? [];

        $this->render('pages/settings', [
            'csrfToken' => Csrf::token(),
            'theme' => $theme,
            'locale' => I18n::normalizeLocale((string) ($draft['localization']['locale'] ?? $preferences['locale'] ?? 'ko')),
            'timezone' => (string) ($draft['localization']['timezone'] ?? $preferences['timezone'] ?? 'Asia/Seoul'),
            'timezoneOptions' => \DateTimeZone::listIdentifiers(),
            'notificationSettings' => $draft['notifications'] ?? $this->notificationService->settings($userId),
            'hasLocalizationDraft' => isset($draft['localization']),
            'hasNotificationDraft' => isset($draft['notifications']),
            'notificationSyncPayload' => !empty($_SESSION['notification_sync_settings'])
                ? $this->notificationService->buildSettingsSyncPayload($userId)
                : [],
            'flashSuccess' => $_SESSION['flash_success'] ?? null,
            'errors' => $_SESSION['errors'] ?? [],
            'pageStyles' => ['/assets/css/pages/settings.css?v=' . filemtime(dirname(__DIR__, 2) . '/public/assets/css/pages/settings.css')],
            'pageScripts' => ['/assets/js/components/time-picker.js?v=' . filemtime(dirname(__DIR__, 2) . '/public/assets/js/components/time-picker.js'), '/assets/js/components/select-sheet.js?v=' . filemtime(dirname(__DIR__, 2) . '/public/assets/js/components/select-sheet.js'), '/assets/js/pages/settings.js?v=' . filemtime(dirname(__DIR__, 2) . '/public/assets/js/pages/settings.js')],
        ]);

        unset($_SESSION['flash_success'], $_SESSION['errors'], $_SESSION['notification_sync_settings'], $_SESSION['settings_draft']);
    }

    public function updateTheme(): void
    {
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            if ($this->expectsJson()) {
                $this->jsonResponse(['ok' => false, 'message' => '요청이 만료되었습니다. 다시 시도해주세요.'], 403);
            }
            $this->redirectWithErrors('/settings', ['general' => '요청이 만료되었습니다. 다시 시도해주세요.']);
        }

        $theme = (string) ($_POST['theme'] ?? 'light');
        $theme = $theme === 'dark' ? 'dark' : 'light';
        $userId = (int) ($_SESSION['user_id'] ?? 0);

        if ($userId <= 0) {
            if ($this->expectsJson()) {
                $this->jsonResponse(['ok' => false, 'message' => '로그인이 필요합니다.'], 401);
            }
            $this->redirectWithErrors('/settings', ['general' => '로그인이 필요합니다.']);
        }

        (new UserPreferenceRepository())->updateTheme($userId, $theme);
        $_SESSION['theme_preference'] = $theme;

        if ($this->expectsJson()) {
            $this->jsonResponse(['ok' => true, 'theme' => $theme]);
        }

        $_SESSION['flash_success'] = '화면 모드를 저장했습니다.';

        $this->redirect('/settings');
    }

    public function updateLocalization(): void
    {
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $this->redirectWithErrors('/settings', ['general' => '요청이 만료되었습니다. 다시 시도해주세요.']);
        }

        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $locale = (string) ($_POST['locale'] ?? 'ko');
        $timezone = (string) ($_POST['timezone'] ?? 'Asia/Seoul');
        $errors = [];

        if (!in_array($locale, I18n::supportedLocales(), true)) {
            $errors['locale'] = t('settings.invalid_locale');
        }
        if (!in_array($timezone, \DateTimeZone::listIdentifiers(), true)) {
            $errors['timezone'] = t('settings.invalid_timezone');
        }
        if ($userId <= 0) {
            $errors['general'] = '로그인이 필요합니다.';
        }
        if ($errors !== []) {
            $current = (new UserPreferenceRepository())->get($userId);
            $_SESSION['settings_draft']['localization'] = [
                'locale' => isset($errors['locale']) ? ($current['locale'] ?? 'ko') : $locale,
                'timezone' => isset($errors['timezone']) ? ($current['timezone'] ?? 'Asia/Seoul') : $timezone,
            ];
            $this->redirectWithErrors('/settings', $errors);
        }

        (new UserPreferenceRepository())->updateLocaleAndTimezone($userId, $locale, $timezone);
        unset($_SESSION['settings_draft']['localization']);
        $_SESSION['locale_preference'] = $locale;
        $_SESSION['timezone_preference'] = $timezone;
        date_default_timezone_set($timezone);
        $_SESSION['notification_sync_settings'] = true;
        $_SESSION['flash_success'] = t('settings.saved_preferences');

        $this->redirect('/settings');
    }

    public function updateNotifications(): void
    {
        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $this->redirectWithErrors('/settings', ['general' => '요청이 만료되었습니다. 다시 시도해주세요.']);
        }

        $userId = (int) ($_SESSION['user_id'] ?? 0);
        if ($userId <= 0) {
            $this->redirectWithErrors('/settings', ['general' => '로그인이 필요합니다.']);
        }

        $validation = $this->notificationService->validateSettings(
            $_POST,
            $this->notificationService->settings($userId)
        );

        if (!$validation['ok']) {
            $_SESSION['settings_draft']['notifications'] = $validation['data'];
            $this->redirectWithErrors('/settings', $validation['errors']);
        }

        $this->notificationService->updateSettings($userId, $validation['data']);
        unset($_SESSION['settings_draft']['notifications']);
        $_SESSION['notification_sync_settings'] = true;
        $_SESSION['flash_success'] = '알림 설정을 저장했습니다.';

        $this->redirect('/settings');
    }

    public function notificationGuide(): void
    {
        $this->render('pages/notification_guide');
    }

    public function privacyPolicy(): void
    {
        $this->render('pages/privacy_policy');
    }

    public function terms(): void
    {
        $this->render('pages/terms');
    }

    public function contact(): void
    {
        $appConfig = require __DIR__ . '/../../config/app.php';

        $this->render('pages/contact', [
            'supportEmail' => $appConfig['support_email'],
        ]);
    }

    public function showWithdraw(): void
    {
        $this->render('pages/withdraw', [
            'errors' => $_SESSION['errors'] ?? [],
            'csrfToken' => Csrf::token(),
        ]);

        unset($_SESSION['errors']);
    }

    public function withdraw(): void
    {
        $errors = [];

        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $errors['csrf'] = '잘못된 요청입니다. 다시 시도해 주세요.';
        }

        $confirmed = isset($_POST['confirm_withdraw']) && $_POST['confirm_withdraw'] === '1';
        if (!$confirmed) {
            $errors['confirm'] = '탈퇴 동의를 체크해 주세요.';
        }

        if ($errors !== []) {
            $this->redirectWithErrors('/withdraw', $errors);
        }

        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $userModel = new User();
        if ($userId <= 0 || !$userModel->deactivateById($userId)) {
            $this->redirectWithErrors('/withdraw', ['general' => '탈퇴 처리 중 오류가 발생했습니다.']);
        }

        $_SESSION['flash_success'] = '계정이 비활성화되었습니다. 문의가 필요하면 지원 이메일로 연락해 주세요.';

        $this->rememberMeService->clearTokenFromCookie();
        $this->destroySession();
        $this->redirect('/login');
    }

    private function validateRegisterInput(
        string $email,
        string $password,
        string $passwordConfirm,
        string $nickname,
        bool $termsAgreed,
        bool $isGoogleRegistration
    ): array {
        $errors = [];

        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $errors['csrf'] = '잘못된 요청입니다. 다시 시도해 주세요.';
        }

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = '유효한 이메일을 입력해 주세요.';
        }

        if (!$isGoogleRegistration && mb_strlen($password) < 8) {
            $errors['password'] = '비밀번호는 최소 8자 이상이어야 합니다.';
        }

        if (!$isGoogleRegistration && $password !== $passwordConfirm) {
            $errors['password_confirm'] = '비밀번호 확인이 일치하지 않습니다.';
        }

        if ($nickname === '' || mb_strlen($nickname) < 2 || mb_strlen($nickname) > 50) {
            $errors['nickname'] = '닉네임은 2~50자로 입력해 주세요.';
        }

        if (!$termsAgreed) {
            $errors['terms_agreed'] = '회원가입 약관에 동의해 주세요.';
        }

        return $errors;
    }

    private function getPendingGoogleRegistration(): ?array
    {
        $registration = $_SESSION['pending_google_registration'] ?? null;
        if (!is_array($registration)
            || ($registration['provider_user_id'] ?? '') === ''
            || ($registration['email'] ?? '') === ''
            || (int) ($registration['expires_at'] ?? 0) < time()
        ) {
            unset($_SESSION['pending_google_registration']);
            return null;
        }

        return $registration;
    }

    private function getRecentLoginMethod(): ?string
    {
        $method = $_COOKIE[self::RECENT_LOGIN_COOKIE] ?? null;
        if (!is_string($method)) {
            return null;
        }

        return in_array($method, ['google', 'password'], true) ? $method : null;
    }

    private function setRecentLoginMethodCookie(string $method): void
    {
        if (!in_array($method, ['google', 'password'], true)) {
            return;
        }

        setcookie(self::RECENT_LOGIN_COOKIE, $method, [
            'expires' => time() + (60 * 60 * 24 * 30),
            'path' => '/',
            'secure' => RequestSecurity::secureRequest(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private function setAuthenticatedUserSession(array $user): void
    {
        $_SESSION['user_id'] = (int) $user['id'];
        $state = (new User())->sessionState((int) $user['id']);
        if ($state === null || (int) $state['is_active'] !== 1 || !isset($user['session_version'])
            || (int) $user['session_version'] !== (int) $state['session_version']) {
            $this->destroySession();
            $this->redirect('/login');
        }
        $_SESSION['session_version'] = (int) $state['session_version'];
        $_SESSION['user_nickname'] = (string) ($user['nickname'] ?? '');
        $_SESSION['user_email'] = (string) ($user['email'] ?? '');
        $preferences = (new UserPreferenceRepository())->get((int) $user['id']);
        $_SESSION['theme_preference'] = (string) ($preferences['theme'] ?? 'light') === 'dark' ? 'dark' : 'light';
        $_SESSION['locale_preference'] = I18n::normalizeLocale((string) ($preferences['locale'] ?? 'ko'));
        $timezone = (string) ($preferences['timezone'] ?? 'Asia/Seoul');
        $_SESSION['timezone_preference'] = in_array($timezone, \DateTimeZone::listIdentifiers(), true)
            ? $timezone
            : 'Asia/Seoul';
    }

    private function currentTheme(): string
    {
        $theme = (string) ($_SESSION['theme_preference'] ?? '');
        if (in_array($theme, ['light', 'dark'], true)) {
            return $theme;
        }

        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $theme = $userId > 0 ? $this->loadTheme($userId) : 'light';
        $_SESSION['theme_preference'] = $theme;

        return $theme;
    }

    private function loadTheme(int $userId): string
    {
        $preferences = (new UserPreferenceRepository())->get($userId);
        $theme = (string) ($preferences['theme'] ?? 'light');

        return $theme === 'dark' ? 'dark' : 'light';
    }

    private function validateLoginInput(string $email, string $password): array
    {
        $errors = [];

        if (!Csrf::verify($_POST['_csrf_token'] ?? null)) {
            $errors['csrf'] = '잘못된 요청입니다. 다시 시도해 주세요.';
        }

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = '유효한 이메일을 입력해 주세요.';
        }

        if ($password === '') {
            $errors['password'] = '비밀번호를 입력해 주세요.';
        }

        return $errors;
    }

    private function render(string $viewPath, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        require __DIR__ . '/../Views/' . $viewPath . '.php';
    }

    private function expectsJson(): bool
    {
        $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
        $requestedWith = (string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');

        return stripos($accept, 'application/json') !== false || strtolower($requestedWith) === 'xmlhttprequest';
    }

    /** @param array<string, mixed> $payload */
    private function jsonResponse(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function redirectWithErrors(string $path, array $errors, array $old = []): void
    {
        $_SESSION['errors'] = $errors;
        if ($old !== []) {
            $_SESSION['old'] = $old;
        }

        $this->redirect($path);
    }

    private function redirect(string $path): void
    {
        header('Location: ' . $path);
        exit;
    }

    private function destroySession(): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                (bool) $params['secure'],
                (bool) $params['httponly']
            );
        }

        session_destroy();
    }
}
