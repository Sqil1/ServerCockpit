<?php

declare(strict_types=1);

namespace App\Tests\Unit\Site;

use App\Site\Outage;
use App\Site\OutageFinder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OutageFinderTest extends TestCase
{
    /**
     * Une lettre par contrôle, toutes les cinq minutes : o réponse correcte, x échec, espace pas de contrôle.
     *
     * @return iterable<string, array{string, list<array{int, int|null, bool}>}> début et fin en minutes, durée incertaine
     */
    public static function histories(): iterable
    {
        yield 'aucun contrôle' => ['', []];
        yield 'tout va bien' => ['oooo', []];
        yield 'un échec isolé n\'est pas une panne' => ['ooxoo', []];
        yield 'deux échecs' => ['ooxxoo', [[10, 20, false]]];
        yield 'deux pannes, la dernière d\'abord' => ['xxoxxxo', [[15, 30, false], [0, 10, false]]];
        yield 'panne en cours' => ['oxxx', [[5, null, false]]];
        yield 'contrôles manquants pendant la panne' => ['oxx    xo', [[5, 40, true]]];
        yield 'contrôles manquants avant le retour' => ['oxx     o', [[5, 40, true]]];
        yield 'plus aucun contrôle depuis' => ['oxx       ', [[5, null, true]]];
    }

    /**
     * @param list<array{int, int|null, bool}> $expected
     */
    #[DataProvider('histories')]
    public function testOutages(string $history, array $expected): void
    {
        $checks = [];
        foreach (str_split($history) as $i => $letter) {
            if (\in_array($letter, ['o', 'x'], true)) {
                $checks[] = ['at' => 1_800_000_000 + $i * 300, 'ok' => 'o' === $letter];
            }
        }
        $now = 1_800_000_000 + \strlen($history) * 300;

        self::assertSame($expected, array_map(
            static fn (Outage $outage): array => [intdiv($outage->start - 1_800_000_000, 60), null === $outage->end ? null : intdiv($outage->end - 1_800_000_000, 60), $outage->isUncertain],
            (new OutageFinder())->find($checks, $now),
        ));
    }
}
