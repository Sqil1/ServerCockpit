<?php

declare(strict_types=1);

namespace App\Tests\Functional\Audit;

use App\DataFixtures\TestUserFixtures;
use App\Entity\AuditLog;
use App\Entity\User;
use App\Tests\Support\FunctionalTestCase;
use Doctrine\DBAL\Exception\ConstraintViolationException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Ce que dit le journal est arrivé, et ce qui est arrivé y est.
 */
final class AuditTrailTest extends FunctionalTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function userAgents(): iterable
    {
        yield 'trois cents caractères' => [str_repeat('a', 300)];
        yield 'accents' => [str_repeat('é', 300)];
        yield 'octets invalides' => ["Navigateur \xFF\xFE fictif"];
    }

    #[DataProvider('userAgents')]
    public function testAnyUserAgentCanLogInAndIsLogged(string $userAgent): void
    {
        $server = ['HTTP_USER_AGENT' => $userAgent];

        $this->login(self::USER, 'mauvais', server: $server);
        self::assertResponseRedirects('/login');
        $this->login(self::USER, TestUserFixtures::USER_PASSWORD, server: $server);
        self::assertResponseRedirects('/dashboard/');
        $this->client->request('GET', '/dashboard/', server: $server);
        self::assertResponseIsSuccessful();

        self::assertSame(['LOGIN_FAILED', 'LOGIN', 'PAGE_VIEW'], $this->actions());
        foreach ($this->logs() as $log) {
            self::assertNotEmpty($log['user_agent']);
            self::assertLessThanOrEqual(255, mb_strlen($log['user_agent']));
        }
    }

    public function testVeryLongOrInvalidEmailIsLoggedAsAFailure(): void
    {
        $this->login(str_repeat('x', 3000).'@example.com', 'mauvais');
        self::assertResponseRedirects('/login');
        $this->login("\xFF@example.com", 'mauvais');
        self::assertResponseRedirects('/login');

        self::assertSame(['LOGIN_FAILED', 'LOGIN_FAILED'], $this->actions());
    }

    public function testLoginWritesOnlyOneLine(): void
    {
        $this->login(self::USER, TestUserFixtures::USER_PASSWORD);

        self::assertSame(['LOGIN'], $this->actions());
        self::assertNotNull($this->findUser(self::USER)->getLastLogin());
        self::assertNull($this->findUser(self::USER)->getDatUpd(), 'Se connecter ne modifie pas la fiche du compte.');
    }

    public function testRefusedDeletionLeavesNoTrace(): void
    {
        $this->login(self::USER, TestUserFixtures::USER_PASSWORD);
        $before = $this->actions();

        $this->assertRefused(fn () => $this->entityManager()->remove($this->findUser(self::USER)));

        self::assertSame($before, $this->actions());
        $this->findUser(self::USER);
    }

    public function testRefusedChangeLeavesNoTrace(): void
    {
        // Le premier changement est bon, le second viole l'unicité : les deux doivent disparaître.
        $this->assertRefused(function (): void {
            $repository = $this->entityManager()->getRepository(User::class);
            $repository->findOneBy(['email' => self::ADMIN])->setFirstName('Changée');
            $repository->findOneBy(['email' => self::USER])->setEmail(self::ADMIN);
        });

        self::assertSame([], $this->actions());
        self::assertSame('Alice', $this->findUser(self::ADMIN)->getFirstName());
    }

    public function testCreationModificationAndDeletionAreLoggedWithoutPassword(): void
    {
        $user = $this->createUser('passage@example.com');
        $id = $user->getId();
        $hash = $user->getPassword();
        $user->setFirstName('Autre')->setPassword('nouvelle-empreinte-fictive');
        $this->entityManager()->flush();
        $this->entityManager()->remove($user);
        $this->entityManager()->flush();

        $logs = $this->logs();
        self::assertSame(['CREATE', 'UPDATE', 'DELETE'], array_column($logs, 'action'));
        self::assertSame([$id, $id, $id], array_map('intval', array_column($logs, 'entity_id')));
        self::assertSame(['firstName' => 'Camille'], json_decode($logs[1]['old_data'], true));
        self::assertSame(['firstName' => 'Autre'], json_decode($logs[1]['new_data'], true));
        self::assertStringContainsString('Mot de passe modifié', $logs[1]['description']);
        self::assertSame('passage@example.com', json_decode($logs[2]['old_data'], true)['email']);

        $everything = json_encode($logs, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
        self::assertStringNotContainsString($hash, $everything);
        self::assertStringNotContainsString('nouvelle-empreinte-fictive', $everything);
        self::assertStringNotContainsStringIgnoringCase('"password', $everything);
    }

    public function testPasswordChangeAloneIsLogged(): void
    {
        $this->findUser(self::USER)->setPassword('nouvelle-empreinte-fictive');
        $this->entityManager()->flush();

        self::assertSame(['UPDATE'], $this->actions());
        self::assertSame('Mot de passe modifié', $this->logs()[0]['description']);
    }

    public function testAuthorsAndDatesAreFilled(): void
    {
        $this->client->loginUser($this->findUser(self::ADMIN));
        $crawler = $this->client->request('GET', $this->url('app_user_new'));
        $this->client->submit($crawler->filter('form[name=user]')->form([
            'user[email]' => 'nouveau@example.com', 'user[username]' => 'nouveau',
            'user[firstName]' => 'Noa', 'user[lastName]' => 'Fictif', 'user[plainPassword]' => self::PASSWORD,
        ]));
        self::assertResponseRedirects();

        $user = $this->findUser('nouveau@example.com');
        self::assertSame(self::ADMIN, $user->getUsrCre()?->getEmail());
        self::assertNotNull($user->getDatCre());
        self::assertNull($user->getUsrUpd());
        self::assertNull($user->getDatUpd());

        $crawler = $this->client->request('GET', $this->url('app_user_edit', ['id' => $user->getId()]));
        $this->client->submit($crawler->filter('form[name=user]')->form(['user[firstName]' => 'Noé']));

        $user = $this->findUser('nouveau@example.com');
        self::assertSame(self::ADMIN, $user->getUsrUpd()?->getEmail());
        self::assertNotNull($user->getDatUpd());

        $update = array_values(array_filter($this->logs(), static fn (array $log) => 'UPDATE' === $log['action']))[0];
        self::assertSame(['firstName' => 'Noé'], json_decode($update['new_data'], true), 'Les champs techniques n\'encombrent pas le journal.');
        self::assertSame($this->findUser(self::ADMIN)->getId(), (int) $update['user_id']);
    }

    public function testOutsideAConnectionTheAuthorStaysEmpty(): void
    {
        $user = $this->createUser('commande@example.com');
        $user->setFirstName('Autre');
        $this->entityManager()->flush();

        $user = $this->findUser('commande@example.com');
        self::assertNull($user->getUsrCre());
        self::assertNull($user->getUsrUpd());
        self::assertNotNull($user->getDatUpd());
        self::assertSame([null, null], array_column($this->logs(), 'user_id'));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function pages(): iterable
    {
        yield 'zéro' => ['page=0', 20];
        yield 'négative' => ['page=-1', 20];
        yield 'texte' => ['page=abc', 20];
        yield 'trop grande' => ['page=999', 5];
        yield 'gigantesque' => ['page=99999999999999999999', 5];
        yield 'filtre et page 2' => ['action=LOGIN&page=2', 5];
    }

    #[DataProvider('pages')]
    public function testAnyPageNumberIsAccepted(string $query, int $expectedRows): void
    {
        for ($i = 0; $i < 25; ++$i) {
            $this->entityManager()->persist((new AuditLog())->setAction('LOGIN'));
        }
        $this->entityManager()->flush();
        $this->client->loginUser($this->findUser(self::ADMIN));

        $crawler = $this->client->request('GET', $this->url('app_audit_log_index').'?'.$query);

        self::assertResponseIsSuccessful();
        self::assertCount($expectedRows, $crawler->filter('.user-table tbody tr'));
    }

    #[DataProvider('pages')]
    public function testAnyPageNumberIsAcceptedForAccounts(string $query): void
    {
        $this->client->loginUser($this->findUser(self::ADMIN));
        $this->client->request('GET', $this->url('app_user_index').'?'.$query);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.user-table', self::USER);
    }

    private function assertRefused(callable $change): void
    {
        try {
            $change();
            $this->entityManager()->flush();
            self::fail('La base aurait dû refuser ce changement.');
        } catch (ConstraintViolationException) {
        }
        // Doctrine ferme son gestionnaire après une erreur.
        static::getContainer()->get('doctrine')->resetManager();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function logs(): array
    {
        return static::getContainer()->get('doctrine.dbal.default_connection')->fetchAllAssociative('SELECT * FROM audit_log ORDER BY id');
    }

    /**
     * @return list<string>
     */
    private function actions(): array
    {
        return array_column($this->logs(), 'action');
    }
}
