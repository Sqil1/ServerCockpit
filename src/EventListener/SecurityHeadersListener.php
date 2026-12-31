<?php

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Dit au navigateur ce qu'il a le droit de charger et de montrer. Vaut pour toutes les réponses, erreurs comprises.
 *
 * En développement, la barre de Symfony ajoute elle-même l'autorisation de ses propres scripts.
 */
#[AsEventListener]
final class SecurityHeadersListener
{
    private const HEADERS = [
        // Tout est interdit, sauf les fichiers de l'application. Aucun script ni style écrit dans la page.
        'Content-Security-Policy' => "default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; font-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'",
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        'Referrer-Policy' => 'same-origin',
    ];

    /**
     * Un jour pour commencer : une erreur de certificat ne bloque pas longtemps. Un an quand tout est stable.
     */
    private const HTTPS_SECONDS = 86400;

    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $headers = $event->getResponse()->headers;
        $headers->add(self::HEADERS);
        if ($event->getRequest()->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age='.self::HTTPS_SECONDS);
        }
    }
}
