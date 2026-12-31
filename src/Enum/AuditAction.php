<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Ce que le journal d'audit sait noter.
 */
enum AuditAction: string
{
    case Create = 'CREATE';
    case Update = 'UPDATE';
    case Delete = 'DELETE';
    case Login = 'LOGIN';
    case LoginFailed = 'LOGIN_FAILED';
    case Logout = 'LOGOUT';
    case PageView = 'PAGE_VIEW';
    case Purge = 'PURGE';
}
