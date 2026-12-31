<?php

declare(strict_types=1);

/*
 * Cherche des secrets dans le dépôt avec gitleaks, un programme à part.
 * Sans gitleaks, le contrôle n'est pas fait, et le résultat le dit.
 */

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

require dirname(__DIR__).'/vendor/autoload.php';

$gitleaks = (new ExecutableFinder())->find('gitleaks');

if (null === $gitleaks) {
    echo "ATTENTION : gitleaks n'est pas installé. La recherche de secrets N'A PAS ÉTÉ FAITE.\n";
    exit(0);
}

$process = new Process([$gitleaks, 'git', '--redact', '--no-banner', '--verbose', '.'], dirname(__DIR__), timeout: 300);

exit($process->run(static function (string $type, string $buffer): void {
    echo $buffer;
}));
