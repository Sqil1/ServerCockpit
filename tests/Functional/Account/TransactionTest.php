<?php

declare(strict_types=1);

namespace App\Tests\Functional\Account;

use App\Entity\User;
use App\Enum\AuditAction;
use App\Exception\AccountRuleException;
use App\Service\AccountManager;
use App\Service\AuditLogger;
use App\Tests\Support\FunctionalTestCase;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\Process\Process;

/**
 * Après une erreur, PostgreSQL refuse tout jusqu'à la fin de la transaction. Rien ne doit rester à moitié fait.
 */
final class TransactionTest extends FunctionalTestCase
{
    public function testARefusedAccountLeavesNothingAndTheConnectionStillWorks(): void
    {
        $twin = (new User())->setEmail(self::USER)->setUsername('jumeau')->setRoles(['ROLE_ADMIN'])->setPassword('x');
        try {
            static::getContainer()->get(AccountManager::class)->save($twin, null);
            self::fail('La base aurait dû refuser ce compte.');
        } catch (UniqueConstraintViolationException) {
        }

        $this->assertNothingWasWritten(2);
    }

    public function testAnAuditLineThatCannotBeWrittenCancelsTheChange(): void
    {
        $connection = $this->entityManager()->getConnection();
        $connection->executeStatement('ALTER TABLE audit_log ADD CONSTRAINT refus_de_test CHECK (false) NOT VALID');
        try {
            $user = (new User())->setEmail('nouveau@example.com')->setUsername('nouveau')->setRoles(['ROLE_ADMIN'])->setPassword('x');
            static::getContainer()->get(AccountManager::class)->save($user, null);
            self::fail('Un changement ne doit jamais être enregistré sans sa ligne au journal.');
        } catch (DriverException) {
        } finally {
            self::assertFalse($connection->isTransactionActive());
            $connection->executeStatement('ALTER TABLE audit_log DROP CONSTRAINT refus_de_test');
        }

        $this->assertNothingWasWritten(2);
    }

    public function testARefusalAlreadyCaughtDoesNotBlockTheJournal(): void
    {
        $admin = $this->findUser(self::ADMIN)->setRoles(['ROLE_USER']);
        try {
            static::getContainer()->get(AccountManager::class)->save($admin, null);
            self::fail('Le dernier administrateur a perdu ses droits.');
        } catch (AccountRuleException) {
        }

        $this->assertNothingWasWritten(2);
        self::assertTrue($this->findUser(self::ADMIN)->isAdmin());
    }

    /**
     * Deux administrateurs se retirent leurs droits au même instant : un seul des deux gestes passe.
     */
    public function testTwoAdministratorsCannotRemoveEachOther(): void
    {
        for ($round = 0; $round < 5; ++$round) {
            $this->entityManager()->getConnection()->executeStatement('DELETE FROM audit_log');
            $this->entityManager()->getConnection()->executeStatement("UPDATE \"user\" SET roles = '[\"ROLE_ADMIN\"]'");

            $start = (string) (microtime(true) + 0.8);
            $processes = [];
            foreach ([[self::ADMIN, self::USER], [self::USER, self::ADMIN]] as [$actor, $target]) {
                $processes[] = $process = new Process([\PHP_BINARY, \dirname(__DIR__, 2).'/Support/remove-administrator.php', $start, $actor, $target]);
                $process->start();
            }
            $results = [];
            foreach ($processes as $process) {
                $process->wait();
                $results[] = $process->getOutput().$process->getErrorOutput();
            }
            sort($results);

            self::assertSame(['fait', 'refusé'], $results);
            self::assertSame(1, (int) $this->entityManager()->getConnection()->fetchOne("SELECT COUNT(*) FROM \"user\" WHERE roles::text LIKE '%ROLE_ADMIN%'"));
            self::assertSame(1, (int) $this->entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM audit_log'));
        }
    }

    private function assertNothingWasWritten(int $accounts): void
    {
        $connection = $this->entityManager()->getConnection();
        self::assertFalse($connection->isTransactionActive());
        self::assertSame($accounts, (int) $connection->fetchOne('SELECT COUNT(*) FROM "user"'));
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM audit_log'));
        static::getContainer()->get(AuditLogger::class)->log(AuditAction::Purge, 'AuditLog');
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM audit_log'));
    }
}
