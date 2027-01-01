<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Site;
use App\Enum\SiteState;
use App\Site\Availability;
use App\Site\SiteDays;
use App\Twig\DurationExtension;

/**
 * Prépare la carte d'un site pour le tableau de bord : état, disponibilité, et une barre par tranche de 24 heures.
 *
 * @phpstan-type Card array{name: string, state: string, tone: string, rate: string, period: string, days: list<'ok'|'failure'|'none'>, daysText: string, url: string}
 */
final class SiteCardBuilder
{
    private const MAX_LISTED_DAYS = 4;
    private const DAY = 86400;

    /**
     * @param list<Availability> $days la plus ancienne d'abord
     *
     * @return Card
     */
    public function build(Site $site, int $now, array $days, ?int $offlineSince, string $url): array
    {
        $state = $site->stateAt($now);
        $unconfirmed = $site->hasUnconfirmedFailure() && !\in_array($state, [SiteState::Paused, SiteState::Stale], true);
        $total = new Availability(
            array_sum(array_map(static fn (Availability $day): int => $day->up, $days)),
            array_sum(array_map(static fn (Availability $day): int => $day->down, $days)),
            array_sum(array_map(static fn (Availability $day): int => $day->period, $days)),
        );

        return [
            'name' => $site->getName(),
            'state' => $unconfirmed ? 'Un échec, à confirmer' : $this->stateText($site, $state, $now, $offlineSince),
            'tone' => $unconfirmed ? 'warning' : $state->tone(),
            'rate' => null === $total->percentage() ? 'Pas encore de mesure' : str_replace('.', ',', (string) $total->percentage()).' %',
            'period' => $this->periodText($total->period),
            'days' => array_map(static fn (Availability $day): string => match (true) {
                $day->down > 0 => 'failure',
                $day->up > 0 => 'ok',
                default => 'none',
            }, $days),
            'daysText' => $this->daysText($days, $total),
            'url' => $url,
        ];
    }

    /**
     * « depuis 12 min ». Les contrôles sont gardés 30 jours : au-delà, le début de la panne n'est plus connu.
     */
    public static function sinceText(int $now, ?int $since): string
    {
        return match (true) {
            null === $since => '',
            $now - $since >= (SiteDays::DAYS - 1) * self::DAY => \sprintf(' depuis plus de %d jours', SiteDays::DAYS - 1),
            default => ' depuis '.DurationExtension::format($now - $since),
        };
    }

    private function stateText(Site $site, SiteState $state, int $now, ?int $offlineSince): string
    {
        return match ($state) {
            SiteState::Online, SiteState::Slow => $state->label().', '.number_format((int) $site->getLastDurationMs() / 1000, 2, ',', ' ').' s',
            SiteState::Offline => $state->label().self::sinceText($now, $offlineSince),
            default => $state->label(),
        };
    }

    /**
     * Un site suivi depuis peu ne doit pas se vanter de 30 jours.
     */
    private function periodText(int $seconds): string
    {
        return $seconds >= self::DAY ? intdiv($seconds, self::DAY).' j' : DurationExtension::format($seconds);
    }

    /**
     * Dit en mots ce que montrent les barres.
     *
     * @param list<Availability> $days
     */
    private function daysText(array $days, Availability $total): string
    {
        $failures = [];
        foreach (array_reverse($days) as $ago => $day) {
            if ($day->down > 0) {
                $failures[] = match ($ago) {
                    0 => 'ces dernières 24 heures',
                    1 => 'il y a 1 jour',
                    default => \sprintf('il y a %d jours', $ago),
                };
            }
        }

        $text = match (true) {
            0 === $total->checked() => 'Aucun contrôle sur 30 jours',
            [] === $failures => 'Aucun échec relevé',
            \count($failures) > self::MAX_LISTED_DAYS => \sprintf('Échecs sur %d jours, le plus récent : %s', \count($failures), $failures[0]),
            default => 'Échecs : '.implode(', ', $failures),
        };
        if ($total->checked() > 0 && $total->unchecked() >= 3600) {
            $text .= '. '.DurationExtension::format($total->unchecked()).' sans contrôle';
        }

        return $text.'.';
    }
}
