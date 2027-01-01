<?php

declare(strict_types=1);

namespace App\Site;

use App\Entity\Site;
use App\Repository\SiteCheckRepository;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * La disponibilité de chaque site, en 30 tranches de 24 heures.
 *
 * Le tableau de bord la demande toutes les cinq secondes, mais elle ne change qu'après un contrôle : elle est gardée jusque-là.
 */
final class SiteDays
{
    public const DAYS = 30;
    private const DAY = 86400;
    /**
     * Sans nouveau contrôle, le temps avance quand même : on recalcule au moins aussi souvent.
     */
    private const MAX_AGE = 300;

    public function __construct(
        private readonly SiteCheckRepository $checkRepository,
        #[Autowire(service: 'cache.site_days')]
        private readonly CacheItemPoolInterface $cache,
    ) {
    }

    /**
     * @param list<Site> $sites
     *
     * @return array<int, list<Availability>> par numéro de site, la tranche la plus ancienne d'abord
     */
    public function of(array $sites, int $now): array
    {
        if ([] === $sites) {
            return [];
        }

        $state = array_map(static fn (Site $site): array => [$site->getId(), $site->getWatchedSince(), $site->getLastCheckedAt()], $sites);
        $item = $this->cache->getItem(hash('xxh128', serialize($state)));
        $kept = $item->isHit() ? $item->get() : null;
        if (!\is_array($kept) || $kept['at'] > $now || $now - $kept['at'] > self::MAX_AGE) {
            $kept = ['at' => $now, 'slices' => $this->checkRepository->dailyAvailability($now, self::DAYS)];
            $this->cache->save($item->set($kept)->expiresAfter(self::MAX_AGE));
        }

        $start = $kept['at'] - self::DAYS * self::DAY;
        $days = [];
        foreach ($sites as $site) {
            $slices = $kept['slices'][$site->getId()] ?? [];
            $days[(int) $site->getId()] = array_map(static function (int $day) use ($slices, $site, $start): Availability {
                $watched = min(self::DAY, max(0, $start + ($day + 1) * self::DAY - $site->getWatchedSince()));

                return new Availability($slices[$day]['up'] ?? 0, $slices[$day]['down'] ?? 0, $watched);
            }, range(0, self::DAYS - 1));
        }

        return $days;
    }
}
