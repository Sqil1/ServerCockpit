<?php

declare(strict_types=1);

namespace App\Tests\Functional\Screen;

use App\DataFixtures\TestUserFixtures;
use App\Entity\AuditLog;
use App\Service\SystemMonitoringService;
use App\Tests\Support\FunctionalTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;

final class ScreenTest extends FunctionalTestCase
{
    public function testHomeLeadsToTheDashboard(): void
    {
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/login');

        $this->client->loginUser($this->findUser(self::USER));
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/dashboard/');
    }

    public function testTheApiIsNeverTheDestinationAfterLogin(): void
    {
        $this->client->request('GET', $this->url('dashboard_api_system_stats'));
        $this->login(self::USER, TestUserFixtures::USER_PASSWORD);

        self::assertResponseRedirects('/dashboard/');
    }

    public function testARealPageIsStillTheDestinationAfterLogin(): void
    {
        $this->client->request('GET', $this->url('app_user_index'));
        $this->login(self::ADMIN, TestUserFixtures::ADMIN_PASSWORD);

        self::assertResponseRedirects('http://localhost'.$this->url('app_user_index'));
    }

    public function testMenuDependsOnTheRoleAndMarksTheCurrentPage(): void
    {
        $this->client->loginUser($this->findUser(self::USER));
        $menu = $this->client->request('GET', '/dashboard/')->filter('.menu a');
        self::assertSame(['Système', 'Sites', 'Services'], $menu->each(static fn ($link) => trim($link->text())));

        $this->client->loginUser($this->findUser(self::ADMIN));
        $crawler = $this->client->request('GET', $this->url('app_user_index'));
        $menu = $crawler->filter('.menu a');
        self::assertSame(['Système', 'Sites', 'Services', 'Journal', 'Comptes'], $menu->each(static fn ($link) => trim($link->text())));
        self::assertSame(
            ['/dashboard/', $this->url('app_site_index'), $this->url('app_service_index'), $this->url('app_audit_log_index'), $this->url('app_user_index')],
            $menu->each(static fn ($link) => $link->attr('href')),
        );
        self::assertSame(['Comptes'], $crawler->filter('.menu a[aria-current=page]')->each(static fn ($link) => trim($link->text())));
    }

    /**
     * La machine et la courbe n'existent qu'avec le script. Tout le reste se lit sans lui.
     */
    public function testTheDashboardIsReadableWithoutScript(): void
    {
        $this->useMonitoring('/', self::proc());
        $crawler = $this->client->request('GET', '/dashboard/');

        foreach (['#machine', '#hood', '#controls', '#cpu-curve'] as $scripted) {
            self::assertNotNull($crawler->filter($scripted)->attr('hidden'), $scripted);
        }
        foreach (['#service-list', '#overview', '#sites'] as $always) {
            self::assertNull($crawler->filter($always)->attr('hidden'), $always);
        }
        self::assertNotNull($crawler->filter('#all-measures')->attr('open'));
        self::assertSelectorTextContains('#all-measures', 'Noyau');
        self::assertCount(3, $crawler->filter('.levels progress[value]'));
    }

    public function testFirstDisplaySaysItIsWaiting(): void
    {
        $this->useMonitoring('/', self::proc());
        $crawler = $this->client->request('GET', '/dashboard/');

        self::assertSame('waiting', $crawler->filter('[data-block=cpu]')->attr('data-status'));
        self::assertSelectorTextContains('[data-block=cpu]', 'Première mesure en cours');
        self::assertSame('ok', $crawler->filter('[data-block=load]')->attr('data-status'), 'La charge ne dépend pas du processeur.');
    }

