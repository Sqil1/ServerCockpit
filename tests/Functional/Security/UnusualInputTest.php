<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Entity\User;
use App\Tests\Support\FunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Une valeur que PostgreSQL refuse doit donner « introuvable » ou « demande incorrecte », jamais une erreur 500.
 */
final class UnusualInputTest extends FunctionalTestCase
{
    /**
     * Relit toutes les routes : une route ajoutée plus tard est contrôlée aussi.
     */
    public function testAnImpossibleNumberIsNotFound(): void
    {
        $this->client->loginUser($this->findUser(self::ADMIN));
        $checked = 0;
        foreach (static::getContainer()->get('router')->getRouteCollection() as $name => $route) {
            if (!str_contains($route->getPath(), '{id}') || str_starts_with($name, '_')) {
                continue;
            }
            $method = $route->getMethods()[0] ?? 'GET';
            $action = explode('|', $route->getRequirement('action') ?? '')[0];
            foreach (['2147483648', '99999999999999999999', 'abc', '0', '-1'] as $id) {
                $this->client->request($method, strtr($route->getPath(), ['{id}' => $id, '{action}' => $action]));
                self::assertResponseStatusCodeSame(404, $name.' avec '.$id);
                ++$checked;
            }
        }
        self::assertGreaterThanOrEqual(30, $checked);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function auditFilters(): iterable
    {
        yield 'compte trop grand' => ['user=2147483648'];
        yield 'compte immense' => ['user=99999999999999999999'];
        yield 'compte en lettres' => ['user=abc'];
        yield 'année zéro' => ['dateFrom=0000-00-00'];
        yield 'année lointaine' => ['dateFrom=9999-12-31&dateTo=9999-12-31'];
        yield 'année impossible' => ['dateFrom=999999-01-01'];
        yield 'action inconnue' => ['action=INCONNUE'];
    }

    #[DataProvider('auditFilters')]
    public function testAnyAuditFilterIsAccepted(string $query): void
    {
        $this->client->loginUser($this->findUser(self::ADMIN));
        $this->client->request('GET', $this->url('app_audit_log_index').'?'.$query);

        self::assertLessThan(500, $this->client->getResponse()->getStatusCode());
    }

    public function testANullByteIsRefusedEverywhere(): void
    {
        $this->client->request('POST', '/login', ['_username' => "admin\0@example.com", '_password' => 'mauvais']);
        self::assertResponseStatusCodeSame(400);

        $this->client->loginUser($this->findUser(self::ADMIN));
        $this->client->request('GET', $this->url('app_user_index').'?search=%00');
        self::assertResponseStatusCodeSame(400);

        $this->client->request('POST', $this->url('app_user_new'), ['user' => ['email' => 'nouveau@example.com', 'username' => "nou\0veau"]]);
        self::assertResponseStatusCodeSame(400);
        self::assertSame(2, $this->entityManager()->getRepository(User::class)->count([]));
    }

    public function testInvalidTextInASearchIsNotAnError(): void
    {
        $this->client->loginUser($this->findUser(self::ADMIN));
        foreach (['%FF', '%5C', '%25', '_'] as $search) {
            $this->client->request('GET', $this->url('app_user_index').'?search='.$search);
            self::assertLessThan(500, $this->client->getResponse()->getStatusCode(), $search);
            $this->client->request('GET', $this->url('app_user_index').'?role='.$search);
            self::assertLessThan(500, $this->client->getResponse()->getStatusCode(), $search);
        }
    }

    public function testANullByteInTheBrowserNameDoesNotPreventLogin(): void
    {
        $this->login(self::USER, 'mauvais', server: ['HTTP_USER_AGENT' => "Navigateur \0 fictif"]);

        self::assertResponseRedirects('/login');
        self::assertSame(1, (int) $this->entityManager()->getConnection()->fetchOne("SELECT COUNT(*) FROM audit_log WHERE action = 'LOGIN_FAILED'"));
    }
}
