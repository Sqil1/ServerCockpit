<?php

declare(strict_types=1);

namespace App\Site;

use App\Enum\CheckFailure;

final class SiteCheckResult
{
    public function __construct(
        public readonly ?CheckFailure $failure,
        public readonly ?int $status,
        public readonly int $durationMs,
        public readonly ?int $certificateExpiresAt,
    ) {
    }

    public function isOk(): bool
    {
        return null === $this->failure;
    }
}
