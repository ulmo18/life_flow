<?php

declare(strict_types=1);

namespace App\Core;

final class RequestSecurity
{
    public static function trustedProxies(): string
    {
        return (string) (getenv('APP_TRUSTED_PROXIES') ?: ($_ENV['APP_TRUSTED_PROXIES'] ?? ''));
    }

    public static function isSecure(array $server, string $trustedProxies): bool
    {
        $https = strtolower(trim((string) ($server['HTTPS'] ?? '')));
        if (in_array($https, ['on', '1', 'true'], true)) return true;

        $remote = (string) ($server['REMOTE_ADDR'] ?? '');
        if (filter_var($remote, FILTER_VALIDATE_IP) === false) return false;
        $allowed = array_filter(array_map('trim', explode(',', $trustedProxies)), static fn(string $ip): bool => filter_var($ip, FILTER_VALIDATE_IP) !== false);
        return in_array($remote, $allowed, true)
            && strtolower(trim((string) ($server['HTTP_X_FORWARDED_PROTO'] ?? ''))) === 'https';
    }

    public static function secureRequest(): bool
    {
        return self::isSecure($_SERVER, self::trustedProxies());
    }

    public static function initialize(): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header("Content-Security-Policy: frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
        header('Cache-Control: no-store, private');

        $secure = self::secureRequest();
        $requireHttps = (string) (getenv('APP_REQUIRE_HTTPS') ?: ($_ENV['APP_REQUIRE_HTTPS'] ?? '0')) === '1';
        $enableHsts = (string) (getenv('APP_ENABLE_HSTS') ?: ($_ENV['APP_ENABLE_HSTS'] ?? '0')) === '1';
        if ($secure && $enableHsts) header('Strict-Transport-Security: max-age=31536000');
        if ($requireHttps && !$secure) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'HTTPS가 필요한 서비스입니다.';
            exit;
        }
    }
}
