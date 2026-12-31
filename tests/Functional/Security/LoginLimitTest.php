<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Tests\Support\FunctionalTestCase;
use Symfony\Component\Process\Process;

final class LoginLimitTest extends FunctionalTestCase
{
    public function testParallelAttemptsDoNotExceedTheLimit(): void
    {
        $start = (string) (microtime(true) + 1.5);
        $processes = [];
        for ($i = 0; $i < 8; ++$i) {
            $process = new Process([\PHP_BINARY, \dirname(__DIR__, 2).'/Support/consume-login-limit.php', $start]);
            $process->start();
            $processes[] = $process;
        }

        $accepted = 0;
        foreach ($processes as $process) {
            $process->wait();
            self::assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
            $accepted += (int) $process->getOutput();
        }

        // Quatre-vingts essais en même temps : dix passent, pas un de plus.
        self::assertSame(10, $accepted);
    }
}
