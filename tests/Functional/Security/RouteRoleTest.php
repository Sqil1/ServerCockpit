<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Entity\AuditLog;
use App\Entity\Site;
use App\Tests\Support\FunctionalTestCase;
use Symfony\Component\Routing\Route;

/**
 * Essaie toutes les routes de l'application avec chaque rôle.
 *
 * Une route ajoutée sans être déclarée ici fait échouer le test.
 */
final class RouteRoleTest extends FunctionalTestCase
{
    private const LOGIN = 'vers la connexion';

    /**
     * Réponse attendue pour un visiteur, un utilisateur, un administrateur.
     * 303 : l'administrateur passe, puis son envoi sans jeton CSRF est refusé par un message.
     */
    private const EXPECTED = [
        'home' => [self::LOGIN, 302, 302],
        'app_login' => [200, 200, 200],
        'app_logout' => [self::LOGIN, self::LOGIN, self::LOGIN],
        'dashboard_index' => [self::LOGIN, 200, 200],
        'app_site_index' => [self::LOGIN, 200, 200],
        'app_site_show' => [self::LOGIN, 200, 200],
        'app_site_new' => [self::LOGIN, 403, 200],
        'app_site_edit' => [self::LOGIN, 403, 200],
        'app_site_state' => [self::LOGIN, 403, 303],
        'app_service_index' => [self::LOGIN, 200, 200],
        'dashboard_api_system_stats' => [self::LOGIN, 200, 200],
        'dashboard_api_health' => [self::LOGIN, 403, 200],
        'app_audit_log_index' => [self::LOGIN, 403, 200],
        'app_audit_log_index_show' => [self::LOGIN, 403, 200],
        'app_user_index' => [self::LOGIN, 403, 200],
        'app_user_new' => [self::LOGIN, 403, 200],
        'app_user_show' => [self::LOGIN, 403, 200],
        'app_user_edit' => [self::LOGIN, 403, 200],
        'app_user_state' => [self::LOGIN, 403, 303],
    ];

    public function testEveryRouteIsDeclared(): void
    {
        $routes = array_keys($this->routes());
        $declared = array_keys(self::EXPECTED);
        sort($routes);
        sort($declared);

        self::assertSame($declared, $routes, 'Déclarez chaque route dans EXPECTED, avec la réponse attendue pour chaque rôle.');
    }

    public function testEveryRouteAnswersAccordingToTheRole(): void
    {
        $log = (new AuditLog())->setAction('LOGIN');
        $this->entityManager()->persist($log);
        $site = (new Site(time()))->setName('Site fictif')->setUrl('https://site-fictif.example/', time());
        $this->entityManager()->persist($site);
        $this->entityManager()->flush();
        $ids = ['app_audit_log_index_show' => $log->getId()] + array_fill_keys(['app_site_show', 'app_site_edit', 'app_site_state'], $site->getId());
        $actions = ['app_user_state' => 'disable', 'app_site_state' => 'pause'];
        $userId = $this->findUser(self::USER)->getId();

        $actual = [];
        foreach ($this->routes() as $name => $route) {
            $parameters = [];
            foreach ($route->compile()->getPathVariables() as $variable) {
                $parameters[$variable] = 'action' === $variable ? $actions[$name] : $ids[$name] ?? $userId;
            }

            foreach ([null, self::USER, self::ADMIN] as $email) {
                // Session neuve à chaque fois : la déconnexion fait partie des routes essayées.
                $this->client->getCookieJar()->clear();
                if (null !== $email) {
                    $this->client->loginUser($this->findUser($email));
                }

                $this->client->request($route->getMethods()[0] ?? 'GET', $this->url($name, $parameters));
                $response = $this->client->getResponse();
                $toLogin = $response->isRedirect() && '/login' === parse_url((string) $response->headers->get('Location'), \PHP_URL_PATH);
                $actual[$name][] = $toLogin ? self::LOGIN : $response->getStatusCode();
            }
        }

        $expected = self::EXPECTED;
        ksort($expected);
        ksort($actual);
        self::assertSame($expected, $actual);
    }

    /**
     * @return array<string, Route>
     */
    private function routes(): array
    {
        // Les routes qui commencent par « _ » sont celles des outils de Symfony, absentes en production.
        return array_filter(
            static::getContainer()->get('router')->getRouteCollection()->all(),
            static fn (string $name): bool => !str_starts_with($name, '_'),
            \ARRAY_FILTER_USE_KEY,
        );
    }
}
