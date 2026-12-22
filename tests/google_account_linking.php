<?php
declare(strict_types=1);

namespace App\Models {
    final class User {
        public function findByEmail(string $email): ?array { return in_array($GLOBALS['scenario'], ['existing', 'inactive'], true) ? ['id' => 7, 'is_active' => $GLOBALS['scenario'] === 'existing' ? 1 : 0] : null; }
        public function findById(int $id): ?array { return ['id' => $id, 'is_active' => 1, 'session_version' => 0]; }
        public function sessionState(int $id): ?array { return ['is_active' => 1, 'session_version' => 0]; }
    }
    final class SocialAccount {
        public function findByProviderAndProviderUserId(string $provider, string $id): ?array { return $GLOBALS['scenario'] === 'linked' ? ['user_id' => 7] : null; }
        public function create(...$args): bool { $GLOBALS['created'] = true; return true; }
    }
    final class UserPreferenceRepository { public function get(int $id): array { return []; } }
}
namespace App\Services {
    final class GoogleOAuthService {
        public function fetchUserByCode(string $code): ?array { return ['provider_user_id' => 'google-id', 'email' => 'test@example.test', 'email_verified' => true, 'name' => 'Test']; }
    }
    final class RememberMeService {}
    final class NotificationService {}
}
namespace App\Core {
    final class I18n { public static function normalizeLocale(string $locale): string { return $locale; } }
    final class RequestSecurity { public static function secureRequest(): bool { return false; } }
}
namespace {
    if (isset($argv[1])) {
        $GLOBALS['scenario'] = $argv[1];
        $GLOBALS['created'] = false;
        session_start();
        $_SESSION['google_oauth_state'] = 'test-state';
        $_GET = ['state' => 'test-state', 'code' => 'test-code'];
        register_shutdown_function(static function (): void {
            echo json_encode(['created' => $GLOBALS['created'], 'user_id' => $_SESSION['user_id'] ?? null, 'pending' => isset($_SESSION['pending_google_registration']), 'error' => isset($_SESSION['errors']['general'])]);
        });
        require __DIR__ . '/../app/Controllers/AuthController.php';
        (new \App\Controllers\AuthController())->handleGoogleCallback();
        exit;
    }

    foreach (['existing', 'inactive', 'new', 'linked'] as $scenario) {
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($scenario);
        exec($command, $output, $status);
        $result = json_decode(implode("\n", $output), true);
        $output = [];
        $expected = match ($scenario) {
            'existing', 'inactive' => ['created' => false, 'user_id' => null, 'pending' => false, 'error' => true],
            'new' => ['created' => false, 'user_id' => null, 'pending' => true, 'error' => false],
            'linked' => ['created' => false, 'user_id' => 7, 'pending' => false, 'error' => false],
        };
        if ($status !== 0 || $result !== $expected) {
            fwrite(STDERR, "FAIL {$scenario}: " . json_encode($result) . "\n");
            exit(1);
        }
    }
    echo "PASS Google existing, inactive, new and previously linked account cases\n";
}
