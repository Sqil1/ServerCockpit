<?php

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * Recherche des utilisateurs avec filtres.
     */
    public function findBySearchQuery(?string $search = null, ?string $role = null, ?bool $isActive = null): QueryBuilder
    {
        $qb = $this->createQueryBuilder('u')
            ->orderBy('u.datCre', \SortDirection::Descending);

        if ($search) {
            $qb->andWhere('u.email LIKE :search OR u.username LIKE :search OR u.firstName LIKE :search OR u.lastName LIKE :search')
                ->setParameter('search', '%'.$search.'%');
        }

        if ($role) {
            $qb->andWhere('u.roles LIKE :role')
                ->setParameter('role', '%'.$role.'%');
        }

        if (null !== $isActive) {
            $qb->andWhere('u.isActive = :isActive')
                ->setParameter('isActive', $isActive);
        }

        return $qb;
    }

    /**
     * Les autres administrateurs actifs. Leurs lignes restent réservées jusqu'à la fin de la transaction,
     * pour que deux administrateurs ne se retirent pas leurs droits en même temps.
     */
    public function hasOtherActiveAdministrator(User $user): bool
    {
        $ids = $this->getEntityManager()->getConnection()->fetchFirstColumn(
            'SELECT id FROM `user` WHERE roles LIKE :role AND is_active = 1 AND is_locked = 0 FOR UPDATE',
            ['role' => '%"ROLE_ADMIN"%'],
        );

        return [] !== array_diff(array_map('intval', $ids), [$user->getId()]);
    }
}
