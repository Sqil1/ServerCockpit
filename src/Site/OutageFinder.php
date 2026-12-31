<?php

declare(strict_types=1);

namespace App\Site;

use App\Entity\Site;
use App\Repository\SiteCheckRepository;

/**
 * Retrouve les pannes dans une suite de contrôles : au moins deux échecs de suite.
 */
final class OutageFinder
{
    /**
     * @param list<array{at: int, ok: bool}> $checks du plus ancien au plus récent
     *
     * @return list<Outage> la plus récente d'abord
     */
    public function find(array $checks, int $now): array
    {
        $outages = [];
        $start = $previous = null;
        $failures = 0;
        $gap = false;

        foreach ($checks as $check) {
            if (null !== $start && $check['at'] - $previous > SiteCheckRepository::MAX_COVERED_SECONDS) {
                $gap = true;
            }
            $previous = $check['at'];

            if (!$check['ok']) {
                $start ??= $check['at'];
                ++$failures;
                continue;
            }

            if (null !== $start && $failures >= Site::FAILURES_BEFORE_OFFLINE) {
                $outages[] = new Outage($start, $check['at'], $gap);
            }
            $start = null;
            $failures = 0;
            $gap = false;
        }

        if (null !== $start && $failures >= Site::FAILURES_BEFORE_OFFLINE) {
            $outages[] = new Outage($start, null, $gap || $now - $previous > SiteCheckRepository::MAX_COVERED_SECONDS);
        }

        return array_reverse($outages);
    }
}
