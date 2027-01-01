<?php

declare(strict_types=1);

namespace App\Tests\Functional\Site;

use App\Entity\Site;
use App\Enum\CheckFailure;
use App\Enum\SiteState;
use App\Repository\SiteCheckRepository;
use App\Repository\SiteRepository;
use App\Site\SiteCheckerInterface;
use App\Site\SiteCheckResult;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Lock\LockFactory;

final class SiteCheckTest extends SiteTestCase
{
    public function testTwoFailuresInARowMeanOffline(): void
    {
        $site = $this->createSite();
        $states = [];
        foreach ([null, CheckFailure::Timeout, null, CheckFailure::Timeout, CheckFailure::Connection, CheckFailure::Connection, null] as $i => $failure) {
            self::mockTime('@'.(self::NOW + 300 * $i));
            $this->runCheck(new SiteCheckResult($failure, null === $failure ? 200 : null, 150, null === $failure ? self::NOW + 86400 : null));
            $fresh = $this->reload($site);
            $states[] = $fresh->stateAt(self::NOW + 300 * $i);
            self::assertSame(self::NOW + 86400, $fresh->getCertificateExpiresAt(), 'Un échec n\'efface pas la date connue.');
        }

        self::assertSame([SiteState::Online, SiteState::Online, SiteState::Online, SiteState::Online, SiteState::Offline, SiteState::Offline, SiteState::Online], $states);
        self::assertSame(7, $this->countChecks());
        self::assertSame(0, (int) $this->entityManager()->getConnection()->fetchOne("SELECT COUNT(*) FROM audit_log WHERE action = 'UPDATE'"), 'Un contrôle n\'est pas un geste : rien au journal d\'audit.');
    }

    /**
     * PostgreSQL range les dates vides à la fin, MySQL au début.
     */
    public function testANeverCheckedSiteComesFirst(): void
    {
        $this->storeResult($this->createSite('Récent'), ['last_checked_at' => self::NOW - 60]);
        $this->storeResult($this->createSite('Ancien'), ['last_checked_at' => self::NOW - 600]);
        $this->createSite('Jamais');

        $names = array_map(static fn (Site $site): string => $site->getName(), static::getContainer()->get(SiteRepository::class)->findToCheck());
        self::assertSame(['Jamais', 'Ancien', 'Récent'], $names);
    }

    public function testSitesAreSortedAsInADictionary(): void
    {
        foreach (['zèbre', 'Éclair', 'abricot', 'Banane', 'eclat'] as $name) {
            $this->createSite($name);
        }

        $names = array_map(static fn (Site $site): string => $site->getName(), static::getContainer()->get(SiteRepository::class)->findByArchived(false));
        self::assertSame(['abricot', 'Banane', 'Éclair', 'eclat', 'zèbre'], $names);
    }

    /**
     * Un entier ordinaire de PostgreSQL s'arrête en janvier 2038.
     */
    public function testDatesAfter2038AreAccepted(): void
    {
        $now = 2_200_000_000;
        $site = $this->createSite(watchedSince: $now - 1000);
        self::mockTime('@'.$now);
        $this->runCheck(new SiteCheckResult(null, 200, 100, $now + 20 * 365 * 86400));

        $fresh = $this->reload($site);
        self::assertSame([$now, $now, $now + 20 * 365 * 86400], [$fresh->getLastCheckedAt(), $fresh->getLastSuccessAt(), $fresh->getCertificateExpiresAt()]);
        self::assertSame(0, static::getContainer()->get(SiteCheckRepository::class)->availability($now, 86400)[$site->getId()]->down);
    }

    public function testPausedAndArchivedSitesAreNotChecked(): void
    {
        $this->storeResult($this->createSite('En pause'), ['is_paused' => 1]);
        $this->storeResult($this->createSite('Archivé'), ['is_archived' => 1]);
        $this->runCheck(new SiteCheckResult(null, 200, 100, null));

        self::assertSame(0, $this->countChecks());
    }

    public function testAResultForAnOldAddressIsDropped(): void
    {
        $site = $this->createSite();
        $this->runCheck(new SiteCheckResult(null, 200, 100, null), function () use ($site): void {
            $this->entityManager()->getConnection()->update('site', ['url' => 'https://nouveau.example/'], ['id' => $site->getId()]);
        });

        self::assertSame(0, $this->countChecks());
        self::assertSame(SiteState::NeverChecked, $this->reload($site)->stateAt(self::NOW));
    }

    public function testTwoRunsDoNotOverlap(): void
    {
        $this->createSite();
        $lock = static::getContainer()->get(LockFactory::class)->createLock('app-sites-check');
        self::assertTrue($lock->acquire());
        $tester = $this->runCheck(new SiteCheckResult(null, 200, 100, null));
        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('déjà en cours', $tester->getDisplay());
        self::assertSame(0, $this->countChecks());

        $lock->release();
        $this->runCheck(new SiteCheckResult(null, 200, 100, null));
        self::assertSame(1, $this->countChecks());
    }

