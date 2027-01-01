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
            ->orderBy('u.datCre', \SortDirection::Descending)
            // Créés à la même seconde : sans second critère, un compte pourrait changer de page.
            ->addOrderBy('u.id', \SortDirection::Descending);

        if ($search) {
            $fields = array_map(static fn (string $field): string => "SEARCH_KEY(u.$field) LIKE SEARCH_KEY(:search)", ['email', 'username', 'firstName', 'lastName']);
            $qb->andWhere(implode(' OR ', $fields))
                // Des octets invalides feraient échouer la requête.
                ->setParameter('search', '%'.mb_scrub($search, 'UTF-8').'%');
        }

        if ($role) {
            $qb->andWhere('AS_TEXT(u.roles) LIKE :role')
                ->setParameter('role', '%'.mb_scrub($role, 'UTF-8').'%');
        }

        if (null !== $isActive) {
            $qb->andWhere('u.isActive = :isActive')
                ->setParameter('isActive', $isActive);
        }

        return $qb;
    }

    /**
     * Les comptes de même nom, sans tenir compte des majuscules ni des accents.
     *
     * @param array{username: string} $criteria
     *
     * @return list<User>
     */
    public function findSameUsername(array $criteria): array
    {
        return $this->createQueryBuilder('u')
            ->where('SEARCH_KEY(u.username) = SEARCH_KEY(:username)')
            ->setParameter('username', $criteria['username'])
            ->getQuery()
            ->getResult();
    }

    /**
     * Les autres administrateurs actifs. Leurs lignes restent réservées jusqu'à la fin de la transaction,
     * pour que deux administrateurs ne se retirent pas leurs droits en même temps.
     */
    public function hasOtherActiveAdministrator(User $user): bool
    {
        $ids = $this->getEntityManager()->getConnection()->fetchFirstColumn(
            'SELECT id FROM "user" WHERE CAST(roles AS TEXT) LIKE :role AND is_active AND NOT is_locked ORDER BY id FOR UPDATE',
            ['role' => '%"ROLE_ADMIN"%'],
        );

        return [] !== array_diff(array_map('intval', $ids), [$user->getId()]);
    }
}
