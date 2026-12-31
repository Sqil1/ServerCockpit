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
        return $this->findBy(['isArchived' => false, 'isPaused' => false], ['lastCheckedAt' => 'ASC', 'id' => 'ASC']);
    }
}
