<?php

namespace App\EventListener;

use App\Entity\AuditLog;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RequestStack;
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

class SecuritySubscriber implements EventSubscriberInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private RequestStack $requestStack,
    ) {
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

        $this->createLog('LOGIN', $user, 'Connexion réussie');
    }

    public function onLogout(LogoutEvent $event): void
    {
        $user = $event->getToken()?->getUser();
        if (!$user instanceof User) {
            return;
        }

        $this->createLog('LOGOUT', $user, 'Déconnexion');
    }

    public function onLoginFailure(LoginFailureEvent $event): void
    {
        $email = $event->getRequest()->request->getString('_username');
        $reason = $this->failureReason($event->getException());

        // Sans adresse e-mail, l'essai vient du cookie « Se souvenir de moi ».
        $description = '' === $email
            ? 'Reconnexion automatique refusée ('.$reason.')'
            : 'Tentative échouée ('.$reason.') : '.$email;

        $this->createLog('LOGIN_FAILED', null, $description);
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

    private function createLog(string $action, ?User $user, string $description): void
    {
        $request = $this->requestStack->getCurrentRequest();

        $auditLog = new AuditLog();
        $auditLog->setAction($action);
        $auditLog->setEntityType('User');
        $auditLog->setEntityId($user?->getId());
        $auditLog->setUser($user);
        $auditLog->setDescription($description);
        if ($request) {
            $auditLog->setIpAddress($request->getClientIp());
            $auditLog->setUserAgent($request->headers->get('User-Agent'));
        }
        $this->entityManager->persist($auditLog);
        $this->entityManager->flush();
    }
}
