<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Les gestes d'un administrateur sur le suivi d'un site. Aucun n'efface de données.
 */
enum SiteAction: string
{
    case Pause = 'pause';
    case Resume = 'resume';
    case Archive = 'archive';
    case Restore = 'restore';

    public function label(): string
    {
        return match ($this) {
            self::Pause => 'Mettre en pause',
            self::Resume => 'Reprendre le suivi',
            self::Archive => 'Archiver le site',
            self::Restore => 'Remettre dans la liste',
        };
    }

    public function done(): string
    {
        return match ($this) {
            self::Pause => 'Le suivi est en pause : le site n\'est plus contrôlé.',
            self::Resume => 'Le suivi reprend au prochain contrôle.',
            self::Archive => 'Le site est archivé. Ses résultats restent gardés 30 jours.',
            self::Restore => 'Le site est de nouveau dans la liste.',
        };
    }
}
