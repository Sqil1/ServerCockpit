<?php

declare(strict_types=1);

namespace App\Tests\Functional\Account;

use App\Entity\User;
use App\Exception\AccountRuleException;
use App\Service\AccountManager;
use App\Tests\Support\FunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Désactiver et verrouiller, sans jamais perdre le dernier administrateur.
 */
final class AccountRulesTest extends FunctionalTestCase
{
    public function testAdministratorDisablesEnablesLocksAndUnlocks(): void
    {
        $this->client->loginUser($this->findUser(self::ADMIN));

        foreach ([
            ['Désactiver le compte', false, false],
            ['Verrouiller le compte', false, true],
            ['Réactiver le compte', true, true],
            ['Déverrouiller le compte', true, false],
        ] as [$button, $active, $locked]) {
            $this->client->request('GET', $this->url('app_user_show', ['id' => $this->findUser(self::USER)->getId()]));
            $this->client->submitForm($button);
            $this->client->followRedirect();

            self::assertSelectorExists('.alert-success');
            $user = $this->findUser(self::USER);
            self::assertSame([$active, $locked], [$user->isActive(), $user->isLocked()], $button);
        }
    }

    public function testStateDoesNotChangeWithoutCsrfToken(): void
    {
        $this->client->loginUser($this->findUser(self::ADMIN));
        $this->client->request('POST', $this->url('app_user_state', ['id' => $this->findUser(self::USER)->getId(), 'action' => 'disable']));
        $this->client->followRedirect();

        self::assertSelectorExists('.alert-danger');
        self::assertTrue($this->findUser(self::USER)->isActive());
    }

    public function testAdministratorCannotRemoveOwnRightsFromTheForm(): void
    {
        $this->createUser('second@example.com', ['ROLE_ADMIN']);
        $admin = $this->findUser(self::ADMIN);
        $this->client->loginUser($admin);

        $crawler = $this->client->request('GET', $this->url('app_user_edit', ['id' => $admin->getId()]));
        $token = $crawler->filter('#user__token')->attr('value');
        // Envoi fabriqué à la main : à l'écran, ces champs sont désactivés.
        $this->client->request('POST', $this->url('app_user_edit', ['id' => $admin->getId()]), ['user' => [
            'email' => self::ADMIN, 'username' => 'admin', 'firstName' => 'Alice', 'lastName' => 'Fictive',
            'roles' => ['ROLE_USER'], 'isActive' => '0', '_token' => $token,
        ]]);

        $admin = $this->findUser(self::ADMIN);
        self::assertTrue($admin->isAdmin());
        self::assertTrue($admin->isActive());
    }

    #[DataProvider('losses')]
    public function testOwnAccountIsProtectedByTheService(string $loss): void
    {
        $this->createUser('second@example.com', ['ROLE_ADMIN']);
        $admin = $this->findUser(self::ADMIN);
        $this->lose($admin, $loss);

        $this->expectExceptionObject(AccountRuleException::ownAccount());
        static::getContainer()->get(AccountManager::class)->save($admin, $admin);
    }

    #[DataProvider('losses')]
    public function testLastActiveAdministratorIsKept(string $loss): void
    {
        // Un administrateur désactivé ne compte pas.
        $this->createUser('parti@example.com', ['ROLE_ADMIN'], active: false);
        $admin = $this->findUser(self::ADMIN);
        $this->lose($admin, $loss);

        try {
            static::getContainer()->get(AccountManager::class)->save($admin, null);
            self::fail('Le dernier administrateur a perdu ses droits.');
        } catch (AccountRuleException $exception) {
            self::assertSame(AccountRuleException::lastAdministrator()->getMessage(), $exception->getMessage());
        }

        $this->entityManager()->flush();
        $admin = $this->findUser(self::ADMIN);
        self::assertTrue($admin->isAdmin() && $admin->isActive() && !$admin->isLocked());
    }

    public function testAnotherAdministratorCanLoseRights(): void
    {
        $second = $this->createUser('second@example.com', ['ROLE_ADMIN']);
        $second->setRoles(['ROLE_USER']);
        static::getContainer()->get(AccountManager::class)->save($second, $this->findUserInSameManager(self::ADMIN));

        self::assertFalse($this->findUser('second@example.com')->isAdmin());
    }

    /**
     * @return iterable<array{string}>
     */
    public static function losses(): iterable
    {
        yield ['rôle'];
        yield ['désactivé'];
        yield ['verrouillé'];
    }

    private function lose(User $user, string $loss): void
    {
        match ($loss) {
            'rôle' => $user->setRoles(['ROLE_USER']),
            'désactivé' => $user->setIsActive(false),
            default => $user->lock(),
        };
    }

    private function findUserInSameManager(string $email): User
    {
        return $this->entityManager()->getRepository(User::class)->findOneBy(['email' => $email]);
    }
}
