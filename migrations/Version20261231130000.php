<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Accélère l'affichage, les filtres et la purge du journal. Aucune donnée n'est touchée.
 */
final class Version20261231130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute au journal d\'audit un index sur la date, et un sur l\'action et la date';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX IDX_AUDIT_LOG_CREATED_AT ON audit_log (created_at)');
        $this->addSql('CREATE INDEX IDX_AUDIT_LOG_ACTION_CREATED_AT ON audit_log (action, created_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IDX_AUDIT_LOG_CREATED_AT ON audit_log');
        $this->addSql('DROP INDEX IDX_AUDIT_LOG_ACTION_CREATED_AT ON audit_log');
    }
}
