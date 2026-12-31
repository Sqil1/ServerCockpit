<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\DataFixtures\TestUserFixtures;
use App\Entity\User;
use Doctrine\Common\DataFixtures\Executor\ORMExecutor;
use Doctrine\Common\DataFixtures\Loader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Chaque test part d'une base propre, avec les seuls comptes fictifs.
 *
 * La base est recréée par les migrations une fois par lancement, puis vidée avant chaque test.
 */
abstract class FunctionalTestCase extends WebTestCase
{
    public const ADMIN = 'admin@example.com';
    public const USER = 'user@example.com';
    public const PASSWORD = 'mot-fictif-camille';

    private static bool $databaseReady = false;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        self::prepareDatabase();
        $this->loadUsers();
        // Les essais de connexion d'un test ne doivent pas ralentir le suivant.
        if (static::getContainer()->has('cache.rate_limiter')) {
            static::getContainer()->get('cache.rate_limiter')->clear();
        }
    }

    protected function entityManager(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function findUser(string $email): User
    {
        $this->entityManager()->clear();
        $user = $this->entityManager()->getRepository(User::class)->findOneBy(['email' => $email]);
        self::assertInstanceOf(User::class, $user, 'Compte fictif introuvable : '.$email);

        return $user;
    }

    /**
     * @param list<string> $roles
     */
    protected function createUser(string $email, array $roles = ['ROLE_USER'], bool $active = true): User
    {
        $user = (new User())
            ->setEmail($email)
            ->setUsername(strstr($email, '@', true) ?: $email)
            ->setFirstName('Camille')
            ->setLastName('Fictif')
            ->setRoles($roles)
            ->setIsActive($active)
            ->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword(new User(), self::PASSWORD));
        $this->entityManager()->persist($user);
        $this->entityManager()->flush();

        return $user;
    }

    /**
     * Passe par le vrai formulaire de connexion.
     *
     * @param array<string, string> $server
     */
    protected function login(string $email, string $password, bool $rememberMe = false, array $server = []): void
    {
        $crawler = $this->client->request('GET', '/login', server: $server);
        $form = $crawler->selectButton('Se connecter')->form(['_username' => $email, '_password' => $password]);
        if ($rememberMe) {
            $form['_remember_me'] = 'on';
        }
        $this->client->submit($form, [], $server);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    protected function url(string $route, array $parameters = []): string
    {
        return static::getContainer()->get('router')->generate($route, $parameters);
    }

    private static function prepareDatabase(): void
    {
        if (self::$databaseReady) {
            return;
        }

        self::assertStringContainsString(
            '_test',
            (string) static::getContainer()->get('doctrine.dbal.default_connection')->getDatabase(),
            'Les tests effacent leur base : son nom doit contenir « _test ».',
        );

        $application = new Application(static::getContainer()->get('kernel'));
        $application->setAutoExit(false);

        foreach ([
            ['command' => 'doctrine:database:drop', '--force' => true, '--if-exists' => true],
            ['command' => 'doctrine:database:create'],
            ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true],
        ] as $arguments) {
            $output = new BufferedOutput();
            $input = new ArrayInput($arguments);
            $input->setInteractive(false);
            self::assertSame(0, $application->run($input, $output), $output->fetch());
        }

        // MySQL valide seul après un CREATE TABLE : la connexion croit encore être dans une transaction.
        static::getContainer()->get('doctrine.dbal.default_connection')->close();

        self::$databaseReady = true;
    }

    private function loadUsers(): void
    {
        $this->emptyTables();

        $loader = new Loader();
        $loader->addFixture(static::getContainer()->get(TestUserFixtures::class));
        // « true » : ajoute sans vider. Le vidage est déjà fait, sans TRUNCATE, qui casserait la transaction.
        (new ORMExecutor($this->entityManager()))->execute($loader->getFixtures(), true);

        // Charger les comptes écrit au journal : chaque test commence avec un journal vide.
        $this->entityManager()->getConnection()->executeStatement('DELETE FROM audit_log');
        $this->entityManager()->clear();
    }

    private function emptyTables(): void
    {
        $connection = $this->entityManager()->getConnection();
        // Le journal et les comptes se référencent : sans contrôle, l'ordre n'importe pas.
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['site_check', 'site', 'audit_log', 'messenger_messages', 'user'] as $table) {
            $connection->executeStatement('DELETE FROM '.$connection->quoteIdentifier($table));
        }
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
    }
}