    public function testAnUnexpectedErrorOnOneSiteDoesNotStopTheOthers(): void
    {
        $this->createSite('Premier');
        $this->createSite('Second');
        $calls = 0;
        $tester = $this->runCheck(new SiteCheckResult(null, 200, 100, null), static function () use (&$calls): void {
            if (1 === ++$calls) {
                throw new \RuntimeException('imprévu');
            }
        });

        self::assertSame(1, $tester->getStatusCode(), 'La panne du contrôle doit se voir dans systemd.');
        self::assertSame(1, $this->countChecks());
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function windows(): iterable
    {
        yield '24 heures, site ancien' => [86400, 40 * 86400, 7];
        yield '30 jours, site ancien' => [30 * 86400, 40 * 86400, 11];
        yield '24 heures, site de 5 heures' => [86400, 5 * 3600, 3];
    }

    #[DataProvider('windows')]
    public function testAvailabilityMatchesASecondCalculation(int $window, int $age, int $seed): void
    {
        $site = $this->createSite(watchedSince: self::NOW - $age);
        $other = $this->createSite('Autre site');
        $this->addChecks($other, [self::NOW - 100 => false]);

        // Des contrôles irréguliers, avec des échecs et de longs trous. Le hasard est fixé.
        $random = new \Random\Randomizer(new \Random\Engine\Mt19937($seed));
        $checks = [];
        for ($at = self::NOW - 31 * 86400; $at <= self::NOW; $at += 1 === $random->getInt(1, 200) ? $random->getInt(3600, 40000) : $random->getInt(290, 320)) {
            $checks[$at] = $random->getInt(1, 10) > 2;
        }
        $this->addChecks($site, $checks);

        // Second calcul, écrit à part : minute par minute serait faux aux bords, on compte donc seconde par seconde.
        $up = $down = 0;
        $times = array_keys($checks);
        $i = -1;
        for ($second = self::NOW - 31 * 86400; $second < self::NOW; ++$second) {
            while (isset($times[$i + 1]) && $times[$i + 1] <= $second) {
                ++$i;
            }
            if ($second < max(self::NOW - $window, self::NOW - $age) || $i < 0 || $times[$i] < self::NOW - $age || $second - $times[$i] >= 600) {
                continue;
            }
            $checks[$times[$i]] ? ++$up : ++$down;
        }

        $availability = static::getContainer()->get(SiteCheckRepository::class)->availability(self::NOW, $window)[$site->getId()];
        self::assertSame([$up, $down], [$availability->up, $availability->down]);
        self::assertSame(min($window, $age) - $up - $down, $availability->unchecked());
        self::assertGreaterThan(0, $availability->unchecked());
    }

    public function testPurgeKeepsThirtyDays(): void
    {
        $site = $this->createSite();
        $midnight = (new \DateTimeImmutable('@'.self::NOW))->setTimezone(new \DateTimeZone(date_default_timezone_get()))->setTime(0, 0)->modify('-30 days')->getTimestamp();
        $this->addChecks($site, [$midnight - 86400 => true, $midnight - 1 => true, $midnight => true, self::NOW => true]);

        $tester = $this->command('app:sites:purge');
        $tester->execute(['--dry-run' => true]);
        self::assertStringContainsString('2 ', $tester->getDisplay());
        self::assertSame(4, $this->countChecks());

        $this->command('app:sites:purge')->execute([]);
        self::assertSame(2, $this->countChecks());
        self::assertSame(1, $this->entityManager()->getRepository(Site::class)->count([]));
    }

    private function runCheck(SiteCheckResult $result, ?\Closure $before = null): CommandTester
    {
        $checker = new class($result, $before) implements SiteCheckerInterface {
            public function __construct(private readonly SiteCheckResult $result, private readonly ?\Closure $before)
            {
            }

            public function check(string $url, int $expectedStatus, ?string $expectedText): SiteCheckResult
            {
                null === $this->before || ($this->before)();

                return $this->result;
            }
        };
        self::ensureKernelShutdown();
        $this->client = static::createClient();
        static::getContainer()->set(SiteCheckerInterface::class, $checker);
        $tester = $this->command('app:sites:check');
        $tester->execute([]);

        return $tester;
    }

    private function command(string $name): CommandTester
    {
        return new CommandTester((new Application(static::getContainer()->get('kernel')))->find($name));
    }

    private function reload(Site $site): Site
    {
        $this->entityManager()->clear();
        $fresh = static::getContainer()->get(SiteRepository::class)->find($site->getId());
        self::assertInstanceOf(Site::class, $fresh);

        return $fresh;
    }

    private function countChecks(): int
    {
        return (int) $this->entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM site_check');
    }
}
