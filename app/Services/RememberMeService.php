<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\RememberToken;
use App\Models\User;
use App\Models\UserPreferenceRepository;
use App\Core\I18n;
use App\Core\RequestSecurity;
use DateInterval;
use DateTimeImmutable;

final class RememberMeService
{
    private const COOKIE_NAME = 'lf_remember';
    private const EXPIRY_DAYS = 30;

    private RememberToken $rememberTokenModel;
    private User $userModel;

    public function __construct()
    {
        $this->rememberTokenModel = new RememberToken();
        $this->userModel = new User();
    }

    public function issueToken(int $userId): void
    {
        $selector = bin2hex(random_bytes(9));
        $validator = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $validator);
        $expiresAt = (new DateTimeImmutable('now'))->add(new DateInterval('P' . self::EXPIRY_DAYS . 'D'));

        $created = $this->rememberTokenModel->create(
            $userId,
            $selector,
            $tokenHash,
            $expiresAt->format('Y-m-d H:i:s'),
            (int) ($_SESSION['session_version'] ?? -1)
        );

        if ($created) {
            $this->setCookie($selector . ':' . $validator, $expiresAt->getTimestamp());
        } else {
            $this->expireCookie();
        }
    }

    public function clearTokenFromCookie(): void
    {
        $cookieValue = $_COOKIE[self::COOKIE_NAME] ?? null;
        if (!is_string($cookieValue) || strpos($cookieValue, ':') === false) {
            $this->expireCookie();
            return;
        }

        [$selector, $validator] = explode(':', $cookieValue, 2);
        if ($selector !== '' && $validator !== '') {
            $this->rememberTokenModel->deleteIfMatches($selector, hash('sha256', $validator));
        }

        $this->expireCookie();
    }

    public function autoLoginFromCookie(): bool
    {
        if (isset($_SESSION['user_id'])) {
            return true;
        }

        $cookieValue = $_COOKIE[self::COOKIE_NAME] ?? null;
        if (!is_string($cookieValue) || strpos($cookieValue, ':') === false) {
            return false;
        }

        [$selector, $validator] = explode(':', $cookieValue, 2);
        if ($selector === '' || $validator === '') {
            $this->expireCookie();
            return false;
        }

        $tokenRow = $this->rememberTokenModel->findBySelector($selector);
        if ($tokenRow === null) {
            // A concurrent request may already have rotated this cookie.
            return false;
        }

        $tokenHash = hash('sha256', $validator);
        $isExpired = strtotime((string) $tokenRow['expires_at']) <= time();
        $isValid = hash_equals((string) $tokenRow['token_hash'], $tokenHash);

        if ($isExpired || !$isValid) {
            if ($isValid) $this->rememberTokenModel->deleteIfMatches($selector, $tokenHash);
            $this->expireCookie();
            return false;
        }

        $user = $this->userModel->findById((int) $tokenRow['user_id']);
        if ($user === null || (int) $user['is_active'] !== 1) {
            $this->rememberTokenModel->deleteIfMatches($selector, $tokenHash);
            $this->expireCookie();
            return false;
        }

        $newSelector = bin2hex(random_bytes(9));
        $newValidator = bin2hex(random_bytes(32));
        $now = new DateTimeImmutable('now');
        $expiresAt = $now->add(new DateInterval('P' . self::EXPIRY_DAYS . 'D'));
        if (!$this->rememberTokenModel->consumeAndReplace((int) $user['id'], (int) $user['session_version'], $selector, $tokenHash, $now->format('Y-m-d H:i:s'), $newSelector, hash('sha256', $newValidator), $expiresAt->format('Y-m-d H:i:s'))) {
            return false;
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['session_version'] = (int) $user['session_version'];
        $_SESSION['user_nickname'] = (string) ($user['nickname'] ?? '');
        $_SESSION['user_email'] = (string) ($user['email'] ?? '');
        $preferences = (new UserPreferenceRepository())->get((int) $user['id']);
        $_SESSION['theme_preference'] = (string) ($preferences['theme'] ?? 'light') === 'dark' ? 'dark' : 'light';
        $_SESSION['locale_preference'] = I18n::normalizeLocale((string) ($preferences['locale'] ?? 'ko'));
        $timezone = (string) ($preferences['timezone'] ?? 'Asia/Seoul');
        $_SESSION['timezone_preference'] = in_array($timezone, \DateTimeZone::listIdentifiers(), true)
            ? $timezone
            : 'Asia/Seoul';

        $this->setCookie($newSelector . ':' . $newValidator, $expiresAt->getTimestamp());

        return true;
    }

    private function setCookie(string $value, int $expiresAt): void
    {
        setcookie(self::COOKIE_NAME, $value, [
            'expires' => $expiresAt,
            'path' => '/',
            'secure' => RequestSecurity::secureRequest(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private function expireCookie(): void
    {
        setcookie(self::COOKIE_NAME, '', [
            'expires' => time() - 3600,
            'path' => '/',
            'secure' => RequestSecurity::secureRequest(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}
