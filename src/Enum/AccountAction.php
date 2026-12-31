<?php

declare(strict_types=1);

namespace App\Enum;

use App\Entity\User;

/**
 * Les gestes d'un administrateur sur l'état d'un compte.
 */
enum AccountAction: string
{
    case Disable = 'disable';
    case Enable = 'enable';
    case Lock = 'lock';
    case Unlock = 'unlock';

    public function applyTo(User $user): void
    {
        match ($this) {
            self::Disable => $user->setIsActive(false),
            self::Enable => $user->setIsActive(true),
            self::Lock => $user->lock(),
            self::Unlock => $user->unlock(),
        };
    }

    public function done(): string
    {
        return match ($this) {
            self::Disable => 'Le compte est désactivé.',
            self::Enable => 'Le compte est réactivé.',
            self::Lock => 'Le compte est verrouillé.',
            self::Unlock => 'Le compte est déverrouillé.',
        };
    }
}
