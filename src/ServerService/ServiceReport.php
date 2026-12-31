<?php

declare(strict_types=1);

namespace App\ServerService;

final class ServiceReport
{
    /**
     * @param list<ServiceStatus> $services
     * @param string|null         $problem  pourquoi l'état est inconnu, en mots simples et sans chemin
     */
    public function __construct(
        public readonly array $services,
        public readonly ?int $writtenAt = null,
        public readonly ?string $problem = null,
    ) {
    }
}
