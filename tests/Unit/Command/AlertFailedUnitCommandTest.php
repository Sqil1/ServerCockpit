<?php

declare(strict_types=1);

namespace App\Tests\Unit\Command;

use App\Command\AlertFailedUnitCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

final class AlertFailedUnitCommandTest extends TestCase
{
    private ?RawMessage $sent = null;

    public function testTheFailedTaskIsNamedInTheMail(): void
    {
        self::assertSame(Command::SUCCESS, $this->tester()->execute(['unite' => 'servercockpit-sauvegarde.service']));
        $mail = $this->mail();
        self::assertSame('vous@exemple.example', $mail->getTo()[0]->getAddress());
        self::assertSame('alertes@exemple.example', $mail->getFrom()[0]->getAddress());
        self::assertStringContainsString('Échec de servercockpit-sauvegarde.service', (string) $mail->getSubject());
        $text = $mail->getTextBody();
        self::assertIsString($text);
        self::assertStringContainsString('journalctl -u servercockpit-sauvegarde.service', $text);
        self::assertStringContainsString('02/01/2027 à 02:41', $text);
    }

    public function testTheTrialSaysItIsATrial(): void
    {
        self::assertSame(Command::SUCCESS, $this->tester()->execute(['unite' => 'essai']));
        $text = $this->mail()->getTextBody();
        self::assertIsString($text);
        self::assertStringContainsString('Ceci est un essai', $text);
        self::assertStringNotContainsString('échoué', $text);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wrongNames(): iterable
    {
        yield 'vide' => [''];
        yield 'commande' => ['tache; reboot'];
        yield 'seconde ligne' => ["tache\n"];
    }

    #[DataProvider('wrongNames')]
    public function testAnythingButATaskNameIsRefused(string $name): void
    {
        self::assertSame(Command::INVALID, $this->tester()->execute(['unite' => $name]));
        self::assertNull($this->sent);
    }

    public function testWithoutAnAddressNothingIsSent(): void
    {
        self::assertSame(Command::FAILURE, $this->tester(recipient: null)->execute(['unite' => 'essai']));
        self::assertNull($this->sent);
    }

    public function testAFailureNeverShowsTheAccount(): void
    {
        $tester = $this->tester(new TransportException('535 refusé pour compte-fictif', 535));

        self::assertSame(Command::FAILURE, $tester->execute(['unite' => 'essai']));
        self::assertStringContainsString('535', $tester->getDisplay());
        self::assertStringNotContainsString('fictif', $tester->getDisplay());
    }

    private function mail(): Email
    {
        self::assertInstanceOf(Email::class, $this->sent);

        return $this->sent;
    }

    private function tester(?TransportException $failure = null, ?string $recipient = 'vous@exemple.example'): CommandTester
    {
        $transport = $this->createStub(TransportInterface::class);
        $transport->method('send')->willReturnCallback(function (RawMessage $message) use ($failure): null {
            if (null !== $failure) {
                throw $failure;
            }
            $this->sent = $message;

            return null;
        });

        return new CommandTester(new AlertFailedUnitCommand($transport, new MockClock('2027-01-02 01:41:00 UTC'), $recipient, 'alertes@exemple.example', '/opt/version-fictive'));
    }
}
