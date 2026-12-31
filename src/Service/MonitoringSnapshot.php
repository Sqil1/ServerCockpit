<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\MeasureUnavailableException;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;

/**
 * Rassemble toutes les mesures pour l'écran. Une mesure illisible n'empêche pas les autres.
 *
 * @phpstan-type Block array{status: 'ok'|'waiting'|'unavailable', data: array<mixed>|null}
 */
final class MonitoringSnapshot
{
    /**
     * La page interroge le serveur toutes les cinq secondes : la même erreur n'est notée que toutes les cinq minutes.
     */
    private const SECONDS_BETWEEN_LOGS = 300;

    public function __construct(
        private readonly SystemMonitoringService $monitoring,
        private readonly CacheItemPoolInterface $cache,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return array<string, Block>
     */
    public function take(): array
    {
        return [
            'cpu' => $this->block('cpu', $this->monitoring->getCpuUsage(...)),
            'memory' => $this->block('memory', $this->monitoring->getMemoryUsage(...)),
            'disk' => $this->block('disk', $this->monitoring->getDiskUsage(...)),
            'network' => $this->block('network', $this->monitoring->getNetworkStats(...)),
            'load' => $this->block('load', $this->monitoring->getLoadAverage(...)),
            'system' => $this->block('system', $this->monitoring->getSystemInfo(...)),
        ];
    }

    /**
     * @param callable(): (array<mixed>|null) $measure
     *
     * @return Block
     */
    private function block(string $name, callable $measure): array
    {
        try {
            $data = $measure();
        } catch (MeasureUnavailableException $exception) {
            $this->logOnce($name, $exception);

            return ['status' => 'unavailable', 'data' => null];
        }

        return ['status' => null === $data ? 'waiting' : 'ok', 'data' => $data];
    }

    private function logOnce(string $name, MeasureUnavailableException $exception): void
    {
        $item = $this->cache->getItem('monitoring.logged.'.$name);
        if ($item->isHit()) {
            return;
        }

        $this->logger->error('Mesure « {measure} » indisponible : {reason}', ['measure' => $name, 'reason' => $exception->getMessage()]);
        $this->cache->save($item->set(true)->expiresAfter(self::SECONDS_BETWEEN_LOGS));
    }
}
