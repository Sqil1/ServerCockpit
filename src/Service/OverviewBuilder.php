<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Site;
use App\Enum\ServiceState;
use App\Enum\SiteState;
use App\Repository\SiteRepository;
use App\ServerService\ServiceStatusReader;
use App\Twig\DurationExtension;
use Psr\Clock\ClockInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Résume les sites et les services pour le tableau de bord : d'abord ce qui ne va pas, du plus grave au moins grave.
 *
 * @phpstan-type Problem array{name: string, kind: string, state: string, tone: string, icon: string, detail: string, url: string}
 */
final class OverviewBuilder
{
    private const SEVERITY = ['danger' => 0, 'warning' => 1, 'neutral' => 2];

    public function __construct(
        private readonly SiteRepository $siteRepository,
        private readonly ServiceStatusReader $serviceReader,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return array{problems: list<Problem>, sites: string, services: string}
     */
    public function build(): array
    {
        $now = $this->clock->now()->getTimestamp();
        $sites = $this->siteRepository->findByArchived(false);
        $report = $this->serviceReader->read();

        $problems = $certificates = [];
        $online = $paused = 0;
        foreach ($sites as $site) {
            $state = $site->stateAt($now);
            $online += \in_array($state, [SiteState::Online, SiteState::Slow], true) ? 1 : 0;
            if (SiteState::Paused === $state) {
                ++$paused;
                continue;
            }
            if (SiteState::Online !== $state || $site->hasUnconfirmedFailure()) {
                $unconfirmed = $site->hasUnconfirmedFailure() && SiteState::Stale !== $state;
                $problems[] = $this->problem($site->getName(), 'Site', $unconfirmed ? 'Un échec, à confirmer' : $state->label(), $unconfirmed ? 'warning' : $state->tone(), $state->icon(), $this->siteDetail($site, $state, $now), $this->siteUrl($site));
            }
            if ($site->hasCertificateAlertAt($now)) {
                $certificates[] = $this->problem($site->getName(), 'Site', 'Certificat', 'warning', 'fa-triangle-exclamation', self::certificateText((int) $site->getCertificateExpiresAt() - $now), $this->siteUrl($site));
            }
        }

        $running = 0;
        $servicesUrl = $this->urlGenerator->generate('app_service_index');
        if (null !== $report->problem) {
            $unknown = ServiceState::Unknown;
            $problems[] = $this->problem('Services du serveur', 'Services', $unknown->label(), $unknown->tone(), $unknown->icon(), $report->problem, $servicesUrl);
        } else {
            foreach ($report->services as $service) {
                if (ServiceState::Running === $service->state) {
                    ++$running;
                    continue;
                }
                $kind = 'docker' === $service->kind ? 'Conteneur' : 'Service';
                $problems[] = $this->problem($service->name, $kind, $service->state->label(), $service->state->tone(), $service->state->icon(), '', $servicesUrl);
            }
        }

        $problems = [...$problems, ...$certificates];
        // Le tri de PHP garde l'ordre des lignes de même gravité.
        usort($problems, static fn (array $a, array $b): int => self::SEVERITY[$a['tone']] <=> self::SEVERITY[$b['tone']]);

        return [
            'problems' => $problems,
            'sites' => $this->sitesText($online, \count($sites) - $paused, $paused),
            'services' => match (true) {
                null !== $report->problem => 'Services : état inconnu.',
                [] === $report->services => 'Aucun service suivi.',
                default => \sprintf('%d %s en marche sur %d.', $running, $running > 1 ? 'services' : 'service', \count($report->services)),
            },
        ];
    }

    public static function certificateText(int $secondsLeft): string
    {
        $days = intdiv($secondsLeft, 86400);

        return match (true) {
            $secondsLeft <= 0 => 'Le certificat a expiré.',
            0 === $days => 'Le certificat expire dans moins d\'un jour.',
            default => \sprintf('Le certificat expire dans %d %s.', $days, $days > 1 ? 'jours' : 'jour'),
        };
    }

    private function sitesText(int $online, int $watched, int $paused): string
    {
        $pausedText = $paused > 0 ? \sprintf(', %d en pause', $paused) : '';

        return 0 === $watched
            ? 'Aucun site suivi'.$pausedText.'.'
            : \sprintf('%d %s en ligne sur %d%s.', $online, $online > 1 ? 'sites' : 'site', $watched, $pausedText);
    }

    private function siteDetail(Site $site, SiteState $state, int $now): string
    {
        return match (true) {
            SiteState::Stale === $state => 'Dernier contrôle il y a '.DurationExtension::format($now - (int) $site->getLastCheckedAt()).'.',
            null !== $site->getLastFailure() => $site->getLastFailure()->label().'.',
            SiteState::Slow === $state => \sprintf('Réponse en %s s.', number_format((int) $site->getLastDurationMs() / 1000, 1, ',', ' ')),
            default => 'En attente du premier contrôle.',
        };
    }

    private function siteUrl(Site $site): string
    {
        return $this->urlGenerator->generate('app_site_show', ['id' => $site->getId()]);
    }

    /**
     * @return Problem
     */
    private function problem(string $name, string $kind, string $state, string $tone, string $icon, string $detail, string $url): array
    {
        return ['name' => $name, 'kind' => $kind, 'state' => $state, 'tone' => $tone, 'icon' => $icon, 'detail' => $detail, 'url' => $url];
    }
}
