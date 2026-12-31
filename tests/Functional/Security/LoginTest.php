<?php

namespace App\Tests\Functional\Security;

use App\DataFixtures\TestUserFixtures;
use App\Tests\Support\FunctionalTestCase;

class LoginTest extends FunctionalTestCase
{
    public function testLoginSuccessful(): void
    {
        // ARRANGE
        // → Je prépare un faux navigateur
        $client = $this->client;

        // 2️⃣ ACT
        // → Je vais sur la page login et je me connecte
        $crawler = $client->request('GET', '/login');

        // ASSERT - Vérifier qu'on est bien sur la page login
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Connexion');

        // ACT (suite) - Remplir le formulaire
        $form = $crawler->selectButton('Se connecter')->form([
            '_username' => 'admin@example.com',
            '_password' => TestUserFixtures::ADMIN_PASSWORD,
        ]);

        $client->submit($form);

        // 3️⃣ ASSERT (Vérifier)
        // → Je vérifie que je suis bien connecté
        $this->assertResponseRedirects('/dashboard/');
    }

    public function testLoginWithWrongPassword(): void
    {
        $client = $this->client;
        $crawler = $client->request('GET', '/login');

        $form = $crawler->selectButton('Se connecter')->form([
            '_username' => 'admin@example.com',
            '_password' => 'MAUVAIS_MOT_DE_PASSE',
        ]);

        $client->submit($form);

        $this->assertResponseRedirects('/login');

        $crawler = $client->followRedirect();
        $this->assertSelectorExists('.alert-danger');
    }

    /**
     * Ancienne règle : cinq erreurs verrouillaient le compte, et un inconnu pouvait bloquer l'administrateur.
     */
    public function testTenFailuresFromOneAddressDoNotBlockAnotherAddress(): void
    {
        for ($i = 0; $i < 10; ++$i) {
            $this->login(self::ADMIN, 'mauvais', server: ['REMOTE_ADDR' => '203.0.113.7']);
        }
        self::assertFalse($this->findUser(self::ADMIN)->isLocked());

        $this->login(self::ADMIN, TestUserFixtures::ADMIN_PASSWORD, server: ['REMOTE_ADDR' => '203.0.113.7']);
        self::assertResponseRedirects('/login', message: 'Après dix erreurs, cette adresse doit attendre.');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Trop d\'essais');

        $this->login(self::ADMIN, TestUserFixtures::ADMIN_PASSWORD, server: ['REMOTE_ADDR' => '198.51.100.4']);
        self::assertResponseRedirects('/dashboard/');
    }

    public function testOneAddressIsSlowedDownEvenWhenItChangesAccount(): void
    {
        for ($i = 0; $i < 50; ++$i) {
            $this->login("inconnu$i@example.com", 'mauvais', server: ['REMOTE_ADDR' => '203.0.113.7']);
        }

        $this->login(self::ADMIN, TestUserFixtures::ADMIN_PASSWORD, server: ['REMOTE_ADDR' => '203.0.113.7']);
        self::assertResponseRedirects('/login');
    }

    public function testMessageIsTheSameWhateverTheReason(): void
    {
        $this->createUser('desactive@example.com', active: false);
        $locked = $this->createUser('verrouille@example.com');
        $locked->lock();
        $this->entityManager()->flush();

        $messages = [];
        foreach ([
            [self::USER, 'mauvais'],
            ['inconnu@example.com', 'mauvais'],
            ['desactive@example.com', 'mauvais'],
            ['desactive@example.com', self::PASSWORD],
            ['verrouille@example.com', 'mauvais'],
            ['verrouille@example.com', self::PASSWORD],
        ] as [$email, $password]) {
            $this->login($email, $password);
            $messages[] = trim($this->client->followRedirect()->filter('.alert-danger')->text());
        }

        self::assertCount(1, array_unique($messages), implode("\n", $messages));
    }

    public function testRealReasonGoesToTheAuditLog(): void
    {
        $this->createUser('desactive@example.com', active: false);
        $this->login('desactive@example.com', self::PASSWORD);
        $this->login('inconnu@example.com', 'mauvais');
        $this->login(self::USER, 'mauvais');

        $descriptions = $this->entityManager()->getConnection()
            ->fetchFirstColumn("SELECT description FROM audit_log WHERE action = 'LOGIN_FAILED' ORDER BY id");

        self::assertCount(3, $descriptions);
        self::assertStringContainsString('compte désactivé', $descriptions[0]);
        self::assertStringContainsString('compte inconnu', $descriptions[1]);
        self::assertStringContainsString('mot de passe incorrect', $descriptions[2]);
    }
}
