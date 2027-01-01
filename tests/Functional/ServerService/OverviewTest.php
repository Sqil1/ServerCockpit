<?php

declare(strict_types=1);

namespace App\Tests\Functional\ServerService;

use App\ServerService\ServiceStatusReader;
use App\Tests\Functional\Site\SiteTestCase;
use Symfony\Component\Clock\MockClock;

final class OverviewTest extends SiteTestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = (string) tempnam(sys_get_temp_dir(), 'servercockpit-');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    public function testServicesPage(): void
    {
        $this->writeServices(self::NOW - 30);
        $this->open($this->url('app_service_index'));

        self::assertSame(['En échec', 'En marche', 'En marche'], $this->client->getCrawler()->filter('.state-badge')->each(static fn ($badge) => trim($badge->text())));
        self::assertSelectorTextContains('h1', 'Services et conteneurs');
        self::assertSelectorTextContains('main', 'panne.service');
        self::assertSame(['Service', 'Service', 'Conteneur Incus'], $this->client->getCrawler()->filter('[data-label=Type]')->each(static fn ($cell) => trim($cell->text())));
        self::assertSelectorNotExists('main form, main button');
    }

    public function testServicesPageWithoutAUsableFile(): void
    {
        $this->writeServices(self::NOW - 600);
        $this->open($this->url('app_service_index'));
        self::assertSelectorTextContains('main', 'État inconnu');
        self::assertSelectorTextNotContains('main', 'En marche');

        unlink($this->file);
        $this->open($this->url('app_service_index'));
        self::assertSelectorTextContains('main', 'État inconnu');
        self::assertSelectorTextNotContains('main', $this->file);
    }

    public function testTheDashboardShowsProblemsFirst(): void
    {
        $this->writeServices(self::NOW - 30);
        $fresh = ['last_checked_at' => self::NOW - 60, 'last_success_at' => self::NOW - 60, 'last_duration_ms' => 100, 'last_status_code' => 200];
        $this->storeResult($this->createSite('A, en ligne'), $fresh);
        $this->storeResult($this->createSite('B, certificat'), ['certificate_expires_at' => self::NOW + 86400] + $fresh);
        $this->storeResult($this->createSite('C, ancien'), ['last_checked_at' => self::NOW - 7200] + $fresh);
        $this->storeResult($this->createSite('D <b>hors ligne</b>'), ['consecutive_failures' => 3, 'last_failure' => 'timeout'] + $fresh);
        $this->storeResult($this->createSite('E, archivé'), ['is_archived' => 1]);
        $this->storeResult($this->createSite('F, en pause'), ['is_paused' => 1]);

        $names = ['D <b>hors ligne</b>', 'panne.service', 'C, ancien', 'B, certificat'];
        $crawler = $this->open('/dashboard/');
        self::assertSame(
            ['D <b>hors ligne</b> hors ligne', 'panne.service en échec', 'C, ancien : contrôle trop ancien', 'Certificat de B, certificat'],
            $crawler->filter('#overview [data-list] a')->each(static fn ($name) => $name->text()),
        );
        self::assertSelectorTextSame('#overview-title', '4 problèmes');
        self::assertSelectorTextContains('#overview', '2 sites en ligne sur 4, 1 en pause');
        self::assertSelectorTextContains('#overview', 'Services et conteneurs : 2 en marche sur 3');

        $this->open($this->url('dashboard_api_system_stats'));
        $overview = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR)['overview'];
        self::assertSame($names, array_column($overview['problems'], 'name'));
        // Peu de tiroirs : chacun garde la place que le serveur lui donne.
        self::assertSame(['nginx.service', 'panne.service', 'instance-fictive'], array_column($overview['drawers'], 'name'));
        self::assertSame(['ok', 'danger', 'ok'], array_column($overview['drawers'], 'tone'));
        self::assertSame(['A, en ligne', 'B, certificat', 'C, ancien', 'D <b>hors ligne</b>', 'F, en pause'], array_column($overview['cards'], 'name'));
        self::assertSame(['ok', 'ok', 'warning', 'danger', 'neutral'], array_column($overview['cards'], 'tone'));
    }

    public function testTooManyServicesPutTheWorstFirst(): void
    {
        $states = ['running', 'unknown', 'running', 'starting', 'running', 'running', 'running', 'running', 'running', 'running', 'running', 'running', 'running', 'stopped', 'failed'];
        $this->writeRows(self::NOW, array_map(static fn (string $state, int $i): array => ['name' => 'service-'.$i, 'state' => $state, 'startedAt' => null, 'restarts' => 0, 'shortName' => null], $states, array_keys($states)));
        $crawler = $this->open('/dashboard/');
        $drawers = $crawler->filter('#service-list ul li')->each(static fn ($row) => $row->attr('class'));

        self::assertCount(12, $drawers);
        self::assertSame(['tone-danger', 'tone-danger', 'tone-unknown', 'tone-warning', 'tone-ok'], \array_slice($drawers, 0, 5));
        self::assertSelectorTextSame('#other-drawers', 'et 3 autres');
    }

    /**
     * Un fichier qui n'est plus écrit ne dit plus rien : aucun tiroir ne reste vert.
     */
    public function testAnOldFileLeavesNoGreenDrawer(): void
    {
        $this->writeServices(self::NOW - 600);
        $crawler = $this->open('/dashboard/');

        self::assertCount(3, $crawler->filter('#service-list ul li.tone-unknown'));
        self::assertCount(0, $crawler->filter('#service-list ul li.tone-ok'));
        self::assertSelectorTextNotContains('#service-list', 'En marche');
        self::assertSelectorTextSame('#overview-title', '1 problème');
    }

    public function testEachDrawerLeadsToItsLine(): void
    {
        $this->writeServices(self::NOW);
        $links = $this->open('/dashboard/')->filter('#service-list ul li a')->each(static fn ($link) => (string) $link->attr('href'));
        $page = $this->open($this->url('app_service_index'));

        foreach ($links as $link) {
            self::assertCount(1, $page->filter('[id="'.parse_url($link, \PHP_URL_FRAGMENT).'"]'), $link);
        }
    }

    public function testShortNamesAreShownAndTheExactNameStaysVisible(): void
    {
        $this->writeRows(self::NOW, [
            ['name' => 'exemple@17-principal.service', 'state' => 'failed', 'startedAt' => null, 'restarts' => 0, 'shortName' => 'Base été-1'],
            ['name' => 'panne.service', 'state' => 'failed', 'startedAt' => null, 'restarts' => 0, 'shortName' => null],
        ]);
        $crawler = $this->open('/dashboard/');
        self::assertSame(['Base été-1', 'panne.service'], $crawler->filter('#service-list ul [data-field=name]')->each(static fn ($name) => $name->text()));
        self::assertSame(['Base été-1 en échec', 'panne.service en échec'], $crawler->filter('#overview [data-list] a')->each(static fn ($name) => $name->text()));

        $this->open($this->url('dashboard_api_system_stats'));
        $drawers = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR)['overview']['drawers'];
        self::assertSame([['Base été-1', 'exemple@17-principal.service'], ['panne.service', 'panne.service']], array_map(static fn (array $d): array => [$d['name'], $d['exactName']], $drawers));

        $names = $this->open($this->url('app_service_index'))->filter('[data-label=Nom]')->each(static fn ($cell) => $cell->text());
        self::assertSame(['Base été-1 exemple@17-principal.service', 'panne.service'], $names);
    }

    public function testNothingToReport(): void
    {
        file_put_contents($this->file, json_encode(['version' => 3, 'writtenAt' => self::NOW, 'systemd' => [], 'docker' => [], 'incus' => []]));
        $this->open('/dashboard/');

        self::assertSelectorTextContains('#overview', 'Tout va bien');
        self::assertSelectorTextContains('#overview', 'Aucun site suivi');
    }

    private function open(string $url): \Symfony\Component\DomCrawler\Crawler
    {
        self::ensureKernelShutdown();
        $this->client = static::createClient();
        $this->client->loginUser($this->findUser(self::USER));
        static::getContainer()->set(ServiceStatusReader::class, new ServiceStatusReader($this->file, new MockClock('@'.self::NOW)));

        return $this->client->request('GET', $url);
    }

    private function writeServices(int $writtenAt): void
    {
        $this->writeRows($writtenAt, [['name' => 'nginx.service', 'state' => 'running', 'startedAt' => self::NOW - 7200, 'restarts' => 0, 'shortName' => null], ['name' => 'panne.service', 'state' => 'failed', 'startedAt' => null, 'restarts' => 3, 'shortName' => null]], [['name' => 'instance-fictive', 'state' => 'running', 'startedAt' => self::NOW - 60, 'restarts' => null, 'shortName' => null]]);
    }

    /**
     * @param list<array<string, int|string|null>> $systemd
     * @param list<array<string, int|string|null>> $incus
     */
    private function writeRows(int $writtenAt, array $systemd, array $incus = []): void
    {
        file_put_contents($this->file, json_encode(['version' => 3, 'writtenAt' => $writtenAt, 'systemd' => $systemd, 'docker' => [], 'incus' => $incus]));
    }
}
