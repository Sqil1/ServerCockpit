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
        self::assertSame(['Service', 'Service', 'Conteneur'], $this->client->getCrawler()->filter('[data-label=Type]')->each(static fn ($cell) => trim($cell->text())));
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
        self::assertSame($names, $crawler->filter('#overview [data-list] [data-field=name]')->each(static fn ($name) => $name->text()));
        self::assertSelectorTextContains('#overview', '2 sites en ligne sur 4, 1 en pause');
        self::assertSelectorTextContains('#overview', 'Services et conteneurs : 2 en marche sur 3');

        $this->open($this->url('dashboard_api_system_stats'));
        $overview = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR)['overview'];
        self::assertSame($names, array_column($overview['problems'], 'name'));
    }

    public function testNothingToReport(): void
    {
        file_put_contents($this->file, json_encode(['version' => 2, 'writtenAt' => self::NOW, 'systemd' => [], 'docker' => [], 'incus' => []]));
        $this->open('/dashboard/');

        self::assertSelectorTextContains('#overview', 'Aucun problème');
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
        file_put_contents($this->file, json_encode([
            'version' => 2,
            'writtenAt' => $writtenAt,
            'systemd' => [['name' => 'nginx.service', 'state' => 'running', 'startedAt' => self::NOW - 7200, 'restarts' => 0], ['name' => 'panne.service', 'state' => 'failed', 'startedAt' => null, 'restarts' => 3]],
            'docker' => [],
            'incus' => [['name' => 'instance-fictive', 'state' => 'running', 'startedAt' => self::NOW - 60, 'restarts' => null]],
        ]));
    }
}
