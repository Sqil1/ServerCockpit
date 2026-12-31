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

    public function label(): string
    {
        return match ($this) {
            self::Create => 'Création',
            self::Update => 'Modification',
            self::Delete => 'Suppression',
            self::Login => 'Connexion',
            self::LoginFailed => 'Connexion refusée',
            self::Logout => 'Déconnexion',
            self::PageView => 'Page vue',
            self::Purge => 'Nettoyage du journal',
        };
    }

    /**
     * Une ancienne ligne peut porter une action que l'application ne connaît plus.
     */
    public static function labelOf(?string $action): string
    {
        return self::tryFrom((string) $action)?->label() ?? (string) $action;
    }
}
