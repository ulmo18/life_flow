<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;

final class AuthSessionService
{
    public function validate(): bool
    {
        if (!isset($_SESSION['user_id'])) return true;

        $userId = (int) $_SESSION['user_id'];
        $state = $userId > 0 ? (new User())->sessionState($userId) : null;
        if ($state !== null && (int) $state['is_active'] === 1
            && isset($_SESSION['session_version'])
            && (int) $_SESSION['session_version'] === (int) $state['session_version']) {
            return true;
        }

        (new RememberMeService())->clearTokenFromCookie();
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
        return false;
    }
}
