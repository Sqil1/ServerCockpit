<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Site;
use App\Entity\SiteCheck;
use App\Site\Availability;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SiteCheck>
 */
class SiteCheckRepository extends ServiceEntityRepository
{
    /**
     * Un contrôle vaut jusqu'au suivant, mais pas plus de dix minutes : après, le temps est « sans contrôle ».
     */
    public const MAX_COVERED_SECONDS = 600;

    private const PURGE_BATCH = 5000;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SiteCheck::class);
    }

    /**
     * @return array<int, Availability> par numéro de site
     */
    public function availability(int $now, int $seconds): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(<<<'SQL'
            SELECT s.id,
                   LEAST(:seconds, :now - CAST(s.watched_since AS SIGNED)) AS period,
                   COALESCE(SUM(IF(c.is_ok = 1, GREATEST(0, c.until_at - GREATEST(c.from_at, CAST(s.watched_since AS SIGNED))), 0)), 0) AS up,
                   COALESCE(SUM(IF(c.is_ok = 0, GREATEST(0, c.until_at - GREATEST(c.from_at, CAST(s.watched_since AS SIGNED))), 0)), 0) AS down
            FROM site s
            LEFT JOIN (
                SELECT site_id, is_ok,
                       CAST(checked_at AS SIGNED) AS checked_at,
                       GREATEST(CAST(checked_at AS SIGNED), :now - :seconds) AS from_at,
                       LEAST(CAST(checked_at AS SIGNED) + :covered, :now, COALESCE(LEAD(CAST(checked_at AS SIGNED)) OVER (PARTITION BY site_id ORDER BY checked_at, id), :now)) AS until_at
                FROM site_check
                WHERE checked_at > :now - :seconds - :covered AND checked_at <= :now
            ) c ON c.site_id = s.id AND c.checked_at >= CAST(s.watched_since AS SIGNED)
            GROUP BY s.id, s.watched_since
            SQL, ['now' => $now, 'seconds' => $seconds, 'covered' => self::MAX_COVERED_SECONDS], array_fill_keys(['now', 'seconds', 'covered'], \PDO::PARAM_INT));

        $availability = [];
        foreach ($rows as $row) {
            $availability[(int) $row['id']] = new Availability((int) $row['up'], (int) $row['down'], max(0, (int) $row['period']));
        }

        return $availability;
    }

    /**
     * @return list<array{at: int, ok: bool}> du plus ancien au plus récent
     */
    public function history(Site $site, int $since): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllNumeric(
            'SELECT checked_at, is_ok FROM site_check WHERE site_id = ? AND checked_at >= ? ORDER BY checked_at, id',
            [$site->getId(), max($since, $site->getWatchedSince())],
        );

        return array_map(static fn (array $row): array => ['at' => (int) $row[0], 'ok' => (bool) $row[1]], $rows);
    }

    /**
     * @return list<SiteCheck>
     */
    public function latest(Site $site, int $limit): array
    {
        return $this->findBy(['site' => $site], ['checkedAt' => 'DESC', 'id' => 'DESC'], $limit);
    }

    public function countBefore(int $limit): int
    {
        return (int) $this->getEntityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM site_check WHERE checked_at < ?', [$limit]);
    }

    /**
     * Par paquets, pour ne pas bloquer les contrôles pendant l'effacement.
     */
    public function deleteBefore(int $limit): int
    {
        $total = 0;
        do {
            $deleted = (int) $this->getEntityManager()->getConnection()->executeStatement('DELETE FROM site_check WHERE checked_at < ? LIMIT '.self::PURGE_BATCH, [$limit]);
            $total += $deleted;
        } while (self::PURGE_BATCH === $deleted);

        return $total;
    }
}
