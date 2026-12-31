<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Une règle de gestion des sites interdit ce changement. Le message est fait pour l'écran.
 */
final class SiteRuleException extends \DomainException
{
}
