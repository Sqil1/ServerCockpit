<?php

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Refuse une demande qui contient un octet nul. PostgreSQL couperait le texte à cet endroit, sans rien dire.
 *
 * Priorité haute : passe avant la connexion, qui cherche déjà un compte en base.
 */
#[AsEventListener(priority: 100)]
final class NullByteListener
{
    public function __invoke(RequestEvent $event): void
    {
        // La page d'erreur est une demande interne, avec les mêmes valeurs : elle doit pouvoir s'afficher.
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $values = [$request->query->all(), $request->request->all()];
        array_walk_recursive($values, static function (mixed $value, int|string $key): void {
            if (str_contains((string) $key, "\0") || (\is_string($value) && str_contains($value, "\0"))) {
                throw new BadRequestHttpException('Octet nul refusé.');
            }
        });
    }
}
