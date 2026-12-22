<?php

declare(strict_types=1);

namespace App\Core;

use PDOException;
use Throwable;

final class SecurityLog
{
    public static function exceptionDetails(Throwable $exception): string
    {
        if ($exception instanceof PDOException) {
            $state = (string) $exception->getCode();
            return ' (database error' . (preg_match('/^[A-Z0-9]{5}$/D', $state) === 1 ? ', SQLSTATE ' . $state : '') . ')';
        }

        return ' (application error)';
    }
}
