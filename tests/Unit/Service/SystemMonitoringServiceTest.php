<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Exception\MeasureUnavailableException;
use App\Service\SystemMonitoringService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Filesystem;

final class SystemMonitoringServiceTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../fixtures';

    private string $proc;
    private MockClock $clock;
    private CacheItemPoolInterface $cache;

    protected function setUp(): void
    {
        // Une copie, pour pouvoir changer les compteurs d'une mesure à l'autre.
        $this->proc = sys_get_temp_dir().'/servercockpit-'.bin2hex(random_bytes(6));
        (new Filesystem())->mirror(self::FIXTURES.'/proc', $this->proc);
        $this->clock = new MockClock('2026-12-31 12:00:00');
        $this->cache = new ArrayAdapter();
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->proc);
    }

    public function testMemory(): void
    {
        $memory = $this->service()->getMemoryUsage();

        self::assertSame(50.0, $memory['percentage']);
        self::assertSame('16,00 Go', $memory['formatted']['total']);
        self::assertSame('8,00 Go', $memory['formatted']['used']);
    }

    public function testLoad(): void
    {
        $load = $this->service()->getLoadAverage();

        // Deux processeurs : une charge de 1 occupe la moitié de la machine.
        self::assertSame([0.5, 1.0, 1.5], [$load['load1'], $load['load5'], $load['load15']]);
        self::assertSame([25.0, 50.0, 75.0], [$load['load1_percent'], $load['load5_percent'], $load['load15_percent']]);
        self::assertSame([2, 345], [$load['running_processes'], $load['total_processes']]);
    }

    public function testSystem(): void
    {
        $system = $this->service()->getSystemInfo();

        self::assertSame('Linux fictif 1.0', $system['os']);
        self::assertSame(2, $system['cpu_cores']);
        self::assertSame('1 j 2 h 3 min', $system['uptime']);
    }

    public function testDiskPathIsAdjustable(): void
    {
        self::assertGreaterThan(0, $this->service()->getDiskUsage()['total']);

        $this->expectException(MeasureUnavailableException::class);
        $this->service(diskPath: '/dossier/absent')->getDiskUsage();
    }

    public function testCpuMatchesASecondCalculation(): void
    {
        // user nice system idle iowait irq softirq steal guest guest_nice
        $before = [1000, 100, 500, 8000, 400, 10, 20, 30, 200, 5];
        $after = [1700, 130, 640, 8900, 460, 15, 32, 41, 650, 25];
        $this->writeCpu($before);
        self::assertNull($this->service()->getCpuUsage(), 'Une seule mesure ne donne aucun pourcentage.');

        $this->clock->sleep(5);
        $this->writeCpu($after);

        // Second calcul, écrit à part : on additionne le temps occupé, au lieu de retirer le temps libre.
        // « guest » est déjà compté dans « user », et « guest_nice » dans « nice ».
        $busy = (1700 - 1000) + (130 - 100) + (640 - 500) + (15 - 10) + (32 - 20) + (41 - 30);
        $free = (8900 - 8000) + (460 - 400);
        self::assertSame(round(100 * $busy / ($busy + $free), 1), $this->service()->getCpuUsage()['total'] ?? null);
    }

    public function testCpuCoresAreNamedAndSeparated(): void
    {
        $this->service()->getCpuUsage();
        $this->clock->sleep(5);
        file_put_contents($this->proc.'/stat', "cpu  1100 100 500 8100 400 0 0 0 0 0\ncpu0 700 60 300 3840 200 0 0 0 0 0\ncpu1 400 40 200 4260 200 0 0 0 0 0\n");

        self::assertSame(['total' => 50.0, 'cores' => [['name' => 'Cœur 0', 'percentage' => 100.0], ['name' => 'Cœur 1', 'percentage' => 0.0]]], $this->service()->getCpuUsage());
    }

    public function testResultIsKeptForTwoSeconds(): void
    {
        $this->service()->getCpuUsage();
        $this->clock->sleep(3);
        $this->writeCpu([1100, 100, 500, 8100, 400, 0, 0, 0, 0, 0]);
        $first = $this->service()->getCpuUsage();
        self::assertSame(50.0, $first['total'] ?? null);

        $this->clock->sleep(1);
        $this->writeCpu([9100, 100, 500, 8100, 400, 0, 0, 0, 0, 0]);
        self::assertSame($first, $this->service()->getCpuUsage());
    }

    public function testCountersRestartingFromZeroGiveNoFalseNumber(): void
    {
        $this->service()->getCpuUsage();
        $this->service()->getNetworkStats();

        $this->clock->sleep(5);
        $this->writeCpu([10, 0, 5, 80, 4, 0, 0, 0, 0, 0]);
        $this->writeNetwork(['eth0' => [100, 200]]);
        self::assertNull($this->service()->getCpuUsage());
        self::assertNull($this->service()->getNetworkStats());

        // La mesure suivante repart normalement.
        $this->clock->sleep(5);
        $this->writeCpu([20, 0, 5, 90, 4, 0, 0, 0, 0, 0]);
        $this->writeNetwork(['eth0' => [100 + 5 * 1024, 200]]);
        self::assertSame(50.0, $this->service()->getCpuUsage()['total'] ?? null);
        self::assertSame('1,00 Ko/s', $this->service()->getNetworkStats()[0]['received'] ?? null);
    }

    public function testNetworkRateUsesTheRealElapsedTime(): void
    {
        $this->service()->getNetworkStats();
        $this->clock->sleep(2.5);
        $this->writeNetwork(['lo' => [500000, 500000], 'eth0' => [1000000 + 2560, 2000000 + 5120]]);

        self::assertSame([
            ['name' => 'lo', 'received' => '0 o/s', 'sent' => '0 o/s'],
            ['name' => 'eth0', 'received' => '1,00 Ko/s', 'sent' => '2,00 Ko/s'],
        ], $this->service()->getNetworkStats());
    }

    public function testNetworkFileIsAdjustable(): void
    {
        // Dans un conteneur, le réseau de l'hôte se lit dans « 1/net/dev ».
        (new Filesystem())->mkdir($this->proc.'/1/net');
        (new Filesystem())->rename($this->proc.'/net/dev', $this->proc.'/1/net/dev');

        self::assertNull($this->service(networkFile: '1/net/dev')->getNetworkStats());
        $this->expectException(MeasureUnavailableException::class);
        $this->service()->getNetworkStats();
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function brokenCaches(): iterable
    {
        yield 'texte' => ['n\'importe quoi'];
        yield 'tableau vide' => [[]];
        yield 'mauvais contenu' => [['at' => 'hier', 'stats' => 12, 'result' => 'x']];
        yield 'mesures incomplètes' => [['at' => (float) strtotime('2026-12-31 11:59:55'), 'stats' => ['cpu' => 'x'], 'result' => null]];
    }

    #[DataProvider('brokenCaches')]
    public function testBrokenCacheIsIgnored(mixed $content): void
    {
        foreach (['cpu', 'network'] as $name) {
            $this->cache->save($this->cache->getItem('monitoring.'.$name)->set($content));
        }

        self::assertNull($this->service()->getCpuUsage());
        self::assertNull($this->service()->getNetworkStats());
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function unreadableFiles(): iterable
    {
        foreach (['stat' => 'getCpuUsage', 'meminfo' => 'getMemoryUsage', 'loadavg' => 'getLoadAverage', 'net/dev' => 'getNetworkStats', 'cpuinfo' => 'getSystemInfo', 'uptime' => 'getSystemInfo'] as $file => $method) {
            yield $file.' absent' => [$file, $method, 'absent'];
            yield $file.' vide' => [$file, $method, ''];
            yield $file.' abîmé' => [$file, $method, "?\n?\n?\n"];
        }
    }

    #[DataProvider('unreadableFiles')]
    public function testUnreadableFileIsReportedAsUnavailable(string $file, string $method, string $content): void
    {
        'absent' === $content ? unlink($this->proc.'/'.$file) : file_put_contents($this->proc.'/'.$file, $content);

        $this->expectException(MeasureUnavailableException::class);
        $this->service()->{$method}();
    }

    /**
     * @return iterable<array{int|float, string}>
     */
    public static function sizes(): iterable
    {
        yield [0, '0 o'];
        yield [-2048, '0 o'];
        yield [512, '512 o'];
        yield [1024, '1,00 Ko'];
        yield [1048576, '1,00 Mo'];
        yield [5242880, '5,00 Mo'];
        yield [1073741824, '1,00 Go'];
        yield [1099511627776, '1,00 To'];
        yield [1024 ** 5, '1 024,00 To'];
    }

    #[DataProvider('sizes')]
    public function testFormatBytes(int|float $bytes, string $expected): void
    {
        self::assertSame($expected, $this->service()->formatBytes($bytes));
    }

    private function service(string $networkFile = 'net/dev', string $diskPath = '/'): SystemMonitoringService
    {
        // Un service neuf à chaque appel, comme d'une requête à l'autre : seul le cache fait le lien.
        return new SystemMonitoringService($this->proc, self::FIXTURES.'/os-release', $networkFile, $diskPath, $this->cache, $this->clock);
    }

    /**
     * @param list<int> $values
     */
    private function writeCpu(array $values): void
    {
        file_put_contents($this->proc.'/stat', 'cpu  '.implode(' ', $values)."\n");
    }

    /**
     * @param array<string, array{int, int}> $interfaces octets reçus et envoyés
     */
    private function writeNetwork(array $interfaces): void
    {
        $lines = ["Inter-| Receive | Transmit\n", " face |bytes |bytes\n"];
        foreach ($interfaces as $name => [$received, $sent]) {
            $lines[] = \sprintf("%6s: %d 1 0 0 0 0 0 0 %d 1 0 0 0 0 0 0\n", $name, $received, $sent);
        }
        file_put_contents($this->proc.'/net/dev', $lines);
    }
}
