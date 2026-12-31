<?php

declare(strict_types=1);

namespace App\Tests\Functional\Command;

use App\Tests\Support\FunctionalTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class CreateAdminCommandTest extends FunctionalTestCase
{
    public function testShortPasswordIsRefusedThenTheAccountCanLogIn(): void
    {
        $command = new CommandTester((new Application(static::getContainer()->get('kernel')))->find('app:create-admin'));
        // Le premier mot de passe a onze caractères : la commande le redemande.
        $command->setInputs(['secours@example.com', 'secours', 'Sacha', 'Fictif', 'abcdefghijk', self::PASSWORD, self::PASSWORD]);

        self::assertSame(0, $command->execute([]), $command->getDisplay());
        self::assertStringContainsString('au moins 12 caractères', $command->getDisplay());

        $this->login('secours@example.com', self::PASSWORD);
        self::assertResponseRedirects('/dashboard/');
        $this->client->request('GET', $this->url('app_user_index'));
        self::assertResponseIsSuccessful();
    }
}
