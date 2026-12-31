<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Exception\AccountRuleException;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Seul passage pour enregistrer un compte : il garde toujours un administrateur actif.
 */
final class AccountManager
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $userRepository,
    ) {
    }

    /**
     * @param User|null $actor la personne qui agit, null depuis une commande
     *
     * @throws AccountRuleException si une règle l'interdit ; rien n'est alors enregistré
     */
    public function save(User $user, ?User $actor): void
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $this->checkRules($user, $actor);
            $this->entityManager->persist($user);
            $this->entityManager->flush();
            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();

            // Le changement refusé ne doit pas partir avec un enregistrement suivant.
            if ($exception instanceof AccountRuleException && null !== $user->getId()) {
                $this->entityManager->refresh($user);
            }

            throw $exception;
        }
    }

    private function checkRules(User $user, ?User $actor): void
    {
        if ($user->isAdmin() && $user->isActive() && !$user->isLocked()) {
            return;
        }

        if (null !== $actor && null !== $user->getId() && $actor->getId() === $user->getId()) {
            throw AccountRuleException::ownAccount();
        }

        if (!$this->userRepository->hasOtherActiveAdministrator($user)) {
            throw AccountRuleException::lastAdministrator();
        }
    }
}
