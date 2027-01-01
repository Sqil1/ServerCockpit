<?php

declare(strict_types=1);

/*
 * Retire ses droits à un administrateur, à un instant donné. Lancé deux fois en même temps par TransactionTest.
 */

use App\Entity\User;
use App\Exception\AccountRuleException;
use App\Kernel;
use App\Service\AccountManager;

$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
require dirname(__DIR__).'/bootstrap.php';

$kernel = new Kernel('test', false);
$kernel->boot();
$container = $kernel->getContainer()->get('test.service_container');
$users = $container->get('doctrine')->getRepository(User::class);
$actor = $users->findOneBy(['email' => $argv[2]]);
$target = $users->findOneBy(['email' => $argv[3]]);

usleep((int) max(0, ((float) $argv[1] - microtime(true)) * 1_000_000));

try {
    $container->get(AccountManager::class)->save($target->setRoles(['ROLE_USER']), $actor);
    echo 'fait';
} catch (AccountRuleException) {
    echo 'refusé';
}
