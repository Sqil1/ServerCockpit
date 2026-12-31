<?php

declare(strict_types=1);

namespace App\Validator;

use App\Enum\CheckFailure;
use App\Exception\RefusedAddressException;
use App\Site\SiteAddressGuardInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/**
 * Prévient dès la saisie. La vraie protection est refaite à chaque contrôle.
 */
final class PublicSiteAddressValidator extends ConstraintValidator
{
    public function __construct(private readonly SiteAddressGuardInterface $guard)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof PublicSiteAddress) {
            throw new UnexpectedTypeException($constraint, PublicSiteAddress::class);
        }
        if (!\is_string($value) || '' === $value) {
            return;
        }

        // Une clé se cache souvent là, et l'adresse est lisible par tous les comptes et dans le journal.
        if (false !== strpbrk($value, '?#')) {
            $this->context->addViolation('L\'adresse ne doit contenir ni « ? » ni « # » : une clé pourrait s\'y trouver.');

            return;
        }

        try {
            $this->guard->check($value);
        } catch (RefusedAddressException $exception) {
            // Un nom introuvable peut l'être pour un moment : le site s'ajoute, et sera montré hors ligne.
            if (CheckFailure::UnknownHost !== $exception->failure) {
                $this->context->addViolation($exception->getMessage());
            }
        }
    }
}
