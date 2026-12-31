<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Les états écrits par server/service-status.sh. Toute autre valeur fait refuser le fichier.
 */
enum ServiceState: string
{
    case Running = 'running';
    case Starting = 'starting';
    case Degraded = 'degraded';
    case Stopped = 'stopped';
    case Failed = 'failed';
    case Missing = 'missing';
    case Unknown = 'unknown';

    public function label(): string
    {
        return match ($this) {
            self::Running => 'En marche',
            self::Starting => 'Démarre ou redémarre',
            self::Degraded => 'En marche, mais en mauvaise santé',
            self::Stopped => 'Arrêté',
            self::Failed => 'En échec',
            self::Missing => 'Introuvable',
            self::Unknown => 'État inconnu',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Running => 'ok',
            self::Starting, self::Unknown => 'warning',
            self::Degraded, self::Stopped, self::Failed, self::Missing => 'danger',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Running => 'fa-circle-check',
            self::Starting => 'fa-hourglass-half',
            self::Degraded => 'fa-triangle-exclamation',
            self::Stopped => 'fa-circle-stop',
            self::Failed => 'fa-circle-xmark',
            self::Missing, self::Unknown => 'fa-circle-question',
        };
    }
}
