<?php

declare(strict_types=1);

namespace App\Tests\Functional\Site;

use App\Entity\Site;
use App\Repository\SiteCheckRepository;
use App\Repository\SiteRepository;
use App\Service\SiteCardBuilder;
use App\Site\Availability;
use App\Site\SiteDays;

final class SiteDaysTest extends SiteTestCase
{
    private const DAY = 86400;

    /**
     * La carte et la page « Sites » ne doivent jamais donner deux pourcentages différents.
     */
    public function testTheSlicesAddUpToTheUsualAvailability(): void
    {
        $site = $this->createSite(watchedSince: self::NOW - 20 * self::DAY - 1234);
        $checks = [];
        for ($i = 0; $i < 4000; ++$i) {
            // Des contrôles irréguliers, des trous, et des échecs à cheval sur deux tranches.
            $checks[self::NOW - 17 - $i * 431 - ($i > 900 ? 5000 : 0)] = 0 !== $i % 37;
        }
        $this->addChecks($site, $checks);

        $days = $this->days($site);
        $usual = static::getContainer()->get(SiteCheckRepository::class)->availability(self::NOW, 30 * self::DAY)[$site->getId()];

        self::assertCount(30, $days);
        self::assertSame($usual->up, array_sum(array_map(static fn (Availability $day): int => $day->up, $days)));
        self::assertSame($usual->down, array_sum(array_map(static fn (Availability $day): int => $day->down, $days)));
        self::assertSame($usual->period, array_sum(array_map(static fn (Availability $day): int => $day->period, $days)));
        foreach ($days as $day) {
            self::assertLessThanOrEqual(self::DAY, $day->checked());
        }
    }

    public function testACheckAcrossTwoSlicesCountsInBoth(): void
    {
        $site = $this->createSite();
        $this->addChecks($site, [self::NOW - self::DAY - 100 => false]);

        $days = $this->days($site);
        self::assertSame([100, 500], [$days[28]->down, $days[29]->down]);
    }

    public function testACheckIsShownAtOnce(): void
    {
        $site = $this->createSite();
        self::assertSame(0, $this->days($site)[29]->checked());

        $this->addChecks($site, [self::NOW - 60 => false]);
        $this->storeResult($site, ['last_checked_at' => self::NOW - 60]);
        self::assertSame(60, $this->days($this->reload($site))[29]->down);
    }

    public function testTheCardSaysSinceWhenAndWhatIsMissing(): void
    {
        $site = $this->createSite(watchedSince: self::NOW - 3 * self::DAY);
        $this->addChecks($site, [self::NOW - 2 * self::DAY - 3600 => false, self::NOW - self::DAY - 9000 => true, self::NOW - 900 => false, self::NOW - 600 => false, self::NOW - 300 => false]);
        $this->storeResult($site, ['last_checked_at' => self::NOW - 300, 'last_success_at' => self::NOW - self::DAY - 9000, 'last_status_code' => 500, 'last_duration_ms' => 100, 'last_failure' => 'wrong_status', 'consecutive_failures' => 3]);
        $site = $this->reload($site);

        $since = static::getContainer()->get(SiteCheckRepository::class)->offlineSince();
        self::assertSame([$site->getId() => self::NOW - 900], $since);

        $card = (new SiteCardBuilder())->build($site, self::NOW, $this->days($site), $since[$site->getId()], '/sites/1');
        self::assertSame('Hors ligne depuis 15 min', $card['state']);
        self::assertSame('3 j', $card['period'], 'Trois jours de suivi ne sont pas trente.');
        self::assertSame(['failure', 'ok', 'failure'], [$card['days'][27], $card['days'][28], $card['days'][29]]);
        self::assertSame('none', $card['days'][0]);
        self::assertStringContainsString('ces dernières 24 heures', $card['daysText']);
        self::assertStringContainsString('sans contrôle', $card['daysText']);
    }

    public function testASiteNeverCheckedHasNoPercentage(): void
    {
        $site = $this->createSite();
        $card = (new SiteCardBuilder())->build($site, self::NOW, $this->days($site), null, '/sites/1');

        self::assertSame(['Pas encore de mesure', 'Jamais contrôlé', 'neutral'], [$card['rate'], $card['state'], $card['tone']]);
        self::assertSame(['none'], array_values(array_unique($card['days'])));
    }

    /**
     * @return list<Availability>
     */
    private function days(Site $site): array
    {
        return static::getContainer()->get(SiteDays::class)->of([$site], self::NOW)[$site->getId()];
    }

    private function reload(Site $site): Site
    {
        $site = static::getContainer()->get(SiteRepository::class)->find($site->getId());
        self::assertInstanceOf(Site::class, $site);

        return $site;
    }
}
