<?php

declare(strict_types=1);

/*
 * Un des processus lancés ensemble par LoginLimitTest : il épuise la limite d'essais et compte les essais acceptés.
 *
 * Argument : l'instant de départ commun.
 */

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\SecurityRequestAttributes;

require dirname(__DIR__, 2).'/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__, 2).'/.env', 'test');
$kernel = new Kernel('test', true);
$kernel->boot();
$limiter = $kernel->getContainer()->get('test.service_container')->get('app.login_rate_limiter');

$request = Request::create('/login', 'POST', server: ['REMOTE_ADDR' => '203.0.113.9']);
$request->attributes->set(SecurityRequestAttributes::LAST_USERNAME, 'cible@example.com');

$accepted = 0;
while (microtime(true) < (float) $argv[1]) {
    usleep(200);
}
for ($i = 0; $i < 10; ++$i) {
    $accepted += $limiter->consume($request)->isAccepted() ? 1 : 0;
}
echo $accepted;
