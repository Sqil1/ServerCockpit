<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Datée d'avant Version20260130131706, qui a besoin de la table `user`.
 */
final class Version20260130000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée la table user si elle n\'existe pas encore';
    }

    // On sort sans rien faire plutôt qu'avec skipIf(), qui laisserait la migration « à faire ».
    public function up(Schema $schema): void
    {
        // Les bases créées avant cette migration ont déjà la table, avec des comptes dedans.
        if ($this->hasUserTable()) {
            $this->write('La table user existe déjà : rien à faire.');

            return;
        }

        $this->addSql('CREATE TABLE `user` (id INT AUTO_INCREMENT NOT NULL, usr_cre INT DEFAULT NULL, usr_upd INT DEFAULT NULL, email VARCHAR(180) NOT NULL, username VARCHAR(50) NOT NULL, roles JSON NOT NULL COMMENT \'(DC2Type:json)\', password VARCHAR(255) NOT NULL, first_name VARCHAR(100) DEFAULT NULL, last_name VARCHAR(100) DEFAULT NULL, is_active TINYINT(1) NOT NULL, last_login_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', dat_cre DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', dat_upd DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', login_attempts INT DEFAULT 0 NOT NULL, is_locked TINYINT(1) NOT NULL, last_login DATETIME DEFAULT NULL, UNIQUE INDEX UNIQ_8D93D649E7927C74 (email), UNIQUE INDEX UNIQ_8D93D649F85E0677 (username), INDEX IDX_8D93D649D4B6081C (usr_cre), INDEX IDX_8D93D649892C85CA (usr_upd), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE `user` ADD CONSTRAINT FK_8D93D649D4B6081C FOREIGN KEY (usr_cre) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE `user` ADD CONSTRAINT FK_8D93D649892C85CA FOREIGN KEY (usr_upd) REFERENCES `user` (id)');
    }

    public function down(Schema $schema): void
    {
        // Un retour en arrière ne doit jamais effacer des comptes.
        if (!$this->hasUserTable()) {
            $this->write('La table user n\'existe pas : rien à faire.');

            return;
        }
        if (0 < (int) $this->connection->fetchOne('SELECT COUNT(*) FROM `user`')) {
            $this->write('La table user contient des comptes : elle est gardée.');

            return;
        }

        $this->addSql('DROP TABLE `user`');
    }

    private function hasUserTable(): bool
    {
        return $this->connection->createSchemaManager()->tablesExist(['user']);
    }
}
