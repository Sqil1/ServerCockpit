<?php

namespace App\EventListener;

use App\Entity\User;
use App\Enum\AuditAction;
use App\Service\AuditLogger;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\CookieTheftException;
use Symfony\Component\Security\Core\Exception\DisabledException;
use Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException;
use Symfony\Component\Security\Core\Exception\LockedException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\Signature\Exception\InvalidSignatureException;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\Event\LogoutEvent;

final class SecuritySubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly AuditLogger $auditLogger)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            LoginSuccessEvent::class => 'onLoginSuccess',
            LogoutEvent::class => 'onLogout',
            LoginFailureEvent::class => 'onLoginFailure',
        ];
    }

    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if (!$user instanceof User) {
            return;
        }

        $this->auditLogger->log(AuditAction::Login, 'User', $user->getId(), 'Connexion réussie', $user);
    }

    public function onLogout(LogoutEvent $event): void
    {
        $user = $event->getToken()?->getUser();
        if (!$user instanceof User) {
            return;
        }

        $this->auditLogger->log(AuditAction::Logout, 'User', $user->getId(), 'Déconnexion', $user);
    }

    public function onLoginFailure(LoginFailureEvent $event): void
    {
        $email = $event->getRequest()->request->getString('_username');
        $reason = $this->failureReason($event->getException());

        // Sans adresse e-mail, l'essai vient du cookie « Se souvenir de moi ».
        $description = '' === $email
            ? 'Reconnexion automatique refusée ('.$reason.')'
            : 'Tentative échouée ('.$reason.') : '.$email;

        $this->auditLogger->log(AuditAction::LoginFailed, 'User', description: $description);
    }

    /**
     * La personne voit toujours le même message ; la vraie raison ne va que dans le journal.
     */
    private function failureReason(AuthenticationException $exception): string
    {
        // Symfony cache la vraie erreur derrière un « mauvais identifiants ».
        $cause = $exception->getPrevious() ?? $exception;

        return match (true) {
            $cause instanceof UserNotFoundException => 'compte inconnu',
            $cause instanceof DisabledException => 'compte désactivé',
            $cause instanceof LockedException => 'compte verrouillé',
            $cause instanceof TooManyLoginAttemptsAuthenticationException => 'trop d\'essais',
            $cause instanceof InvalidCsrfTokenException => 'formulaire expiré',
            $cause instanceof CookieTheftException, $cause instanceof InvalidSignatureException => 'cookie refusé',
            $cause instanceof BadCredentialsException => 'mot de passe incorrect',
            default => 'autre raison',
        };
    }
}
