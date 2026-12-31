<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * La seule règle des mots de passe, pour le formulaire et la commande app:create-admin.
 */
final class PasswordPolicy
{
    public const MIN_LENGTH = 12;

    /**
     * @return list<Constraint>
     */
    public static function constraints(bool $required): array
    {
        $constraints = [new Assert\Length(
            min: self::MIN_LENGTH,
            // Limite de Symfony : au-delà, le calcul de l'empreinte coûterait trop cher.
            max: 4096,
            minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.',
            maxMessage: 'Le mot de passe est trop long.',
        )];

        if ($required) {
            $constraints[] = new Assert\NotBlank(message: 'Le mot de passe est obligatoire.');
        }

        return $constraints;
    }
}
