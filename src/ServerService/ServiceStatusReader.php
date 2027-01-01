<?php

declare(strict_types=1);

namespace App\ServerService;

use App\Enum\ServiceState;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Lit le fichier écrit sur le serveur par server/service-status.sh. L'application ne parle ni à Docker, ni à Incus, ni à systemd.
 *
 * Au moindre doute, l'état est inconnu : une valeur ancienne ou imprévue ne doit jamais dire « En marche ».
 */
final class ServiceStatusReader
{
    public const MAX_AGE = 180;
    private const VERSION = 3;
    private const MAX_CLOCK_SHIFT = 60;
    private const MAX_BYTES = 256 * 1024;
    private const KINDS = ['systemd', 'docker', 'incus'];

    public function __construct(
        #[Autowire(env: 'resolve:APP_SERVICES_FILE')]
        private readonly string $file,
        private readonly ClockInterface $clock,
    ) {
    }

    public function read(): ServiceReport
    {
        $content = is_file($this->file) ? @file_get_contents($this->file, length: self::MAX_BYTES + 1) : false;
        if (false === $content) {
            return new ServiceReport([], problem: 'Le fichier d\'état est absent ou illisible. Vérifiez sur le serveur que le script est installé et que son minuteur tourne.');
        }

        $now = $this->clock->now()->getTimestamp();
        try {
            [$writtenAt, $services] = $this->parse($content, $now);
        } catch (\UnexpectedValueException|\JsonException) {
            return new ServiceReport([], problem: 'Le fichier d\'état est abîmé ou son contenu est imprévu. Relancez le script sur le serveur.');
        }

        if ($now - $writtenAt <= self::MAX_AGE) {
            return new ServiceReport($services, $writtenAt);
        }

        return new ServiceReport(
            array_map(static fn (ServiceStatus $service): ServiceStatus => new ServiceStatus($service->kind, $service->name, ServiceState::Unknown, null, null, $service->shortName), $services),
            $writtenAt,
            'Le fichier d\'état n\'est plus mis à jour. Vérifiez le minuteur du script sur le serveur.',
        );
    }

    /**
     * @return array{int, list<ServiceStatus>}
     *
     * @throws \UnexpectedValueException|\JsonException
     */
    private function parse(string $content, int $now): array
    {
        $this->expect(\strlen($content) <= self::MAX_BYTES);
        $data = json_decode($content, true, 8, \JSON_THROW_ON_ERROR);
        $this->expect(\is_array($data) && $this->hasExactly($data, ['version', 'writtenAt', ...self::KINDS]));
        $this->expect(self::VERSION === $data['version'] && \is_int($data['writtenAt']) && $data['writtenAt'] > 0 && $data['writtenAt'] <= $now + self::MAX_CLOCK_SHIFT);

        $services = [];
        foreach (self::KINDS as $kind) {
            $this->expect(\is_array($data[$kind]) && array_is_list($data[$kind]));
            foreach ($data[$kind] as $row) {
                $service = $this->parseService($kind, $row, $now);
                $this->expect(!isset($services[$kind.' '.$service->name]));
                $services[$kind.' '.$service->name] = $service;
            }
        }

        return [$data['writtenAt'], array_values($services)];
    }

    /**
     * @param 'systemd'|'docker'|'incus' $kind
     */
    private function parseService(string $kind, mixed $row, int $now): ServiceStatus
    {
        // Un champ en trop pourrait être un secret recopié par erreur : on refuse, au lieu de l'ignorer.
        $this->expect(\is_array($row) && $this->hasExactly($row, ['name', 'state', 'startedAt', 'restarts', 'shortName']));
        ['name' => $name, 'state' => $state, 'startedAt' => $startedAt, 'restarts' => $restarts, 'shortName' => $shortName] = $row;
        $this->expect(\is_string($name) && 1 === preg_match('/^[A-Za-z0-9][A-Za-z0-9@._:-]{0,127}$/D', $name));
        $this->expect(\is_string($state) && null !== ServiceState::tryFrom($state));
        $this->expect(null === $startedAt || (\is_int($startedAt) && $startedAt > 0 && $startedAt <= $now + self::MAX_CLOCK_SHIFT));
        $this->expect(null === $restarts || (\is_int($restarts) && $restarts >= 0));

        // Même règle que le script : lettres latines, chiffres, espaces et tirets.
        $this->expect(null === $shortName || (\is_string($shortName) && 1 === preg_match('/^[A-Za-z0-9À-ÖØ-öø-ÿŒœŸ -]{1,24}$/Du', $shortName)));

        return new ServiceStatus($kind, $name, ServiceState::from($state), $startedAt, $restarts, $shortName);
    }

    /**
     * @param array<mixed> $data
     * @param list<string> $keys
     */
    private function hasExactly(array $data, array $keys): bool
    {
        return \count($data) === \count($keys) && [] === array_diff($keys, array_keys($data));
    }

    /**
     * @phpstan-assert true $condition
     */
    private function expect(bool $condition): void
    {
        if (!$condition) {
            throw new \UnexpectedValueException('Contenu imprévu.');
        }
    }
}
