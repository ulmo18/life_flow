<?php

declare(strict_types=1);

namespace App\Services;

final class GoogleOAuthService
{
    private array $config;

    public function __construct()
    {
        $this->config = require __DIR__ . '/../../config/google.php';
    }

    public function isConfigured(): bool
    {
        return $this->config['client_id'] !== ''
            && $this->config['client_secret'] !== ''
            && $this->config['redirect_uri'] !== '';
    }

    public function createState(): string
    {
        return bin2hex(random_bytes(24));
    }

    public function getAuthorizationUrl(string $state): string
    {
        $query = http_build_query([
            'client_id' => $this->config['client_id'],
            'redirect_uri' => $this->config['redirect_uri'],
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'access_type' => 'online',
            'prompt' => 'select_account',
        ]);

        return 'https://accounts.google.com/o/oauth2/v2/auth?' . $query;
    }

    public function fetchUserByCode(string $code): ?array
    {
        if (!function_exists('curl_init')) {
            error_log('[google_oauth] PHP cURL unavailable');
            return null;
        }

        $tokenResponse = $this->requestJson('token', 'https://oauth2.googleapis.com/token', [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_POSTFIELDS => http_build_query([
                'code' => $code,
                'client_id' => $this->config['client_id'],
                'client_secret' => $this->config['client_secret'],
                'redirect_uri' => $this->config['redirect_uri'],
                'grant_type' => 'authorization_code',
            ]),
        ]);

        if ($tokenResponse === null) {
            return null;
        }

        if (!is_string($tokenResponse['access_token'] ?? null) || $tokenResponse['access_token'] === '') {
            error_log('[google_oauth] token response missing access token');
            return null;
        }

        $userInfo = $this->requestJson('userinfo', 'https://openidconnect.googleapis.com/v1/userinfo', [
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer ' . $tokenResponse['access_token']],
        ]);

        if (!is_array($userInfo)) {
            return null;
        }

        return [
            'provider_user_id' => (string) ($userInfo['sub'] ?? ''),
            'email' => (string) ($userInfo['email'] ?? ''),
            'email_verified' => (bool) ($userInfo['email_verified'] ?? false),
            'name' => (string) ($userInfo['name'] ?? ''),
        ];
    }

    private function requestJson(string $endpoint, string $url, array $options): ?array
    {
        $handle = curl_init($url);
        if ($handle === false || !curl_setopt_array($handle, $options + [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ])) {
            error_log("[google_oauth] {$endpoint} endpoint cURL setup failed");
            return null;
        }

        $response = curl_exec($handle);
        if (!is_string($response)) {
            $errorNumber = curl_errno($handle);
            error_log("[google_oauth] {$endpoint} endpoint cURL error {$errorNumber}");
            return null;
        }

        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $decoded = json_decode($response, true);
        if ($status < 200 || $status >= 300) {
            $error = $decoded['error'] ?? null;
            $knownErrors = ['invalid_client', 'invalid_grant', 'invalid_request', 'invalid_token',
                'redirect_uri_mismatch', 'insufficient_scope', 'unauthorized_client'];
            $detail = in_array($error, $knownErrors, true) ? " ({$error})" : '';
            error_log("[google_oauth] {$endpoint} endpoint HTTP {$status}{$detail}");
            return null;
        }

        if (!is_array($decoded)) {
            error_log("[google_oauth] {$endpoint} endpoint returned invalid JSON");
            return null;
        }

        return $decoded;
    }
}
