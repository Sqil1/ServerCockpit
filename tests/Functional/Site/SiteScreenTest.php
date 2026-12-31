<?php

declare(strict_types=1);

namespace App\Tests\Functional\Site;

use App\Entity\Site;
use App\Site\SiteAddressGuard;
use App\Site\SiteAddressGuardInterface;
use PHPUnit\Framework\Attributes\DataProvider;

final class SiteScreenTest extends SiteTestCase
{
    public function testAnAdministratorManagesASite(): void
    {
        $this->client->loginUser($this->findUser(self::ADMIN));
        $this->client->request('GET', $this->url('app_site_index'));
        self::assertSelectorTextContains('.empty-state', 'Aucun site');

        $this->submitSite($this->url('app_site_new'), ['name' => 'Blog fictif', 'url' => 'https://site-fictif.example/']);
        self::assertResponseRedirects();
        $site = $this->onlySite();
        self::assertSame(['Blog fictif', 200, null], [$site->getName(), $site->getExpectedStatus(), $site->getExpectedText()]);

        $this->submitSite($this->url('app_site_edit', ['id' => $site->getId()]), ['name' => 'Blog', 'expectedStatus' => '301', 'expectedText' => 'Bonjour']);
        self::assertResponseRedirects();
        $site = $this->onlySite();
        self::assertSame(['Blog', 301, 'Bonjour'], [$site->getName(), $site->getExpectedStatus(), $site->getExpectedText()]);

        foreach (['pause' => [true, false], 'resume' => [false, false], 'archive' => [false, true], 'restore' => [false, false]] as $action => $expected) {
            $crawler = $this->client->request('GET', $this->url('app_site_show', ['id' => $site->getId()]));
            $this->client->submit($crawler->filter('form[action$="/'.$action.'"]')->form());
            self::assertResponseRedirects();
            self::assertSame($expected, [$this->onlySite()->isPaused(), $this->onlySite()->isArchived()], $action);
        }

        $actions = $this->entityManager()->getConnection()->fetchFirstColumn("SELECT action FROM audit_log WHERE entity_type = 'Site' ORDER BY id");
        self::assertSame(['CREATE', 'UPDATE', 'UPDATE', 'UPDATE', 'UPDATE', 'UPDATE'], $actions);
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function badValues(): iterable
    {
        yield 'adresse privée' => [['url' => 'http://192.168.1.1/'], 'Services'];
        yield 'nom qui mène à une adresse privée' => [['url' => 'http://interne.example/'], 'Services'];
        yield 'identifiant' => [['url' => 'https://moi:cle@site-fictif.example/'], 'identifiant'];
        yield 'paramètre' => [['url' => 'https://site-fictif.example/?cle=1'], '« ? »'];
        yield 'autre protocole' => [['url' => 'ftp://site-fictif.example/'], 'http'];
        yield 'adresse vide' => [['url' => ''], 'adresse'];
        yield 'nom vide' => [['name' => ''], 'nom'];
        yield 'code impossible' => [['expectedStatus' => '42'], 'code'];
        yield 'code vide' => [['expectedStatus' => ''], 'code'];
        yield 'code en lettres' => [['expectedStatus' => 'abc'], 'code'];
        yield 'texte trop long' => [['expectedText' => str_repeat('a', 201)], '200'];
    }

    /**
     * @param array<string, string> $values
     */
    #[DataProvider('badValues')]
    public function testBadValuesAreRefused(array $values, string $message): void
    {
        $this->client->loginUser($this->findUser(self::ADMIN));
        $this->submitSite($this->url('app_site_new'), $values + ['name' => 'Site', 'url' => 'https://site-fictif.example/']);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsStringIgnoringCase($message, $this->client->getCrawler()->filter('.invalid-feedback')->text());
        self::assertSame(0, $this->entityManager()->getRepository(Site::class)->count([]));
        self::assertStringNotContainsString('moi:cle', (string) json_encode($this->entityManager()->getConnection()->fetchAllAssociative('SELECT * FROM audit_log')));
    }

    public function testNoMoreThanTwentyActiveSites(): void
    {
        for ($i = 1; $i <= 20; ++$i) {
            $site = $this->createSite('Site '.$i);
        }
        $archived = $this->createSite('Archivé');
        $this->storeResult($archived, ['is_archived' => 1]);
        $this->client->loginUser($this->findUser(self::ADMIN));

        $this->submitSite($this->url('app_site_new'), ['name' => 'De trop', 'url' => 'https://site-fictif.example/']);
        self::assertResponseStatusCodeSame(422);

        $crawler = $this->client->request('GET', $this->url('app_site_show', ['id' => $archived->getId()]));
        $this->client->submit($crawler->filter('form[action$="/restore"]')->form());
        self::assertSelectorTextContains('.alert-danger', '20', (string) $this->client->followRedirect()->text());
        self::assertSame(20, $this->entityManager()->getRepository(Site::class)->count(['isArchived' => false]));
    }

    public function testAUserReadsButDoesNotSeeTheControls(): void
    {
        $site = $this->createSite();
        $archived = $this->createSite('Ancien site');
        $this->storeResult($archived, ['is_archived' => 1]);
        $this->client->loginUser($this->findUser(self::USER));

        $this->client->request('GET', $this->url('app_site_index'));
        self::assertSelectorTextContains('main', 'Site fictif');
        self::assertSelectorTextNotContains('main', 'Ancien site');
        self::assertSelectorNotExists('main a[href*="/admin/"]');
        $this->client->request('GET', $this->url('app_site_show', ['id' => $site->getId()]));
        self::assertSelectorNotExists('main form');
        $this->client->request('GET', $this->url('app_site_show', ['id' => $archived->getId()]));
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheDetailsTellWhatWasNotChecked(): void
    {
        $site = $this->createSite();
        // Douze heures de contrôles, dont une panne de vingt minutes, sur les vingt-quatre dernières heures.
        $checks = [];
        for ($i = 0; $i < 144; ++$i) {
            $checks[self::NOW - 12 * 3600 + $i * 300] = $i < 100 || $i >= 104;
        }
        $this->addChecks($site, $checks);
        $this->storeResult($site, ['last_checked_at' => self::NOW - 300, 'last_success_at' => self::NOW - 300, 'last_status_code' => 200, 'last_duration_ms' => 100, 'certificate_expires_at' => self::NOW + 10 * 86400]);
        $this->client->loginUser($this->findUser(self::USER));
        $crawler = $this->client->request('GET', $this->url('app_site_show', ['id' => $site->getId()]));

        $text = $crawler->filter('main')->text();
        // 20 minutes sur 12 heures : 97,22 %, et les 12 autres heures ne comptent pas.
        self::assertStringContainsString('97,22 %', $text);
        self::assertStringContainsString('12 h sans contrôle', $text);
        self::assertStringContainsString('20 min', $crawler->filter('.outages')->text());
        self::assertStringContainsString('Le certificat expire dans 10 jours', $text);
        self::assertStringContainsString('En ligne', $crawler->filter('.state-badge')->text());
    }

    public function testProductionUsesTheRealGuard(): void
    {
        self::assertInstanceOf(SiteAddressGuard::class, static::getContainer()->get(SiteAddressGuardInterface::class));
    }

    /**
     * @param array<string, string> $values
     */
    private function submitSite(string $url, array $values): void
    {
        $form = $this->client->request('GET', $url)->filter('form[name=site]')->form();
        foreach ($values as $name => $value) {
            $form['site['.$name.']'] = $value;
        }
        $this->client->submit($form);
    }

    private function onlySite(): Site
    {
        $this->entityManager()->clear();
        $sites = $this->entityManager()->getRepository(Site::class)->findAll();
        self::assertCount(1, $sites);

        return $sites[0];
    }
}
