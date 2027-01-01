<?php

declare(strict_types=1);

namespace App\ServerService;

use App\Enum\ServiceState;

final class ServiceStatus
{
    /**
     * @param 'systemd'|'docker'|'incus' $kind
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $name,
        public readonly ServiceState $state,
        public readonly ?int $startedAt,
        public readonly ?int $restarts,
        public readonly ?string $shortName = null,
    ) {
    }

    /**
     * Le nom court choisi sur le serveur, sinon le nom exact.
     */
    public function displayName(): string
    {
        return $this->shortName ?? $this->name;
    }

    public function kindLabel(): string
    {
        return 'systemd' === $this->kind ? 'Service' : 'Conteneur';
    }

    /**
     * Le repère de sa ligne dans la page « Services ».
     */
    public function anchor(): string
    {
        return $this->kind.'-'.$this->name;
    }
}
