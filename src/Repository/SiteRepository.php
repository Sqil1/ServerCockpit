<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Site;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Site>
 */
class SiteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Site::class);
    }

    /**
     * @return list<Site>
     */
    public function findByArchived(bool $isArchived): array
    {
        return $this->findBy(['isArchived' => $isArchived], ['name' => 'ASC', 'id' => 'ASC']);
    }

    /**
     * Le plus anciennement contrôlé d'abord : si un passage est coupé, le suivant commence par les oubliés.
     *
     * @return list<Site>
     */
    public function findToCheck(): array
    {
        return $this->createQueryBuilder('s')
            // PostgreSQL range les dates vides à la fin : un site jamais contrôlé doit passer en premier.
            ->addSelect('CASE WHEN s.lastCheckedAt IS NULL THEN 0 ELSE 1 END AS HIDDEN alreadyChecked')
            ->where('s.isArchived = false AND s.isPaused = false')
            ->orderBy('alreadyChecked', \SortDirection::Ascending)
            ->addOrderBy('s.lastCheckedAt', \SortDirection::Ascending)
            ->addOrderBy('s.id', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }
}
