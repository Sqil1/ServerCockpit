<?php

namespace App\Repository;

use App\Data\AuditLogSearchData;
use App\Entity\AuditLog;
use App\Enum\AuditAction;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AuditLog>
 */
class AuditLogRepository extends ServiceEntityRepository
{
    private const PURGE_BATCH = 5000;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AuditLog::class);
    }

    public function findAuditQuery(): QueryBuilder
    {
        return $this->createQueryBuilder('a')
            ->orderBy('a.createdAt', \SortDirection::Descending);
    }

    public function findByFilters(AuditLogSearchData $search): QueryBuilder
    {
        $qb = $this->createQueryBuilder('a')
            ->leftJoin('a.user', 'u')
            // Charge l'auteur en même temps : sinon, une requête de plus par ligne.
            ->addSelect('u')
            ->orderBy('a.createdAt', \SortDirection::Descending)
            // Plusieurs lignes par seconde : sans second critère, une ligne pourrait changer de page.
            ->addOrderBy('a.id', \SortDirection::Descending);

        if ($search->action) {
            $qb->andWhere('a.action = :action')
                ->setParameter('action', $search->action);
        }

        if ($search->entityType) {
            $qb->andWhere('a.entityType = :entityType')
                ->setParameter('entityType', $search->entityType);
        }

        if ($search->user) {
            $qb->andWhere('a.user = :user')
                ->setParameter('user', $search->user);
        }

        if ($search->dateFrom) {
            $qb->andWhere('a.createdAt >= :dateFrom')
                ->setParameter('dateFrom', $search->dateFrom);
        }

        if ($search->dateTo) {
            $qb->andWhere('a.createdAt <= :dateTo')
                ->setParameter('dateTo', $search->dateTo->format('Y-m-d').' 23:59:59');
        }

        return $qb;
    }

    public function findDistinctActions(): array
    {
        $result = $this->createQueryBuilder('a')
            ->select('DISTINCT a.action')
            ->orderBy('a.action', \SortDirection::Ascending)
            ->getQuery()
            ->getSingleColumnResult();

        return $result;
    }

    public function findDistinctEntityTypes(): array
    {
        $result = $this->createQueryBuilder('a')
            ->select('DISTINCT a.entityType')
            ->where('a.entityType IS NOT NULL')
            ->orderBy('a.entityType', \SortDirection::Ascending)
            ->getQuery()
            ->getSingleColumnResult();

        return $result;
    }

    public function countBefore(\DateTimeImmutable $limit, bool $pageViews): int
    {
        return (int) $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM audit_log WHERE '.$this->purgeCondition($pageViews),
            $this->purgeParameters($limit),
            ['limit' => Types::DATETIME_IMMUTABLE],
        );
    }

    /**
     * Efface par petits paquets, pour ne pas bloquer l'écriture du journal pendant ce temps.
     */
    public function deleteBefore(\DateTimeImmutable $limit, bool $pageViews): int
    {
        $total = 0;

        do {
            $deleted = (int) $this->getEntityManager()->getConnection()->executeStatement(
                'DELETE FROM audit_log WHERE id IN (SELECT id FROM audit_log WHERE '.$this->purgeCondition($pageViews).' LIMIT '.self::PURGE_BATCH.')',
                $this->purgeParameters($limit),
                ['limit' => Types::DATETIME_IMMUTABLE],
            );
            $total += $deleted;
        } while (self::PURGE_BATCH === $deleted);

        return $total;
    }

    private function purgeCondition(bool $pageViews): string
    {
        return 'action '.($pageViews ? '=' : '<>').' :pageView AND created_at < :limit';
    }

    /**
     * @return array{pageView: string, limit: \DateTimeImmutable}
     */
    private function purgeParameters(\DateTimeImmutable $limit): array
    {
        return ['pageView' => AuditAction::PageView->value, 'limit' => $limit];
    }
}
