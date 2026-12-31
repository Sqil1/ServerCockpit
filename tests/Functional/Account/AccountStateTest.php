<?php

declare(strict_types=1);

namespace App\Tests\Functional\Account;

use App\DataFixtures\TestUserFixtures;
use App\Entity\User;
use App\Tests\Support\FunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Un compte désactivé ou verrouillé n'entre pas, et perd sa session en cours.
 */
final class AccountStateTest extends FunctionalTestCase
{
    /**
     * @return iterable<string, array{callable(User): mixed}>
     */
    public static function blockedStates(): iterable
    {
        yield 'désactivé' => [static fn (User $user) => $user->setIsActive(false)];
        yield 'verrouillé' => [static fn (User $user) => $user->lock()];
    }

    /**
     * @return iterable<string, array{callable(User): mixed}>
     */
    public static function changes(): iterable
    {
        yield from self::blockedStates();
        yield 'rôles modifiés' => [static fn (User $user) => $user->setRoles(['ROLE_USER', 'ROLE_ADMIN'])];
    }

    #[DataProvider('blockedStates')]
    public function testBlockedAccountCannotLogInWithTheRightPassword(callable $change): void
    {
        $this->change($change);
        $this->login(self::USER, TestUserFixtures::USER_PASSWORD);

        self::assertResponseRedirects('/login');
        $this->client->request('GET', '/dashboard/');
        self::assertResponseRedirects('/login');
    }

    #[DataProvider('changes')]
    public function testOpenSessionIsLostAtTheNextRequest(callable $change): void
    {
        $this->login(self::USER, TestUserFixtures::USER_PASSWORD);
        $this->client->request('GET', '/dashboard/');
        self::assertResponseIsSuccessful();

        $this->change($change);

        $this->client->request('GET', '/dashboard/');
        self::assertResponseRedirects('/login');
    }

    #[DataProvider('changes')]
    public function testRememberMeDoesNotReconnect(callable $change): void
    {
        $this->login(self::USER, TestUserFixtures::USER_PASSWORD, rememberMe: true);
        self::assertNotNull($this->client->getCookieJar()->get('REMEMBERME'));

        // Sans changement, le cookie suffit : le test prouve donc bien quelque chose.
        $this->client->getCookieJar()->expire('MOCKSESSID');
        $this->client->request('GET', '/dashboard/');
        self::assertResponseIsSuccessful();

        $this->change($change);
        $this->client->getCookieJar()->expire('MOCKSESSID');
        $this->client->request('GET', '/dashboard/');
        self::assertResponseRedirects('/login');
    }

    private function change(callable $change): void
    {
        // Le changement vient d'ailleurs : on oublie la personne connectée par la requête précédente.
        static::getContainer()->get('security.untracked_token_storage')->setToken(null);
        $change($this->findUser(self::USER));
        $this->entityManager()->flush();
    }
}
