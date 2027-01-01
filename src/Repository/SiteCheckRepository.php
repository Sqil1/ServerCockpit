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
            WITH bounds AS (
                -- Sans type écrit, PostgreSQL ne sait pas soustraire deux paramètres.
                SELECT CAST(:now AS BIGINT) AS now, CAST(:seconds AS BIGINT) AS seconds, CAST(:covered AS BIGINT) AS covered
            ), covered_checks AS (
                SELECT c.site_id, c.is_ok, c.checked_at,
                       GREATEST(c.checked_at, b.now - b.seconds) AS from_at,
                       LEAST(c.checked_at + b.covered, b.now, LEAD(c.checked_at) OVER (PARTITION BY c.site_id ORDER BY c.checked_at, c.id)) AS until_at
                FROM site_check c
                CROSS JOIN bounds b
                WHERE c.checked_at > b.now - b.seconds - b.covered AND c.checked_at <= b.now
            )
            SELECT s.id,
                   LEAST(b.seconds, b.now - s.watched_since) AS period,
                   COALESCE(SUM(GREATEST(0, c.until_at - GREATEST(c.from_at, s.watched_since))) FILTER (WHERE c.is_ok), 0) AS up,
                   COALESCE(SUM(GREATEST(0, c.until_at - GREATEST(c.from_at, s.watched_since))) FILTER (WHERE NOT c.is_ok), 0) AS down
            FROM site s
            CROSS JOIN bounds b
            LEFT JOIN covered_checks c ON c.site_id = s.id AND c.checked_at >= s.watched_since
            GROUP BY s.id, s.watched_since, b.now, b.seconds
            SQL, ['now' => $now, 'seconds' => $seconds, 'covered' => self::MAX_COVERED_SECONDS]);

        $availability = [];
        foreach ($rows as $row) {
            $availability[(int) $row['id']] = new Availability((int) $row['up'], (int) $row['down'], max(0, (int) $row['period']));
        }

        return $availability;
    }

    /**
     * Le même calcul qu'availability(), découpé en tranches de 24 heures qui finissent maintenant.
     * La somme des tranches donne donc le même pourcentage que la page « Sites ».
     *
     * @return array<int, array<int, array{up: int, down: int}>> par numéro de site, puis par tranche ; 0 est la plus ancienne
     */
    public function dailyAvailability(int $now, int $days): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(<<<'SQL'
            WITH bounds AS (
                SELECT CAST(:now AS BIGINT) AS now, CAST(:now AS BIGINT) - CAST(:days AS BIGINT) * 86400 AS start, CAST(:covered AS BIGINT) AS covered
            ), covered_checks AS (
                SELECT c.site_id, c.is_ok,
                       GREATEST(c.checked_at, b.start) AS from_at,
                       LEAST(c.checked_at + b.covered, b.now, LEAD(c.checked_at) OVER (PARTITION BY c.site_id ORDER BY c.checked_at, c.id)) AS until_at
                FROM site_check c
                CROSS JOIN bounds b
                JOIN site s ON s.id = c.site_id AND c.checked_at >= s.watched_since AND NOT s.is_archived
                WHERE c.checked_at > b.start - b.covered AND c.checked_at <= b.now
            )
            -- Un contrôle à cheval sur deux tranches compte dans chacune, pour sa part.
            SELECT c.site_id, d.day, c.is_ok,
                   SUM(LEAST(c.until_at, b.start + (d.day + 1) * 86400) - GREATEST(c.from_at, b.start + d.day * 86400)) AS seconds
            FROM covered_checks c
            CROSS JOIN bounds b
            CROSS JOIN LATERAL generate_series((c.from_at - b.start) / 86400, (c.until_at - 1 - b.start) / 86400) AS d(day)
            WHERE c.until_at > c.from_at
            GROUP BY c.site_id, d.day, c.is_ok
            SQL, ['now' => $now, 'days' => $days, 'covered' => self::MAX_COVERED_SECONDS]);

        $slices = [];
        foreach ($rows as $row) {
            [$site, $day, $seconds] = [(int) $row['site_id'], (int) $row['day'], (int) $row['seconds']];
            $slice = $slices[$site][$day] ?? ['up' => 0, 'down' => 0];
            $slices[$site][$day] = $row['is_ok'] ? ['up' => $seconds] + $slice : ['down' => $seconds] + $slice;
        }

        return $slices;
    }

    /**
     * Le premier échec après la dernière réponse correcte, pour les sites hors ligne.
     *
     * @return array<int, int> par numéro de site
     */
    public function offlineSince(): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllNumeric(
            'SELECT s.id, MIN(c.checked_at) FROM site s JOIN site_check c ON c.site_id = s.id AND c.checked_at > COALESCE(s.last_success_at, s.watched_since - 1)
             WHERE NOT s.is_archived AND s.consecutive_failures >= ? AND NOT c.is_ok GROUP BY s.id',
            [Site::FAILURES_BEFORE_OFFLINE],
        );

        return array_map(intval(...), array_column($rows, 1, 0));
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
            $deleted = (int) $this->getEntityManager()->getConnection()->executeStatement('DELETE FROM site_check WHERE id IN (SELECT id FROM site_check WHERE checked_at < ? LIMIT '.self::PURGE_BATCH.')', [$limit]);
            $total += $deleted;
        } while (self::PURGE_BATCH === $deleted);

        return $total;
    }
}
