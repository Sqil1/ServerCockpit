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

    /**
     * Assez court pour la façade d'un tiroir : un texte coupé pourrait dire le contraire.
     */
    public function shortLabel(): string
    {
        return match ($this) {
            self::Starting => 'Démarre',
            self::Degraded => 'Mauvaise santé',
            default => $this->label(),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Running => 'ok',
            self::Starting => 'warning',
            self::Unknown => 'unknown',
            self::Degraded, self::Stopped, self::Failed, self::Missing => 'danger',
        };
    }

    /**
     * L'état dans une phrase : « exemple-base arrêté ».
     */
    public function titleFor(string $name): string
    {
        return match ($this) {
            self::Running => $name.' en marche',
            self::Starting => $name.' démarre ou redémarre',
            self::Degraded => $name.' en mauvaise santé',
            self::Stopped => $name.' arrêté',
            self::Failed => $name.' en échec',
            self::Missing => $name.' introuvable',
            self::Unknown => $name.' : état inconnu',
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
