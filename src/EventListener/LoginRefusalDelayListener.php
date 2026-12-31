<?php

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;

/**
 * Donne la même durée à tous les refus : elle ne doit rien dire du compte, ni de l'âge de son empreinte.
 *
 * Priorité basse : passe après l'écriture au journal, pour la compter aussi.
 */
#[AsEventListener(priority: -100)]
final class LoginRefusalDelayListener
{
    public function __construct(
        private readonly ClockInterface $clock,
        #[Autowire(param: 'app.login_refusal_seconds')]
        private readonly float $minimumSeconds,
    ) {
    }

    public function __invoke(LoginFailureEvent $event): void
    {
        // Refusé avant tout calcul, quel que soit le compte : attendre occuperait le serveur pour rien.
        if ($event->getException() instanceof TooManyLoginAttemptsAuthenticationException) {
            return;
        }

        $now = (float) $this->clock->now()->format('U.u');
        $elapsed = $now - (float) $event->getRequest()->server->get('REQUEST_TIME_FLOAT', $now);
        // Entre 0 et la durée prévue, même si l'heure du serveur vient de changer.
        $this->clock->sleep(max(0.0, min($this->minimumSeconds, $this->minimumSeconds - $elapsed)));
    }
}
