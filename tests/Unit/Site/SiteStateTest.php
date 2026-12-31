<?php

declare(strict_types=1);

namespace App\Tests\Unit\Site;

use App\Entity\Site;
use App\Enum\SiteState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SiteStateTest extends TestCase
{
    private const NOW = 1_800_000_000;

    /**
     * @return iterable<string, array{SiteState, array<string, mixed>}>
     */
    public static function states(): iterable
    {
        $online = ['lastCheckedAt' => self::NOW - 60, 'lastSuccessAt' => self::NOW - 60, 'lastDurationMs' => 120];

        yield 'jamais contrôlé' => [SiteState::NeverChecked, []];
        yield 'en ligne' => [SiteState::Online, $online];
        yield 'deux secondes pile' => [SiteState::Online, ['lastDurationMs' => 2000] + $online];
        yield 'lent' => [SiteState::Slow, ['lastDurationMs' => 2001] + $online];
        yield 'un seul échec' => [SiteState::Online, ['consecutiveFailures' => 1, 'lastDurationMs' => 9000] + $online];
        yield 'deux échecs' => [SiteState::Offline, ['consecutiveFailures' => 2] + $online];
        yield 'premier contrôle raté' => [SiteState::NeverChecked, ['lastCheckedAt' => self::NOW - 60, 'consecutiveFailures' => 1]];
        yield 'quinze minutes' => [SiteState::Online, ['lastCheckedAt' => self::NOW - 900] + $online];
        yield 'plus de quinze minutes' => [SiteState::Stale, ['lastCheckedAt' => self::NOW - 901] + $online];
        yield 'hors ligne mais ancien' => [SiteState::Stale, ['lastCheckedAt' => self::NOW - 901, 'consecutiveFailures' => 5] + $online];
        yield 'en pause' => [SiteState::Paused, ['isPaused' => true] + $online];
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('states')]
    public function testState(SiteState $expected, array $values): void
    {
        self::assertSame($expected, self::site($values)->stateAt(self::NOW));
    }

    public function testCertificateAlertStartsFourteenDaysBefore(): void
    {
        foreach ([[null, false], [15 * 86400, false], [14 * 86400, true], [0, true], [-86400, true]] as [$offset, $alert]) {
            $site = self::site(['certificateExpiresAt' => null === $offset ? null : self::NOW + $offset]);
            self::assertSame($alert, $site->hasCertificateAlertAt(self::NOW), (string) $offset);
        }
    }

    public function testChangingTheAddressForgetsTheOldResults(): void
    {
        $site = self::site(['url' => 'http://site-fictif.example/', 'lastCheckedAt' => self::NOW - 60, 'consecutiveFailures' => 4, 'watchedSince' => 5]);
        $site->setUrl('http://site-fictif.example/', self::NOW);
        self::assertSame(SiteState::Offline, $site->stateAt(self::NOW));
        self::assertSame(5, $site->getWatchedSince());

        $site->setUrl('http://site-fictif.example/autre', self::NOW);
        self::assertSame(SiteState::NeverChecked, $site->stateAt(self::NOW));
        self::assertSame(self::NOW, $site->getWatchedSince());
    }

    /**
     * @param array<string, mixed> $values
     */
    private static function site(array $values): Site
    {
        $site = new Site(self::NOW);
        foreach ($values as $property => $value) {
            (new \ReflectionProperty(Site::class, $property))->setValue($site, $value);
        }

        return $site;
    }
}
