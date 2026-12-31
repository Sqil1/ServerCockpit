<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use App\Service\AuditDataExtractor;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Events;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Remplit qui a créé ou modifié un compte, et quand. Hors connexion (commande), l'auteur reste vide.
 */
#[AsDoctrineListener(event: Events::prePersist)]
#[AsDoctrineListener(event: Events::onFlush)]
final class AuthorDateListener
{
    public function __construct(
        private readonly Security $security,
        private readonly ClockInterface $clock,
        private readonly AuditDataExtractor $extractor,
    ) {
    }

    public function prePersist(PrePersistEventArgs $args): void
    {
        $entity = $args->getObject();
        if (!$entity instanceof User) {
            return;
        }

        $entity->setDatCre($this->clock->now());
        $entity->setUsrCre($this->currentUser($args->getObjectManager()));
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $entityManager = $args->getObjectManager();
        $unitOfWork = $entityManager->getUnitOfWork();

        foreach ($unitOfWork->getScheduledEntityUpdates() as $entity) {
            // Se connecter change des compteurs, pas la fiche du compte.
            if (!$entity instanceof User || [] === $this->extractor->changedFields($entity)) {
                continue;
            }

            $entity->setDatUpd($this->clock->now());
            $entity->setUsrUpd($this->currentUser($entityManager));
            // Doctrine a déjà calculé les changements : il faut lui signaler ces deux-là.
            $unitOfWork->recomputeSingleEntityChangeSet($entityManager->getClassMetadata(User::class), $entity);
        }
    }

    private function currentUser(EntityManagerInterface $entityManager): ?User
    {
        $user = $this->security->getUser();

        // Une référence suffit, et reste valable même si le compte connecté a été chargé ailleurs.
        return $user instanceof User ? $entityManager->getReference(User::class, $user->getId()) : null;
    }
}
