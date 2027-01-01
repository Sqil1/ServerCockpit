<?php

declare(strict_types=1);

namespace App\Tests\Functional\Command;

use App\Command\PurgeAuditLogCommand;
use App\Entity\AuditLog;
use App\Repository\AuditLogRepository;
use App\Service\AuditLogger;
use App\Tests\Support\FunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;

final class PurgeAuditLogCommandTest extends FunctionalTestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function days(): iterable
    {
        yield 'jour ordinaire' => ['2026-12-15 14:30:00', '2026-06-15', '2026-11-15'];
        yield 'mois plus court' => ['2026-08-31 09:00:00', '2026-02-28', '2026-08-01'];
        yield 'changement d\'année' => ['2027-01-31 00:00:00', '2026-07-31', '2027-01-01'];
    }

    #[DataProvider('days')]
    public function testLastDayIsKeptAndThePreviousOneIsDeleted(string $now, string $lastLogDay, string $lastViewDay): void
    {
        $kept = [
            ['LOGIN', $lastLogDay.' 00:00:00'],
            ['PAGE_VIEW', $lastViewDay.' 00:00:00'],
            ['UPDATE', $now],
        ];
        $deleted = [
            ['LOGIN', (new \DateTimeImmutable($lastLogDay))->modify('-1 second')->format('Y-m-d H:i:s')],
            ['PAGE_VIEW', (new \DateTimeImmutable($lastViewDay))->modify('-1 second')->format('Y-m-d H:i:s')],
        ];
        foreach ([...$kept, ...$deleted] as [$action, $date]) {
            $this->entityManager()->persist((new AuditLog())->setAction($action)->setCreatedAt(new \DateTimeImmutable($date)));
        }
        $this->entityManager()->flush();

        // Le mode qui compte n'efface rien.
        $display = $this->purge($now, ['--dry-run' => true]);
        self::assertStringContainsString('1 visite(s) de page', $display);
        self::assertStringContainsString('1 autre(s) ligne(s)', $display);
        self::assertCount(5, $this->rows());

        $this->purge($now);
        $rows = $this->rows();
        self::assertSame('PURGE', array_pop($rows)[0], 'La purge laisse sa propre trace.');
        self::assertSame($kept, $rows);

        // Relancée, elle ne trouve plus rien et n'ajoute pas de ligne.
        $this->purge($now);
        self::assertCount(4, $this->rows());
    }

    public function testMoreLinesThanOneBatch(): void
    {
        $this->entityManager()->getConnection()->executeStatement(
            "INSERT INTO audit_log (action, created_at) SELECT 'PAGE_VIEW', '2020-01-01' FROM generate_series(1, 12000)"
        );

        self::assertStringContainsString('12000 visite(s)', $this->purge('2026-12-15'));
        self::assertCount(1, $this->rows());
    }

    /**
     * @param array<string, mixed> $options
     */
    private function purge(string $now, array $options = []): string
    {
        $container = static::getContainer();
        $tester = new CommandTester(new PurgeAuditLogCommand(
            $container->get(AuditLogRepository::class),
            $container->get(AuditLogger::class),
            new MockClock($now),
        ));
        self::assertSame(0, $tester->execute($options));

        return preg_replace('/[\s!]+/', ' ', $tester->getDisplay()) ?? '';
    }

    /**
     * @return list<array{string, string}>
     */
    private function rows(): array
    {
        return array_map(
            static fn (array $row): array => [$row['action'], $row['created_at']],
            $this->entityManager()->getConnection()->fetchAllAssociative('SELECT action, created_at FROM audit_log ORDER BY id'),
        );
    }
}
