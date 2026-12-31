<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;

/**
 * Le message ne dit jamais si un compte existe, est désactivé ou verrouillé.
 */
final class AuthenticationMessageService
{
    public function getErrorMessage(AuthenticationException $exception): string
    {
        return match (true) {
            $exception instanceof TooManyLoginAttemptsAuthenticationException => 'Trop d\'essais. Patientez quelques minutes, puis réessayez.',
            $exception instanceof InvalidCsrfTokenException => 'Le formulaire a expiré. Réessayez.',
            default => 'Adresse e-mail ou mot de passe incorrect. Si le problème continue, contactez l\'administrateur.',
        };
    }
}
