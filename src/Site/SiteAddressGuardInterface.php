<?php

declare(strict_types=1);

namespace App\Site;

use App\Exception\RefusedAddressException;

interface SiteAddressGuardInterface
{
    /**
     * À rappeler pour chaque demande et chaque redirection : un nom de domaine peut changer d'adresse.
     *
     * @throws RefusedAddressException
     */
    public function check(string $url): SiteTarget;
}
