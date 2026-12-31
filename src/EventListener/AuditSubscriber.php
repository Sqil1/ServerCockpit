<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\AuditLog;
use App\Enum\AuditAction;
use App\Service\AuditDataExtractor;
use App\Service\AuditLogger;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\Events;

/**
 * Note les créations, modifications et suppressions.
 *
 * Doctrine appelle les événements « post » dans sa transaction : si elle échoue, la ligne disparaît avec elle.
 */
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postPersist)]
#[AsDoctrineListener(event: Events::postUpdate)]
#[AsDoctrineListener(event: Events::postRemove)]
final class AuditSubscriber
{
    /**
     * Après la suppression, Doctrine a déjà vidé l'identifiant : on garde une copie d'avant.
     *
     * @var \WeakMap<object, array<string, mixed>>
     */
    private \WeakMap $removed;

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly AuditDataExtractor $extractor,
    ) {
        $this->removed = new \WeakMap();
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        foreach ($args->getObjectManager()->getUnitOfWork()->getScheduledEntityDeletions() as $entity) {
            $this->removed[$entity] = $this->extractor->snapshot($entity);
        }
    }

    public function postPersist(PostPersistEventArgs $args): void
    {
        $entity = $args->getObject();
        if ($entity instanceof AuditLog) {
            return;
        }

        $data = $this->extractor->snapshot($entity);
        $this->auditLogger->log(AuditAction::Create, $this->shortName($entity), $data['id'] ?? null, newData: $data);
    }

    public function postUpdate(PostUpdateEventArgs $args): void
    {
        $entity = $args->getObject();
        $changedFields = $this->extractor->changedFields($entity);
        if ($entity instanceof AuditLog || [] === $changedFields) {
            return;
        }

        [$old, $new] = $this->extractor->changes($entity);
        $this->auditLogger->log(
            AuditAction::Update,
            $this->shortName($entity),
            method_exists($entity, 'getId') ? $entity->getId() : null,
            \in_array('password', $changedFields, true) ? 'Mot de passe modifié' : null,
            oldData: $old ?: null,
            newData: $new ?: null,
        );
    }

    public function postRemove(PostRemoveEventArgs $args): void
    {
        $entity = $args->getObject();
        if ($entity instanceof AuditLog) {
            return;
        }

        $data = $this->removed[$entity] ?? [];
        $this->auditLogger->log(AuditAction::Delete, $this->shortName($entity), $data['id'] ?? null, oldData: $data);
    }

    private function shortName(object $entity): string
    {
        return (new \ReflectionClass($entity))->getShortName();
    }
}
