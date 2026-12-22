<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LoginRateLimitRepository;

final class LoginRateLimitService
{
    private const WINDOW_SECONDS = 900;
    private LoginRateLimitRepository $repository;

    public function __construct() { $this->repository = new LoginRateLimitRepository(); }

    private function keys(string $email, string $ip): array
    {
        $email = strtolower(trim($email));
        $ip = filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : 'unknown';
        return [hash('sha256', 'account:' . $email), hash('sha256', 'pair:' . $email . '|' . $ip), hash('sha256', 'ip:' . $ip)];
    }

    public function allowAttempt(string $email, string $ip, ?int $now = null): bool
    {
        $now ??= time();
        [$account, $pair, $address] = $this->keys($email, $ip);
        $accountCount = $this->repository->increment($account, $now, self::WINDOW_SECONDS);
        $pairCount = $this->repository->increment($pair, $now, self::WINDOW_SECONDS);
        $addressCount = $this->repository->increment($address, $now, self::WINDOW_SECONDS);
        if (random_int(1, 100) === 1) $this->repository->removeBefore($now - 86400);
        return $accountCount <= 10 && $pairCount <= 5 && $addressCount <= 100;
    }

    public function clearSuccessfulLogin(string $email, string $ip): void
    {
        [$account, $pair] = $this->keys($email, $ip);
        $this->repository->clear($account, $pair);
    }
}
