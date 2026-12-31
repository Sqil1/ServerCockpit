<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Une adresse que l'application a le droit de contrôler et d'afficher à tous les comptes.
 */
#[\Attribute]
final class PublicSiteAddress extends Constraint
{
}
