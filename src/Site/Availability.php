<?php

declare(strict_types=1);

namespace App\Site;

/**
 * Le temps en ligne, hors ligne et sans contrôle d'une période, en secondes.
 */
final class Availability
{
    public function __construct(
        public readonly int $up,
        public readonly int $down,
        public readonly int $period,
    ) {
    }

    /**
     * Ni en ligne ni hors ligne : personne n'a regardé.
     */
    public function unchecked(): int
    {
        return max(0, $this->period - $this->up - $this->down);
    }

    public function checked(): int
    {
        return $this->up + $this->down;
    }

    /**
     * Arrondi vers le bas : « 100 % » veut dire aucun échec.
     */
    public function percentage(): ?float
    {
        return 0 === $this->checked() ? null : floor(10000 * $this->up / $this->checked()) / 100;
    }
}