    public function testOneUnreadableMeasureDoesNotHideTheOthers(): void
    {
        // Le dossier du disque n'existe pas ; tout le reste se lit.
        $this->useMonitoring('/dossier/secret/absent', self::proc());
        $crawler = $this->client->request('GET', '/dashboard/');

        self::assertResponseIsSuccessful();
        self::assertSame('unavailable', $crawler->filter('[data-block=disk]')->attr('data-status'));
        self::assertSelectorTextContains('[data-block=disk]', 'Mesure indisponible');
        self::assertSelectorTextContains('[data-block=memory]', '16,00 Go');
        self::assertStringNotContainsString('/dossier/secret', (string) $this->client->getResponse()->getContent());
    }

    public function testTheApiHidesTheReasonToo(): void
    {
        $this->useMonitoring('/dossier/secret/absent', self::proc());
        $this->client->request('GET', $this->url('dashboard_api_system_stats'));

        self::assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        $blocks = json_decode($content, true, flags: \JSON_THROW_ON_ERROR)['blocks'];
        self::assertSame(['status' => 'unavailable', 'data' => null], $blocks['disk']);
        self::assertSame('ok', $blocks['memory']['status']);
        self::assertStringNotContainsString('secret', $content);
    }

    /**
     * Prépare une politique CSP stricte : rien d'écrit dans la page, rien d'un autre site.
     */
    public function testPagesContainNoInlineCodeNorExternalAddress(): void
    {
        $log = (new AuditLog())->setAction('UPDATE')->setNewData(['firstName' => 'Bob']);
        $this->entityManager()->persist($log);
        $this->entityManager()->flush();
        $userId = $this->findUser(self::USER)->getId();
        $urls = [
            '/login',
            '/dashboard/',
            $this->url('app_audit_log_index'),
            $this->url('app_audit_log_index_show', ['id' => $log->getId()]),
            $this->url('app_site_index'),
            $this->url('app_site_new'),
            $this->url('app_service_index'),
            $this->url('app_user_index'),
            $this->url('app_user_new'),
            $this->url('app_user_show', ['id' => $userId]),
            $this->url('app_user_edit', ['id' => $userId]),
        ];

        foreach ($urls as $url) {
            if ('/login' !== $url) {
                $this->client->loginUser($this->findUser(self::ADMIN));
            }
            $crawler = $this->client->request('GET', $url);
            $html = (string) $this->client->getResponse()->getContent();
            self::assertResponseIsSuccessful($url);

            self::assertCount(0, $crawler->filter('script:not([src])'), $url.' : script écrit dans la page');
            self::assertCount(0, $crawler->filter('[style], style'), $url.' : style écrit dans la page');
            self::assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=/i', $html, $url.' : gestionnaire écrit dans la page');
            self::assertCount(0, $crawler->filter('[src^=http], [src^="//"], link[href^=http], link[href^="//"]'), $url.' : fichier d\'un autre site');
            self::assertSame('fr', $crawler->filter('html')->attr('lang'), $url);
            self::assertCount(1, $crawler->filter('meta[name=viewport]'), $url);
        }
    }

    public function testMonitoringScriptIsOnlyOnTheDashboard(): void
    {
        $this->client->loginUser($this->findUser(self::ADMIN));

        $crawler = $this->client->request('GET', '/dashboard/');
        self::assertCount(1, $crawler->filter('script[src*="/dashboard"]'));
        self::assertSame($this->url('dashboard_api_system_stats'), $crawler->filter('[data-monitoring-url]')->attr('data-monitoring-url'));

        $crawler = $this->client->request('GET', $this->url('app_user_index'));
        self::assertCount(0, $crawler->filter('script[src*="/dashboard"]'));
    }

    private static function proc(): string
    {
        return \dirname(__DIR__, 2).'/fixtures';
    }

    private function useMonitoring(string $diskPath, string $fixtures): void
    {
        $this->client->loginUser($this->findUser(self::USER));
        static::getContainer()->set(SystemMonitoringService::class, new SystemMonitoringService(
            $fixtures.'/proc',
            $fixtures.'/os-release',
            'net/dev',
            $diskPath,
            new ArrayAdapter(),
            new MockClock(),
        ));
    }
}
