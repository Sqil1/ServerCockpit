<?php

declare(strict_types=1);

namespace App\Site;

final class Outage
{
    /**
     * @param int|null $end         null si la panne dure encore
     * @param bool     $isUncertain des contrôles ont manqué : la durée réelle peut être plus courte
     */
    public function __construct(
        public readonly int $start,
        public readonly ?int $end,
        public readonly bool $isUncertain,
    ) {
    }
}
