<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\MeasureUnavailableException;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;

/**
 * Lit les mesures du serveur. Chaque méthode lève MeasureUnavailableException si la lecture échoue.
 *
 * Processeur et réseau comparent deux lectures : sans lecture précédente, ils renvoient null.
 *
 * @phpstan-type Counters array<string, array<string, int>>
 */
class SystemMonitoringService
{
    /**
     * En dessous, l'écart entre deux lectures est trop court pour dire quelque chose.
     */
    private const MIN_AGE = 2.0;

    /**
     * Au-delà, la moyenne ne décrit plus ce qui se passe maintenant.
     */
    private const MAX_AGE = 60;

    public function __construct(
        private readonly string $procPath,
        private readonly string $osReleasePath,
        private readonly string $networkFile,
        private readonly string $diskPath,
        private readonly CacheItemPoolInterface $cache,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return array{total: float, cores: list<array{name: string, percentage: float}>}|null
     */
    public function getCpuUsage(): ?array
    {
        return $this->compareWithPrevious('cpu', $this->readCpuCounters(), static function (array $old, array $new): ?array {
            $total = null;
            $cores = [];

            foreach ($new as $name => $counters) {
                $elapsed = $counters['total'] - ($old[$name]['total'] ?? $counters['total']);
                // Compteur reparti de zéro, ou cœur nouveau : l'écart ne veut rien dire.
                if ($elapsed <= 0 || !isset($old[$name]['free'])) {
                    continue;
                }

                $free = $counters['free'] - $old[$name]['free'];
                // « iowait » peut reculer un peu : on reste entre 0 et 100.
                $percentage = round(max(0, min(100, 100 * ($elapsed - $free) / $elapsed)), 1);

                if ('cpu' === $name) {
                    $total = $percentage;
                } else {
                    $cores[] = ['name' => 'Cœur '.substr($name, 3), 'percentage' => $percentage];
                }
            }

            return null === $total ? null : ['total' => $total, 'cores' => $cores];
        });
    }

    /**
     * @return array{percentage: float, formatted: array{total: string, available: string, used: string}}
     */
    public function getMemoryUsage(): array
    {
        $content = $this->read('meminfo');
        $total = $this->readMemoryLine($content, 'MemTotal');
        $available = $this->readMemoryLine($content, 'MemAvailable');
        if (0 === $total) {
            throw new MeasureUnavailableException('MemTotal vaut zéro dans meminfo.');
        }

        $used = max(0, $total - $available);

        return [
            'percentage' => round(100 * $used / $total, 1),
            'formatted' => [
                'total' => $this->formatBytes($total),
                'available' => $this->formatBytes($available),
                'used' => $this->formatBytes($used),
            ],
        ];
    }

    /**
     * @return array{total: float, percentage: float, formatted: array{total: string, free: string, used: string}}
     */
    public function getDiskUsage(): array
    {
        $total = is_dir($this->diskPath) ? @disk_total_space($this->diskPath) : false;
        $free = is_dir($this->diskPath) ? @disk_free_space($this->diskPath) : false;
        if (false === $total || false === $free || $total <= 0) {
            throw new MeasureUnavailableException(\sprintf('Disque illisible : « %s ».', $this->diskPath));
        }

        $used = $total - $free;

        return [
            'total' => $total,
            'percentage' => round(100 * $used / $total, 1),
            'formatted' => [
                'total' => $this->formatBytes($total),
                'free' => $this->formatBytes($free),
                'used' => $this->formatBytes($used),
            ],
        ];
    }

    /**
     * @return list<array{name: string, received: string, sent: string}>|null
     */
    public function getNetworkStats(): ?array
    {
        return $this->compareWithPrevious('network', $this->readNetworkCounters(), function (array $old, array $new, float $seconds): ?array {
            $interfaces = [];

            foreach ($new as $name => $counters) {
                $received = $counters['received'] - ($old[$name]['received'] ?? \PHP_INT_MAX);
                $sent = $counters['sent'] - ($old[$name]['sent'] ?? \PHP_INT_MAX);
                // Compteur reparti de zéro, ou interface nouvelle : débit inconnu jusqu'à la prochaine lecture.
                if ($received < 0 || $sent < 0) {
                    continue;
                }

                $interfaces[] = [
                    'name' => (string) $name,
                    'received' => $this->formatBytes($received / $seconds).'/s',
                    'sent' => $this->formatBytes($sent / $seconds).'/s',
                ];
            }

            return $interfaces ?: null;
        });
    }

    /**
     * @return array{load1: float, load5: float, load15: float, load1_percent: float, load5_percent: float, load15_percent: float, running_processes: int, total_processes: int}
     */
    public function getLoadAverage(): array
    {
        if (1 !== preg_match('~^([\d.]+) ([\d.]+) ([\d.]+) (\d+)/(\d+) ~', $this->read('loadavg'), $parts)) {
            throw new MeasureUnavailableException('Contenu inattendu dans loadavg.');
        }

        $cores = $this->countCores();
        // Une charge de 1 occupe un processeur entier.
        $percent = static fn (string $load): float => round(100 * (float) $load / $cores, 1);

        return [
            'load1' => (float) $parts[1],
            'load5' => (float) $parts[2],
            'load15' => (float) $parts[3],
            'load1_percent' => $percent($parts[1]),
            'load5_percent' => $percent($parts[2]),
            'load15_percent' => $percent($parts[3]),
            'running_processes' => (int) $parts[4],
            'total_processes' => (int) $parts[5],
        ];
    }

    /**
     * @return array{hostname: string, os: string, architecture: string, kernel: string, uptime: string, cpu_cores: int, php_version: string}
     */
    public function getSystemInfo(): array
    {
        $release = is_readable($this->osReleasePath) ? @parse_ini_file($this->osReleasePath, false, \INI_SCANNER_RAW) : false;

        return [
            'hostname' => gethostname() ?: 'inconnu',
            'os' => $release['PRETTY_NAME'] ?? $release['NAME'] ?? 'inconnu',
            'architecture' => php_uname('m'),
            'kernel' => php_uname('r'),
            'uptime' => $this->readUptime(),
            'cpu_cores' => $this->countCores(),
            'php_version' => \PHP_VERSION,
        ];
    }

    public function formatBytes(int|float $bytes): string
    {
        if ($bytes < 1) {
            return '0 o';
        }

        $units = ['o', 'Ko', 'Mo', 'Go', 'To'];
        $power = min(\count($units) - 1, (int) floor(log($bytes, 1024)));

        return number_format($bytes / 1024 ** $power, 0 === $power ? 0 : 2, ',', ' ').' '.$units[$power];
    }

    /**
     * Compare des compteurs avec ceux de la lecture précédente, gardés dans le cache.
     *
     * @template T
     *
     * @param Counters                                      $counters
     * @param callable(Counters, Counters, float): (T|null) $compute  reçoit l'ancienne lecture, la nouvelle et les secondes écoulées
     *
     * @return T|null null tant qu'il n'y a pas deux lectures à comparer
     */
    private function compareWithPrevious(string $name, array $counters, callable $compute): mixed
    {
        $item = $this->cache->getItem('monitoring.'.$name);
        $previous = $item->isHit() ? $item->get() : null;
        $now = (float) $this->clock->now()->format('U.u');
        $result = null;

        if ($this->isValidReading($previous)) {
            $age = $now - $previous['at'];
            if ($age >= 0 && $age < self::MIN_AGE) {
                return $previous['result'];
            }
            // Une durée négative : l'heure du serveur a été changée.
            if ($age > 0 && $age <= self::MAX_AGE) {
                $result = $compute($previous['stats'], $counters, $age);
            }
        }

        $this->cache->save($item->set(['at' => $now, 'stats' => $counters, 'result' => $result])->expiresAfter(self::MAX_AGE));

        return $result;
    }

    /**
     * Le cache peut venir d'une ancienne version ou être abîmé : on vérifie avant de s'en servir.
     *
     * @phpstan-assert-if-true array{at: float, stats: Counters, result: mixed} $reading
     */
    private function isValidReading(mixed $reading): bool
    {
        if (!\is_array($reading) || !\is_float($reading['at'] ?? null) || !\is_array($reading['stats'] ?? null)) {
            return false;
        }

        foreach ($reading['stats'] as $counters) {
            if (!\is_array($counters) || $counters !== array_filter($counters, is_int(...))) {
                return false;
            }
        }

        return \array_key_exists('result', $reading) && (null === $reading['result'] || \is_array($reading['result']));
    }

    /**
     * @return Counters
     */
    private function readCpuCounters(): array
    {
        $counters = [];

        foreach (explode("\n", $this->read('stat')) as $line) {
            if (1 !== preg_match('/^(cpu\d*)((?:\s+\d+){4,})/', $line, $parts)) {
                continue;
            }

            // user nice system idle iowait irq softirq steal. La suite (guest, guest_nice) est déjà dans user et nice.
            $values = \array_slice(array_map('intval', preg_split('/\s+/', trim($parts[2])) ?: []), 0, 8);
            $counters[$parts[1]] = ['total' => array_sum($values), 'free' => $values[3] + ($values[4] ?? 0)];
        }

        if (!isset($counters['cpu'])) {
            throw new MeasureUnavailableException('Aucune ligne « cpu » dans stat.');
        }

        return $counters;
    }

    /**
     * @return Counters
     */
    private function readNetworkCounters(): array
    {
        $counters = [];

        foreach (explode("\n", $this->read($this->networkFile)) as $line) {
            // Nom de l'interface, octets reçus, sept autres compteurs, octets envoyés.
            if (1 === preg_match('/^\s*([^\s:]+):\s*(\d+)(?:\s+\d+){7}\s+(\d+)/', $line, $parts)) {
                $counters[$parts[1]] = ['received' => (int) $parts[2], 'sent' => (int) $parts[3]];
            }
        }

        if ([] === $counters) {
            throw new MeasureUnavailableException(\sprintf('Aucune interface dans %s.', $this->networkFile));
        }

        return $counters;
    }

    /**
     * @return int des octets
     */
    private function readMemoryLine(string $content, string $name): int
    {
        if (1 !== preg_match('/^'.$name.':\s+(\d+) kB$/m', $content, $parts)) {
            throw new MeasureUnavailableException(\sprintf('Pas de ligne « %s » dans meminfo.', $name));
        }

        return 1024 * (int) $parts[1];
    }

    private function countCores(): int
    {
        $cores = preg_match_all('/^processor\s*:/m', $this->read('cpuinfo'));
        if (!$cores) {
            throw new MeasureUnavailableException('Aucun processeur dans cpuinfo.');
        }

        return $cores;
    }

    private function readUptime(): string
    {
        if (1 !== preg_match('/^(\d+)/', $this->read('uptime'), $parts)) {
            throw new MeasureUnavailableException('Contenu inattendu dans uptime.');
        }
        $seconds = (int) $parts[1];

        return \sprintf('%d j %d h %d min', intdiv($seconds, 86400), intdiv($seconds % 86400, 3600), intdiv($seconds % 3600, 60));
    }

    private function read(string $file): string
    {
        $path = rtrim($this->procPath, '/').'/'.$file;
        $content = is_readable($path) ? @file_get_contents($path) : false;
        if (false === $content) {
            throw new MeasureUnavailableException(\sprintf('Impossible de lire « %s ».', $path));
        }

        return $content;
    }
}
