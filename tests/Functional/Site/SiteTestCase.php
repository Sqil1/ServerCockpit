<?php

declare(strict_types=1);

namespace App\Tests\Functional\Site;

use App\Entity\Site;
use App\Tests\Support\FunctionalTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

abstract class SiteTestCase extends FunctionalTestCase
{
    use ClockSensitiveTrait;

    // Un instant fixe, loin d'un changement d'heure.
    protected const NOW = 1_800_000_000;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('@'.self::NOW);
    }

    protected function createSite(string $name = 'Site fictif', string $url = 'https://site-fictif.example/', int $watchedSince = self::NOW - 40 * 86400): Site
    {
        $site = (new Site($watchedSince))->setName($name)->setUrl($url, $watchedSince);
        $this->entityManager()->persist($site);
        $this->entityManager()->flush();

        return $site;
    }

    /**
     * @param array<int, bool> $checks instant => réponse correcte
     */
    protected function addChecks(Site $site, array $checks): void
    {
        foreach (array_chunk($checks, 1000, true) as $chunk) {
            $rows = [];
            foreach ($chunk as $at => $ok) {
                $rows[] = \sprintf('(%d, %d, %s, %s, 100, %s)', $site->getId(), $at, $ok ? 'true' : 'false', $ok ? 200 : 500, $ok ? 'NULL' : "'wrong_status'");
            }
            $this->entityManager()->getConnection()->executeStatement('INSERT INTO site_check (site_id, checked_at, is_ok, status_code, duration_ms, failure) VALUES '.implode(',', $rows));
        }
    }

    /**
     * @param array<string, int|string|null> $values
     */
    protected function storeResult(Site $site, array $values): void
    {
        $this->entityManager()->getConnection()->update('site', $values, ['id' => $site->getId()]);
        $this->entityManager()->clear();
    }
}
