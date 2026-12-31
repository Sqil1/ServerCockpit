<?php

declare(strict_types=1);

namespace App\Site;

/**
 * Une adresse vérifiée, avec la seule adresse IP à laquelle on a le droit de se connecter.
 */
final class SiteTarget
{
    public function __construct(
        public readonly string $url,
        public readonly string $host,
        public readonly string $ip,
    ) {
    }
}
