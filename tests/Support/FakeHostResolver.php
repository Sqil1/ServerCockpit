<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Site\HostResolverInterface;

/**
 * Remplace le DNS dans tous les tests. Aucune de ces adresses n'est jamais contactée.
 */
final class FakeHostResolver implements HostResolverInterface
{
    public const PUBLIC_IP = '93.184.215.14';

    /**
     * @param array<string, list<string>|list<list<string>>> $answers une liste de listes donne une réponse différente à chaque demande
     */
    public function __construct(private array $answers = [
        'site-fictif.example' => [self::PUBLIC_IP],
        'interne.example' => ['10.0.0.5'],
        'mixte.example' => [self::PUBLIC_IP, '10.0.0.5'],
        'mixte6.example' => [self::PUBLIC_IP, 'fd00::5'],
    ])
    {
    }

    public function resolve(string $host): array
    {
        $answer = $this->answers[$host] ?? [];
        if (\is_array($answer[0] ?? null)) {
            /** @var list<list<string>> $answer */
            $first = array_shift($answer);
            $this->answers[$host] = $answer;

            return $first;
        }

        /* @var list<string> $answer */
        return $answer;
    }
}
