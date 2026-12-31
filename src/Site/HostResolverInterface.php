<?php

declare(strict_types=1);

namespace App\Site;

interface HostResolverInterface
{
    /**
     * @return list<string> toutes les adresses IP du nom, IPv4 d'abord ; vide si le nom est inconnu
     */
    public function resolve(string $host): array;
}
