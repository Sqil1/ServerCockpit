<?php

declare(strict_types=1);

namespace App\Site;

final class DnsHostResolver implements HostResolverInterface
{
    public function __construct()
    {
        // Un serveur de noms muet ne doit pas bloquer le contrôle : deux essais de deux secondes.
        putenv('RES_OPTIONS=timeout:2 attempts:2');
    }

    public function resolve(string $host): array
    {
        $addresses = gethostbynamel($host) ?: [];
        foreach (@dns_get_record($host, \DNS_AAAA) ?: [] as $record) {
            $addresses[] = $record['ipv6'];
        }

        return array_values(array_unique($addresses));
    }
}
