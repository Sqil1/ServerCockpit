<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Site\SiteAddressGuard;
use App\Site\SiteAddressGuardInterface;
use App\Site\SiteTarget;

/**
 * Laisse passer le seul faux site des tests. Toute autre adresse suit les vraies règles.
 */
final class LocalSiteGuard implements SiteAddressGuardInterface
{
    public const HOST = 'faux-site.example';

    private readonly SiteAddressGuard $realGuard;

    public function __construct(private readonly int $port, ?SiteAddressGuard $realGuard = null)
    {
        $this->realGuard = $realGuard ?? new SiteAddressGuard(new FakeHostResolver());
    }

    public function check(string $url): SiteTarget
    {
        if (!str_contains($url, '@') && self::HOST === parse_url($url, \PHP_URL_HOST) && $this->port === parse_url($url, \PHP_URL_PORT)) {
            return new SiteTarget($url, self::HOST, '127.0.0.1');
        }

        return $this->realGuard->check($url);
    }
}
