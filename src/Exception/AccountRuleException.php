<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Une règle des comptes interdit ce changement. Le message est écrit pour la personne.
 */
final class AccountRuleException extends \DomainException
{
    public static function ownAccount(): self
    {
        return new self('Vous ne pouvez pas retirer vos propres droits, ni désactiver ou verrouiller votre propre compte. Demandez à un autre administrateur.');
    }

    public static function lastAdministrator(): self
    {
        return new self('Il doit rester au moins un administrateur actif. Donnez d\'abord ce rôle à un autre compte.');
    }
}
