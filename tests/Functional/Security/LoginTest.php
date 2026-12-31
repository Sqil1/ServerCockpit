<?php

namespace App\Tests\Functional\Security;

use App\Repository\UserRepository;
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
            '_password' => 'admin123',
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

    public function testAccountLockedAfter5FailedAttempts(): void
    {
        $client = $this->client;

        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'admin@example.com']);
        $user->setLoginAttempts(4);

        $entityManager = static::getContainer()->get('doctrine')->getManager();
        $entityManager->flush();


        $crawler = $client->request('GET', '/login');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Connexion');

        $form = $crawler->selectButton('Se connecter')->form([
            '_username' => 'admin@example.com',
            '_password' => 'mauvais',
        ]);

        $client->submit($form);

        $user = $userRepository->findOneBy(['email' => 'admin@example.com']);
        $this->assertTrue($user->isLocked());
        $this->assertEquals(5, $user->getLoginAttempts());
    }
}