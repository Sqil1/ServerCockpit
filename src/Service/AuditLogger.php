<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Enum\AuditAction;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Seul endroit qui écrit dans le journal d'audit.
 *
 * L'écriture passe par la connexion et non par flush() : elle rejoint la transaction en cours,
 * donc une ligne n'existe que si le changement qu'elle décrit existe aussi.
 */
final class AuditLogger
{
    private const MAX_ENTITY_TYPE = 100;
    private const MAX_IP_ADDRESS = 45;
    private const MAX_USER_AGENT = 255;
    private const MAX_DESCRIPTION = 1000;

    public function __construct(
        private readonly Connection $connection,
        private readonly RequestStack $requestStack,
        private readonly Security $security,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @param User|null                 $user    l'auteur ; à défaut, la personne connectée
     * @param array<string, mixed>|null $oldData
     * @param array<string, mixed>|null $newData
     * @param Request|null              $request à préciser après l'envoi de la réponse, quand Symfony l'a déjà oubliée
     */
    public function log(
        AuditAction $action,
        string $entityType,
        ?int $entityId = null,
        ?string $description = null,
        ?User $user = null,
        ?array $oldData = null,
        ?array $newData = null,
        ?Request $request = null,
    ): void {
        $user ??= $this->security->getUser();
        $request ??= $this->requestStack->getCurrentRequest();

        $this->connection->insert('audit_log', [
            'action' => $action->value,
            'entity_type' => $this->clean($entityType, self::MAX_ENTITY_TYPE),
            'entity_id' => $entityId,
            'user_id' => $user instanceof User ? $user->getId() : null,
            'old_data' => $oldData,
            'new_data' => $newData,
            'ip_address' => $this->clean($request?->getClientIp(), self::MAX_IP_ADDRESS),
            'user_agent' => $this->clean($request?->headers->get('User-Agent'), self::MAX_USER_AGENT),
            'description' => $this->clean($description, self::MAX_DESCRIPTION),
            'created_at' => $this->clock->now(),
        ], [
            'old_data' => Types::JSON,
            'new_data' => Types::JSON,
            'created_at' => Types::DATETIME_IMMUTABLE,
        ]);
    }

    /**
     * Le navigateur envoie ce qu'il veut : texte trop long ou octets que la base refuserait.
     */
    private function clean(?string $text, int $maxLength): ?string
    {
        return null === $text ? null : mb_substr(mb_scrub($text, 'UTF-8'), 0, $maxLength, 'UTF-8');
    }
}
