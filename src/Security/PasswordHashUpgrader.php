<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Enum\AuditAction;
use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * Remplace une ancienne empreinte à la connexion, seul moment où l'on connaît le mot de passe.
 */
final class PasswordHashUpgrader implements PasswordUpgraderInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    /**
     * En SQL direct : passer par Doctrine noterait « Mot de passe modifié » au journal, ce qui serait faux.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(\sprintf('Compte de type « %s » inconnu.', $user::class));
        }

        $connection = $this->entityManager->getConnection();
        $connection->transactional(function () use ($connection, $user, $newHashedPassword): void {
            // L'ancienne empreinte dans la condition : un mot de passe changé au même instant n'est pas écrasé.
            $changed = $connection->executeStatement(
                'UPDATE "user" SET password = ? WHERE id = ? AND password = ?',
                [$newHashedPassword, $user->getId(), $user->getPassword()],
            );
            if (1 !== $changed) {
                return;
            }

            $this->auditLogger->log(AuditAction::Update, 'User', $user->getId(), 'Protection du mot de passe renforcée (mot de passe inchangé)', $user);
            // La session et le cookie comparent l'empreinte : l'objet doit porter la nouvelle.
            $user->setPassword($newHashedPassword);
            $this->entityManager->getUnitOfWork()->setOriginalEntityProperty(spl_object_id($user), 'password', $newHashedPassword);
        });
    }
}
