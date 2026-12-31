<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Symfony Messenger range ses messages dans cette table et l'attend dans la base.
 */
final class Version20261231120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée la table messenger_messages si elle n\'existe pas encore';
    }

    // On sort sans rien faire plutôt qu'avec skipIf(), qui laisserait la migration « à faire ».
    public function up(Schema $schema): void
    {
        if ($this->hasTable()) {
            $this->write('La table messenger_messages existe déjà : rien à faire.');

            return;
        }

        $this->addSql('CREATE TABLE messenger_messages (id BIGINT AUTO_INCREMENT NOT NULL, body LONGTEXT NOT NULL, headers LONGTEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', available_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', delivered_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_75EA56E0FB7336F0 (queue_name), INDEX IDX_75EA56E0E3BD61CE (available_at), INDEX IDX_75EA56E016BA31DB (delivered_at), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        if (!$this->hasTable()) {
            $this->write('La table messenger_messages n\'existe pas : rien à faire.');

            return;
        }
        if (0 < (int) $this->connection->fetchOne('SELECT COUNT(*) FROM messenger_messages')) {
            $this->write('La table messenger_messages contient des messages : elle est gardée.');

            return;
        }

        $this->addSql('DROP TABLE messenger_messages');
    }

    private function hasTable(): bool
    {
        return $this->connection->createSchemaManager()->tablesExist(['messenger_messages']);
    }
}
