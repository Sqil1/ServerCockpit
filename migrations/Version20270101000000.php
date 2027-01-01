<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Première migration pour PostgreSQL. Elle remplace celles de MySQL, jamais installées (décision D32).
 */
final class Version20270101000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée toutes les tables pour PostgreSQL';
    }

    public function up(Schema $schema): void
    {
        // « É », « é » et « e » donnent « e ». Sert à la recherche et à l'unicité du nom d'utilisateur.
        $this->addSql(<<<'SQL'
            CREATE FUNCTION search_key(text) RETURNS text
                LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE
                RETURN lower(regexp_replace(normalize($1, NFD), '[\u0300-\u036f]', '', 'g'))
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE "user" (
                id SERIAL NOT NULL,
                usr_cre INT DEFAULT NULL,
                usr_upd INT DEFAULT NULL,
                email VARCHAR(180) NOT NULL,
                username VARCHAR(50) NOT NULL,
                roles JSON NOT NULL,
                password VARCHAR(255) NOT NULL,
                first_name VARCHAR(100) DEFAULT NULL,
                last_name VARCHAR(100) DEFAULT NULL,
                is_active BOOLEAN NOT NULL,
                last_login_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
                dat_cre TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                dat_upd TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
                login_attempts INT DEFAULT 0 NOT NULL,
                is_locked BOOLEAN NOT NULL,
                last_login TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
                PRIMARY KEY(id),
                CONSTRAINT CHK_USER_EMAIL_LOWER CHECK (email = lower(email)),
                CONSTRAINT FK_8D93D649D4B6081C FOREIGN KEY (usr_cre) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE,
                CONSTRAINT FK_8D93D649892C85CA FOREIGN KEY (usr_upd) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE
            )
            SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_8D93D649E7927C74 ON "user" (email)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_USER_USERNAME_KEY ON "user" (search_key(username))');
        $this->addSql('CREATE INDEX IDX_8D93D649D4B6081C ON "user" (usr_cre)');
        $this->addSql('CREATE INDEX IDX_8D93D649892C85CA ON "user" (usr_upd)');

        $this->addSql(<<<'SQL'
            CREATE TABLE audit_log (
                id SERIAL NOT NULL,
                user_id INT DEFAULT NULL,
                action VARCHAR(50) NOT NULL,
                entity_type VARCHAR(100) DEFAULT NULL,
                entity_id INT DEFAULT NULL,
                old_data JSON DEFAULT NULL,
                new_data JSON DEFAULT NULL,
                ip_address VARCHAR(45) DEFAULT NULL,
                user_agent VARCHAR(255) DEFAULT NULL,
                description TEXT DEFAULT NULL,
                created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                PRIMARY KEY(id),
                CONSTRAINT FK_F6E1C0F5A76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE
            )
            SQL);
        $this->addSql('CREATE INDEX IDX_F6E1C0F5A76ED395 ON audit_log (user_id)');
        $this->addSql('CREATE INDEX IDX_AUDIT_LOG_CREATED_AT ON audit_log (created_at)');
        $this->addSql('CREATE INDEX IDX_AUDIT_LOG_ACTION_CREATED_AT ON audit_log (action, created_at)');

        // Les instants sont en secondes universelles, sur 64 bits : un INT s'arrête en 2038.
        $this->addSql(<<<'SQL'
            CREATE TABLE site (
                id SERIAL NOT NULL,
                name VARCHAR(100) NOT NULL,
                url VARCHAR(255) NOT NULL,
                expected_status SMALLINT NOT NULL,
                expected_text VARCHAR(200) DEFAULT NULL,
                is_paused BOOLEAN NOT NULL,
                is_archived BOOLEAN NOT NULL,
                watched_since BIGINT NOT NULL,
                last_checked_at BIGINT DEFAULT NULL,
                last_success_at BIGINT DEFAULT NULL,
                last_status_code SMALLINT DEFAULT NULL,
                last_duration_ms INT DEFAULT NULL,
                last_failure VARCHAR(30) DEFAULT NULL,
                consecutive_failures INT DEFAULT 0 NOT NULL,
                certificate_expires_at BIGINT DEFAULT NULL,
                PRIMARY KEY(id)
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE site_check (
                id SERIAL NOT NULL,
                site_id INT NOT NULL,
                checked_at BIGINT NOT NULL,
                is_ok BOOLEAN NOT NULL,
                status_code SMALLINT DEFAULT NULL,
                duration_ms INT NOT NULL,
                failure VARCHAR(30) DEFAULT NULL,
                PRIMARY KEY(id),
                CONSTRAINT FK_F8D47C16F6BD1646 FOREIGN KEY (site_id) REFERENCES site (id) NOT DEFERRABLE INITIALLY IMMEDIATE
            )
            SQL);
        $this->addSql('CREATE INDEX IDX_SITE_CHECK_SITE_DATE ON site_check (site_id, checked_at)');
        $this->addSql('CREATE INDEX IDX_SITE_CHECK_DATE ON site_check (checked_at)');

        // Symfony Messenger attend cette table.
        $this->addSql(<<<'SQL'
            CREATE TABLE messenger_messages (
                id BIGSERIAL NOT NULL,
                body TEXT NOT NULL,
                headers TEXT NOT NULL,
                queue_name VARCHAR(190) NOT NULL,
                created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                available_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                delivered_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
                PRIMARY KEY(id)
            )
            SQL);
        $this->addSql('CREATE INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 ON messenger_messages (queue_name, available_at, delivered_at, id)');

        // Doctrine relit ces commentaires pour reconnaître le type de chaque colonne.
        foreach (['audit_log.created_at', '"user".last_login_at', '"user".dat_cre', '"user".dat_upd', 'messenger_messages.created_at', 'messenger_messages.available_at', 'messenger_messages.delivered_at'] as $column) {
            $this->addSql('COMMENT ON COLUMN '.$column.' IS \'(DC2Type:datetime_immutable)\'');
        }
        foreach (['site.watched_since', 'site.last_checked_at', 'site.last_success_at', 'site.certificate_expires_at', 'site_check.checked_at'] as $column) {
            $this->addSql('COMMENT ON COLUMN '.$column.' IS \'(DC2Type:instant)\'');
        }
    }

    public function down(Schema $schema): void
    {
        foreach (['"user"', 'audit_log', 'site', 'site_check', 'messenger_messages'] as $table) {
            $this->abortIf(
                (bool) $this->connection->fetchOne('SELECT EXISTS (SELECT 1 FROM '.$table.')'),
                'La base contient des données. Rien n\'a été effacé. Pour revenir en arrière, restaurez une sauvegarde.',
            );
        }

        foreach (['messenger_messages', 'site_check', 'site', 'audit_log', '"user"'] as $table) {
            $this->addSql('DROP TABLE '.$table);
        }
        $this->addSql('DROP FUNCTION search_key(text)');
    }
}
