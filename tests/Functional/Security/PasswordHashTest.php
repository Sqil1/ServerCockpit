<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Tests\Support\FunctionalTestCase;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

final class PasswordHashTest extends FunctionalTestCase
{
    public function testNewPasswordsUseArgon2id(): void
    {
        self::assertStringStartsWith('$argon2id$', $this->createUser('camille@example.com')->getPassword());
    }

    public function testAnOldHashStillWorksAndIsReplacedAtLogin(): void
    {
        $old = $this->giveOldHash();

        $this->login(self::USER, self::PASSWORD, rememberMe: true);
        self::assertResponseRedirects('/dashboard/');

        $new = $this->findUser(self::USER)->getPassword();
        self::assertNotSame($old, $new);
        self::assertStringStartsWith('$argon2id$', $new);

        // La session, puis le cookie « Se souvenir de moi », restent valables.
        $this->client->request('GET', '/dashboard/');
        self::assertResponseIsSuccessful();
        $this->client->getCookieJar()->expire('MOCKSESSID');
        $this->client->request('GET', '/dashboard/');
        self::assertResponseIsSuccessful();

        $this->client->getCookieJar()->clear();
        $this->login(self::USER, self::PASSWORD);
        self::assertResponseRedirects('/dashboard/');
        self::assertSame($new, $this->findUser(self::USER)->getPassword(), 'Une empreinte à jour ne change plus.');
    }

    public function testTheAuditLogDoesNotSpeakOfANewPassword(): void
    {
        $this->giveOldHash();
        $this->login(self::USER, self::PASSWORD);

        $lines = $this->entityManager()->getConnection()->fetchAllAssociative('SELECT * FROM audit_log');
        $descriptions = array_column($lines, 'description');
        self::assertNotContains('Mot de passe modifié', $descriptions);
        self::assertContains('Protection du mot de passe renforcée (mot de passe inchangé)', $descriptions);
        self::assertStringNotContainsString('$argon2', (string) json_encode($lines));
    }

    public function testAWrongPasswordDoesNotReplaceTheHash(): void
    {
        $old = $this->giveOldHash();
        $this->login(self::USER, 'mauvais');

        self::assertSame($old, $this->findUser(self::USER)->getPassword());
    }

    /**
     * Compter les calculs plutôt que mesurer le temps : le résultat ne dépend pas de la machine.
     */
    public function testAnUnknownAccountCostsAsMuchAsAKnownOne(): void
    {
        self::assertSame(['connu' => 1, 'inconnu' => 1], [
            'connu' => $this->countHashes(self::USER, 'mauvais'),
            'inconnu' => $this->countHashes('inconnu@example.com', 'mauvais'),
        ]);

        // Vide ou trop long : aucun calcul, pour personne.
        foreach (['', str_repeat('a', 4097)] as $password) {
            self::assertSame($this->countHashes(self::USER, $password), $this->countHashes('inconnu@example.com', $password));
        }
    }

    private function giveOldHash(): string
    {
        $hash = password_hash(self::PASSWORD, \PASSWORD_BCRYPT, ['cost' => 4]);
        $this->entityManager()->getConnection()->executeStatement('UPDATE `user` SET password = ? WHERE email = ?', [$hash, self::USER]);

        return $hash;
    }

    private function countHashes(string $email, string $password): int
    {
        $crawler = $this->client->request('GET', '/login');
        $form = $crawler->selectButton('Se connecter')->form(['_username' => $email, '_password' => $password]);

        // Un noyau neuf pour chaque requête : le compteur doit remplacer le service avant son premier usage.
        $factory = static::getContainer()->get(PasswordHasherFactoryInterface::class);
        $kernel = $this->client->getKernel();
        $kernel->shutdown();
        $kernel->boot();
        $this->client->disableReboot();
        $counter = new class($factory) implements PasswordHasherFactoryInterface {
            public int $count = 0;

            public function __construct(private readonly PasswordHasherFactoryInterface $factory)
            {
            }

            public function getPasswordHasher(string|PasswordAuthenticatedUserInterface|\Symfony\Component\PasswordHasher\Hasher\PasswordHasherAwareInterface $user): PasswordHasherInterface
            {
                $hasher = $this->factory->getPasswordHasher($user);

                return new class($hasher, $this) implements PasswordHasherInterface {
                    public function __construct(private readonly PasswordHasherInterface $hasher, private readonly object $counter)
                    {
                    }

                    public function hash(#[\SensitiveParameter] string $plainPassword): string
                    {
                        ++$this->counter->count;

                        return $this->hasher->hash($plainPassword);
                    }

                    public function verify(string $hashedPassword, #[\SensitiveParameter] string $plainPassword): bool
                    {
                        // Symfony refuse sans calcul un mot de passe trop long.
                        $this->counter->count += \strlen($plainPassword) > self::MAX_PASSWORD_LENGTH ? 0 : 1;

                        return $this->hasher->verify($hashedPassword, $plainPassword);
                    }

                    public function needsRehash(string $hashedPassword): bool
                    {
                        return $this->hasher->needsRehash($hashedPassword);
                    }
                };
            }
        };
        static::getContainer()->set('security.password_hasher_factory', $counter);
        $this->client->submit($form);
        self::assertResponseRedirects('/login');
        $this->client->enableReboot();

        return $counter->count;
    }
}
