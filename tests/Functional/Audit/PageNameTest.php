<?php

declare(strict_types=1);

namespace App\Tests\Functional\Audit;

use App\DataFixtures\TestUserFixtures;
use App\Entity\AuditLog;
use App\Tests\Support\FunctionalTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * Le journal nomme les pages comme le menu, pas comme le code.
 */
final class PageNameTest extends FunctionalTestCase
{
    public function testVisitsAreReadableEvenOldOnesAndTheBaseIsUntouched(): void
    {
        $this->login(self::ADMIN, TestUserFixtures::ADMIN_PASSWORD);
        $this->client->request('GET', '/admin/user');
        $connection = $this->entityManager()->getConnection();
        $connection->executeStatement("INSERT INTO audit_log (action, entity_type, description, created_at) VALUES
            ('PAGE_VIEW', 'Page', 'app_site_index (/sites)', '2026-12-30 10:00:00'),
            ('PAGE_VIEW', 'Page', 'route_disparue (/ancienne)', '2026-12-30 09:00:00'),
            ('UPDATE', 'User', 'app_site_index (/sites)', '2026-12-30 08:00:00')");
        $read = static fn (): array => $connection->fetchFirstColumn("SELECT description FROM audit_log WHERE description LIKE '%(/%' ORDER BY created_at DESC, id DESC");
        $stored = $read();

        $crawler = $this->client->request('GET', '/admin/audit');
        $shown = $crawler->filter('td[data-label=Description]')->each(static fn ($cell) => $cell->text());

        self::assertContains('Comptes (/admin/user)', $shown);
        self::assertSame(
            ['Sites (/sites)', 'route_disparue (/ancienne)', 'app_site_index (/sites)'],
            \array_slice($shown, -3),
            'Une ligne ancienne est traduite ; une route inconnue ou une autre action ne change pas.',
        );

        $id = $connection->fetchOne("SELECT id FROM audit_log WHERE description = 'app_site_index (/sites)' AND action = 'PAGE_VIEW'");
        $this->client->request('GET', '/admin/audit/'.$id);
        self::assertSelectorTextContains('.user-detail', 'Sites (/sites)');
        self::assertSelectorTextNotContains('.user-detail', 'app_site_index');

        self::assertSame($stored, \array_slice($read(), -\count($stored)));
    }

    /**
     * Une page ajoutée plus tard doit recevoir son nom ici aussi.
     */
    public function testEveryPageHasAName(): void
    {
        $pages = 0;
        foreach (static::getContainer()->get(RouterInterface::class)->getRouteCollection() as $name => $route) {
            $isPage = [] === $route->getMethods() || \in_array('GET', $route->getMethods(), true);
            // Jamais notées comme pages vues : outils de Symfony, connexion, redirection de l'accueil, réponses JSON.
            if (!$isPage || str_starts_with($name, '_') || \in_array($name, ['app_login', 'app_logout', 'home'], true) || str_contains($name, '_api_')) {
                continue;
            }

            self::assertNotSame($name, AuditLog::labelOfPage($name), 'Page sans nom français : '.$name);
            ++$pages;
        }
        self::assertGreaterThan(10, $pages);
    }
}
