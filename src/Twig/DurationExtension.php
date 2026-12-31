<?php

declare(strict_types=1);

namespace App\Twig;

use App\Service\OverviewBuilder;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * Écrit une durée en secondes comme on la dit : « 2 j 3 h », « 20 min ».
 */
final class DurationExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            new TwigFilter('duration', self::format(...)),
            new TwigFilter('certificate_text', OverviewBuilder::certificateText(...)),
        ];
    }

    /**
     * Les deux plus grandes unités suffisent.
     */
    public static function format(int $seconds): string
    {
        $seconds = max(0, $seconds);
        // Au-delà d'une minute, les secondes n'apprennent rien.
        $seconds -= $seconds >= 60 ? $seconds % 60 : 0;
        $parts = [];
        foreach (['j' => 86400, 'h' => 3600, 'min' => 60, 's' => 1] as $unit => $size) {
            $value = intdiv($seconds, $size);
            $seconds %= $size;
            if ($value > 0) {
                $parts[] = $value.' '.$unit;
            } elseif ([] !== $parts) {
                break;
            }
            if (2 === \count($parts)) {
                break;
            }
        }

        return implode(' ', $parts) ?: '0 s';
    }
}
