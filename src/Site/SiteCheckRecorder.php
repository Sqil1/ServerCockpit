<?php

declare(strict_types=1);

namespace App\Site;

use App\Entity\Site;
use Doctrine\DBAL\Connection;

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
                'ok' => (int) $result->isOk(),
                'status' => $result->status,
                'duration' => $result->durationMs,
                'failure' => $result->failure?->value,
            ];
            $updated = $this->connection->executeStatement(<<<'SQL'
                UPDATE site SET
                    last_checked_at = :now,
                    last_success_at = IF(:ok, :now, last_success_at),
                    last_status_code = :status,
                    last_duration_ms = :duration,
                    last_failure = :failure,
                    consecutive_failures = IF(:ok, 0, consecutive_failures + 1),
                    certificate_expires_at = IF(:ok, :certificate, COALESCE(:certificate, certificate_expires_at))
                WHERE id = :id AND url = :url AND is_paused = 0 AND is_archived = 0
                SQL, $values + ['certificate' => $result->certificateExpiresAt, 'id' => $site->getId(), 'url' => $site->getUrl()]);
            if (0 === (int) $updated) {
                return false;
            }

            $this->connection->executeStatement(
                'INSERT INTO site_check (site_id, checked_at, is_ok, status_code, duration_ms, failure) VALUES (:id, :now, :ok, :status, :duration, :failure)',
                $values + ['id' => $site->getId()],
            );

            return true;
        });
    }
}
