<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/Core/RequestSecurity.php';

use App\Core\RequestSecurity;

$cases = [
    [['HTTPS' => 'on'], '', true],
    [['HTTPS' => '1'], '', true],
    [['HTTPS' => 'off'], '', false],
    [['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_PROTO' => 'https'], '', false],
    [['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_PROTO' => 'https'], '127.0.0.1', true],
    [['REMOTE_ADDR' => '127.0.0.2', 'HTTP_X_FORWARDED_PROTO' => 'https'], '127.0.0.1', false],
    [['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_PROTO' => 'https,http'], '127.0.0.1', false],
    [['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_PROTO' => 'https'], '127.0.0.0/8', false],
    [['REMOTE_ADDR' => '::1', 'HTTP_X_FORWARDED_PROTO' => 'https'], '::1', true],
    [['REMOTE_ADDR' => 'invalid', 'HTTP_X_FORWARDED_PROTO' => 'https'], 'invalid', false],
];

foreach ($cases as $i => [$server, $trusted, $expected]) {
    if (RequestSecurity::isSecure($server, $trusted) !== $expected) {
        fwrite(STDERR, "Request security case {$i} failed\n");
        exit(1);
    }
}
echo "Request security cases passed: " . count($cases) . "\n";
