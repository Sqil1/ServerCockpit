<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use App\Enum\AuditAction;
use App\Service\AuditLogger;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Note les pages vues par une personne connectée.
 */
final class PageVisitSubscriber implements EventSubscriberInterface
{
    private const IGNORED_ROUTES = ['app_login', 'app_logout'];

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly Security $security,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::TERMINATE => 'onKernelTerminate',
        ];
    }

    public function onKernelTerminate(TerminateEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();
        $route = $request->attributes->get('_route');

        // Les routes qui commencent par « _ » sont celles des outils de Symfony.
        if (!$route || \in_array($route, self::IGNORED_ROUTES, true) || str_starts_with($route, '_')) {
            return;
        }

        if (!$response->isSuccessful() || !str_contains($response->headers->get('Content-Type', ''), 'html')) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return;
        }

        $this->auditLogger->log(
            AuditAction::PageView,
            'Page',
            description: $route.' ('.$request->getPathInfo().')',
            user: $user,
            request: $request,
        );
    }
}
