<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ajoute deux tables. Aucune table existante n'est touchée.
 */
final class Version20261231140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute les sites suivis et les résultats de leurs contrôles';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE site (
                id INT AUTO_INCREMENT NOT NULL,
                name VARCHAR(100) NOT NULL,
                url VARCHAR(255) NOT NULL,
                expected_status SMALLINT NOT NULL,
                expected_text VARCHAR(200) DEFAULT NULL,
                is_paused TINYINT(1) NOT NULL,
                is_archived TINYINT(1) NOT NULL,
                watched_since INT UNSIGNED NOT NULL,
                last_checked_at INT UNSIGNED DEFAULT NULL,
                last_success_at INT UNSIGNED DEFAULT NULL,
                last_status_code SMALLINT DEFAULT NULL,
                last_duration_ms INT DEFAULT NULL,
                last_failure VARCHAR(30) DEFAULT NULL,
                consecutive_failures INT DEFAULT 0 NOT NULL,
                certificate_expires_at INT UNSIGNED DEFAULT NULL,
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE site_check (
                id INT AUTO_INCREMENT NOT NULL,
                site_id INT NOT NULL,
                checked_at INT UNSIGNED NOT NULL,
                is_ok TINYINT(1) NOT NULL,
                status_code SMALLINT DEFAULT NULL,
                duration_ms INT NOT NULL,
                failure VARCHAR(30) DEFAULT NULL,
                INDEX IDX_SITE_CHECK_SITE_DATE (site_id, checked_at),
                INDEX IDX_SITE_CHECK_DATE (checked_at),
                PRIMARY KEY(id),
                CONSTRAINT FK_SITE_CHECK_SITE FOREIGN KEY (site_id) REFERENCES site (id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        // L'ancienne version de l'application marche avec ces tables en place : rien n'oblige à effacer des sites saisis.
        $this->abortIf(
            (int) $this->connection->fetchOne('SELECT COUNT(*) FROM site') > 0,
            'Des sites sont enregistrés. Rien n\'a été effacé. L\'ancienne version de l\'application fonctionne sans retirer ces tables.',
        );

        $this->addSql('DROP TABLE site_check');
        $this->addSql('DROP TABLE site');
    }
}
