<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\MonitoringSnapshot;
use App\Service\SystemMonitoringService;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;

final class MonitoringSnapshotTest extends TestCase
{
    public function testTheReasonGoesOnceToTheTechnicalLog(): void
    {
        $logger = new class extends AbstractLogger {
            /** @var list<array<mixed>> */
            public array $contexts = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->contexts[] = $context;
            }
        };
        $fixtures = __DIR__.'/../../fixtures';
        $cache = new ArrayAdapter();
        $service = new SystemMonitoringService($fixtures.'/proc', $fixtures.'/os-release', 'net/dev', '/dossier/absent', $cache, new MockClock());
        $snapshot = new MonitoringSnapshot($service, $cache, $logger);

        self::assertSame(['status' => 'unavailable', 'data' => null], $snapshot->take()['disk']);
        $snapshot->take();

        self::assertCount(1, $logger->contexts, 'La page se met à jour sans cesse : une seule ligne suffit.');
        self::assertSame('disk', $logger->contexts[0]['measure']);
        self::assertStringContainsString('/dossier/absent', $logger->contexts[0]['reason']);
    }
}
