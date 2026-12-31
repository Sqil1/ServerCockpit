<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Choisit ce qui entre dans le journal, pour une création, une modification ou une suppression.
 */
final class AuditDataExtractor
{
    /**
     * Un champ dont le nom contient l'un de ces mots n'entre jamais dans le journal, même ajouté plus tard.
     */
    private const SECRET_WORDS = '/password|secret|token|recovery|totp/i';

    /**
     * Compteurs de connexion : la connexion a déjà sa propre ligne.
     */
    private const LOGIN_FIELDS = ['lastLogin', 'lastLoginAt', 'loginAttempts'];

    /**
     * Remplis par l'application à chaque modification : ils n'apprennent rien de plus.
     */
    private const TRACKING_FIELDS = ['usrCre', 'datCre', 'usrUpd', 'datUpd'];

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(object $entity): array
    {
        $metadata = $this->entityManager->getClassMetadata($entity::class);
        $data = [];

        foreach ([...$metadata->getFieldNames(), ...$metadata->getAssociationNames()] as $field) {
            if (!$this->isSecret($field)) {
                $data[$field] = $this->format($metadata->getFieldValue($entity, $field));
            }
        }

        return $data;
    }

    /**
     * Les noms des champs dont le changement mérite d'être noté, secrets compris.
     *
     * @return list<string>
     */
    public function changedFields(object $entity): array
    {
        $changeSet = $this->entityManager->getUnitOfWork()->getEntityChangeSet($entity);

        return array_values(array_diff(array_keys($changeSet), self::LOGIN_FIELDS, self::TRACKING_FIELDS));
    }

    /**
     * @return array{array<string, mixed>, array<string, mixed>} les valeurs avant et après, sans aucun secret
     */
    public function changes(object $entity): array
    {
        $changeSet = $this->entityManager->getUnitOfWork()->getEntityChangeSet($entity);
        $old = $new = [];

        foreach ($this->changedFields($entity) as $field) {
            if (!$this->isSecret($field)) {
                $old[$field] = $this->format($changeSet[$field][0]);
                $new[$field] = $this->format($changeSet[$field][1]);
            }
        }

        return [$old, $new];
    }

    private function isSecret(string $field): bool
    {
        return 1 === preg_match(self::SECRET_WORDS, $field);
    }

    private function format(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i:s'),
            $value instanceof User => ['id' => $value->getId(), 'email' => $value->getEmail()],
            \is_object($value) => method_exists($value, 'getId') ? $value->getId() : $value::class,
            default => $value,
        };
    }
}
