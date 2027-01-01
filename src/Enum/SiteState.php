<?php

declare(strict_types=1);

namespace App\Enum;

enum SiteState: string
{
    case Online = 'online';
    case Slow = 'slow';
    case Offline = 'offline';
    case NeverChecked = 'never_checked';
    case Stale = 'stale';
    case Paused = 'paused';

    public function label(): string
    {
        return match ($this) {
            self::Online => 'En ligne',
            self::Slow => 'Lent',
            self::Offline => 'Hors ligne',
            self::NeverChecked => 'Jamais contrôlé',
            self::Stale => 'Contrôle trop ancien',
            self::Paused => 'En pause',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Online => 'ok',
            self::Slow, self::Stale => 'warning',
            self::Offline => 'danger',
            self::NeverChecked, self::Paused => 'neutral',
        };
    }

    /**
     * L'état dans une phrase : « Boutique hors ligne ».
     */
    public function titleFor(string $name): string
    {
        return match ($this) {
            self::Online => $name.' en ligne',
            self::Slow => $name.' répond lentement',
            self::Offline => $name.' hors ligne',
            self::NeverChecked => $name.' jamais contrôlé',
            self::Stale => $name.' : contrôle trop ancien',
            self::Paused => $name.' en pause',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Online => 'fa-circle-check',
            self::Slow => 'fa-hourglass-half',
            self::Offline => 'fa-circle-xmark',
            self::NeverChecked, self::Stale => 'fa-circle-question',
            self::Paused => 'fa-circle-pause',
        };
    }
}
