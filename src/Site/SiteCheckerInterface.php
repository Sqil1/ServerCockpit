<?php

declare(strict_types=1);

namespace App\Site;

interface SiteCheckerInterface
{
    public function check(string $url, int $expectedStatus, ?string $expectedText): SiteCheckResult;
}
