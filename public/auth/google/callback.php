<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Core\RequestSecurity;

require_once __DIR__ . '/../../../config/bootstrap.php';

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'domain' => '',
    'secure' => RequestSecurity::secureRequest(),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }

    $relativeClass = substr($class, strlen($prefix));
    $file = __DIR__ . '/../../../app/' . str_replace('\\', '/', $relativeClass) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require __DIR__ . '/../../../app/Core/helpers.php';

$authController = new AuthController();
$authController->handleGoogleCallback();
