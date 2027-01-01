<?php

declare(strict_types=1);

namespace App\Tests\Functional\Account;

use App\Entity\User;
use App\Tests\Support\FunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * PostgreSQL distingue les majuscules et les accents. Pour une personne, c'est le même compte.
 */
final class LetterCaseTest extends FunctionalTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function sameAccounts(): iterable
    {
        yield 'adresse en majuscules' => ['Admin@Example.com', 'nouveau'];
        yield 'nom en majuscules' => ['nouveau@example.com', 'ADMIN'];
        yield 'nom avec accent' => ['nouveau@example.com', 'Ádmin'];
    }

    #[DataProvider('sameAccounts')]
    public function testTheSameAccountCannotBeCreatedTwice(string $email, string $username): void
    {
        $this->client->loginUser($this->findUser(self::ADMIN));
        $this->submitNewAccount($email, $username);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('.invalid-feedback');
        self::assertSame(2, $this->entityManager()->getRepository(User::class)->count([]));
    }

    #[DataProvider('sameAccounts')]
    public function testTheDatabaseAlsoRefusesIt(string $email, string $username): void
    {
        $this->expectException(\Doctrine\DBAL\Exception\DriverException::class);
        $this->entityManager()->getConnection()->executeStatement(
            'INSERT INTO "user" (email, username, roles, password, is_active, is_locked, dat_cre) VALUES (?, ?, \'[]\', \'x\', true, false, now())',
            [$email, $username],
        );
    }

    #[DataProvider('sameAccounts')]
    public function testTheCommandAlsoRefusesIt(string $email, string $username): void
    {
        $command = new CommandTester((new Application(static::getContainer()->get('kernel')))->find('app:create-admin'));
        $command->setInputs([$email, $username, 'Sacha', 'Fictif', self::PASSWORD, self::PASSWORD]);

        self::assertSame(1, $command->execute([]), $command->getDisplay());
        self::assertSame(2, $this->entityManager()->getRepository(User::class)->count([]));
    }

    public function testAnAccountCanKeepItsNameAndChangeItsCase(): void
    {
        $this->client->loginUser($this->findUser(self::ADMIN));
        $crawler = $this->client->request('GET', $this->url('app_user_edit', ['id' => $this->findUser(self::USER)->getId()]));
        $this->client->submit($crawler->filter('form[name=user]')->form(['user[username]' => 'User']));

        self::assertResponseRedirects();
        self::assertSame('User', $this->findUser(self::USER)->getUsername());
    }

    public function testAnyCaseOpensTheSameAccount(): void
    {
        $this->client->loginUser($this->findUser(self::ADMIN));
        $this->submitNewAccount('Camille.Fictif@Example.com', 'Camille');
        self::assertResponseRedirects();

        foreach (['Camille.Fictif@Example.com', 'camille.fictif@example.com', 'CAMILLE.FICTIF@EXAMPLE.COM'] as $email) {
            $this->client->getCookieJar()->clear();
            $this->login($email, self::PASSWORD);
            self::assertResponseRedirects('/dashboard/', message: $email);
            // La page suivante relit le compte : il doit être retrouvé.
            $this->client->request('GET', '/dashboard/');
            self::assertResponseIsSuccessful($email);
        }
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function searches(): iterable
    {
        yield 'majuscules' => ['ALICE', [self::ADMIN]];
        yield 'adresse en majuscules' => ['User@EXAMPLE', [self::USER]];
        yield 'sans accent' => ['helene', ['helene@example.com']];
        yield 'avec un autre accent' => ['HÉLÉNE', ['helene@example.com']];
        yield 'nom utilisateur' => ['HELENE', ['helene@example.com']];
        yield 'aucun' => ['personne', []];
        yield 'rôle administrateur' => ['&role=ROLE_ADMIN', [self::ADMIN]];
        yield 'rôle utilisateur' => ['&role=ROLE_USER', [self::USER, 'helene@example.com']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('searches')]
    public function testSearchIgnoresCaseAndAccents(string $search, array $expected): void
    {
        $this->createUser('helene@example.com')->setFirstName('Hélène');
        $this->entityManager()->flush();
        $this->client->loginUser($this->findUser(self::ADMIN));
        $crawler = $this->client->request('GET', $this->url('app_user_index').'?search='.(str_starts_with($search, '&') ? $search : urlencode($search)));

        self::assertResponseIsSuccessful();
        $emails = $crawler->filter('.user-table tbody td:first-child:not([colspan])')->each(static fn ($cell) => trim($cell->text()));
        sort($emails);
        sort($expected);
        self::assertSame($expected, $emails);
    }

    private function submitNewAccount(string $email, string $username): void
    {
        $crawler = $this->client->request('GET', $this->url('app_user_new'));
        $this->client->submit($crawler->filter('form[name=user]')->form([
            'user[email]' => $email,
            'user[username]' => $username,
            'user[firstName]' => 'Camille',
            'user[lastName]' => 'Fictif',
            'user[plainPassword]' => self::PASSWORD,
        ]));
    }
}
