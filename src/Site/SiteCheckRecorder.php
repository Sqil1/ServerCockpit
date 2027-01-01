<?php

declare(strict_types=1);

namespace App\Site;

use App\Entity\Site;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;

/**
 * Garde le résultat d'un contrôle. En SQL direct : un contrôle n'est pas un geste, il n'entre pas au journal d'audit.
 */
final class SiteCheckRecorder
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return bool faux si le site a changé d'adresse, ou n'est plus suivi, pendant le contrôle
     */
    public function record(Site $site, SiteCheckResult $result, int $now): bool
    {
        return $this->connection->transactional(function () use ($site, $result, $now): bool {
            $values = [
                'now' => $now,
                'ok' => $result->isOk(),
                'status' => $result->status,
                'duration' => $result->durationMs,
                'failure' => $result->failure?->value,
            ];
            $updated = $this->connection->executeStatement(<<<'SQL'
                UPDATE site SET
                    last_checked_at = :now,
                    last_success_at = CASE WHEN :ok THEN :now ELSE last_success_at END,
                    last_status_code = :status,
                    last_duration_ms = :duration,
                    last_failure = :failure,
                    consecutive_failures = CASE WHEN :ok THEN 0 ELSE consecutive_failures + 1 END,
                    certificate_expires_at = CASE WHEN :ok THEN :certificate ELSE COALESCE(:certificate, certificate_expires_at) END
                WHERE id = :id AND url = :url AND NOT is_paused AND NOT is_archived
                SQL, $values + ['certificate' => $result->certificateExpiresAt, 'id' => $site->getId(), 'url' => $site->getUrl()], ['ok' => Types::BOOLEAN]);
            if (0 === (int) $updated) {
                return false;
            }

            $this->connection->executeStatement(
                'INSERT INTO site_check (site_id, checked_at, is_ok, status_code, duration_ms, failure) VALUES (:id, :now, :ok, :status, :duration, :failure)',
                $values + ['id' => $site->getId()],
                ['ok' => Types::BOOLEAN],
            );

            return true;
        });
    }
}
