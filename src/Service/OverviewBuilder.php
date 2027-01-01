<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Site;
use App\Enum\CheckFailure;
use App\Enum\ServiceState;
use App\Enum\SiteState;
use App\Repository\SiteCheckRepository;
use App\Repository\SiteRepository;
use App\ServerService\ServiceReport;
use App\ServerService\ServiceStatus;
use App\ServerService\ServiceStatusReader;
use App\Site\SiteDays;
use App\Twig\DurationExtension;
use Psr\Clock\ClockInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Résume les sites et les services pour le tableau de bord : d'abord ce qui ne va pas, du plus grave au moins grave.
 *
 * @phpstan-import-type Card from SiteCardBuilder
 *
 * @phpstan-type Problem array{title: string, name: string, kind: string, state: string, tone: string, detail: string, url: string}
 * @phpstan-type Drawer array{name: string, exactName: string, kind: string, state: string, tone: string, url: string}
 */
final class OverviewBuilder
{
    /** Au-delà, les noms ne seraient plus lisibles sur la machine. */
    public const MAX_DRAWERS = 12;
    private const SEVERITY = ['danger' => 0, 'warning' => 1, 'unknown' => 1, 'neutral' => 2, 'ok' => 3];

    public function __construct(
        private readonly SiteRepository $siteRepository,
        private readonly ServiceStatusReader $serviceReader,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly ClockInterface $clock,
        private readonly SiteDays $siteDays,
        private readonly SiteCheckRepository $checkRepository,
        private readonly SiteCardBuilder $cardBuilder,
    ) {
    }

    /**
     * @return array{problems: list<Problem>, sites: string, services: string, cards: list<Card>, drawers: list<Drawer>, otherDrawers: int, servicesProblem: string|null}
     */
    public function build(): array
    {
        $now = $this->clock->now()->getTimestamp();
        $sites = $this->siteRepository->findByArchived(false);
        $report = $this->serviceReader->read();

        $days = $this->siteDays->of($sites, $now);
        $offlineSince = [] === array_filter($sites, static fn (Site $site): bool => SiteState::Offline === $site->stateAt($now)) ? [] : $this->checkRepository->offlineSince();

        $problems = $certificates = $cards = [];
        $online = $paused = 0;
        foreach ($sites as $site) {
            $state = $site->stateAt($now);
            $since = $offlineSince[$site->getId()] ?? null;
            $cards[] = $this->cardBuilder->build($site, $now, $days[$site->getId()], $since, $this->siteUrl($site));
            $online += \in_array($state, [SiteState::Online, SiteState::Slow], true) ? 1 : 0;
            if (SiteState::Paused === $state) {
                ++$paused;
                continue;
            }
            if (SiteState::Online !== $state || $site->hasUnconfirmedFailure()) {
                $unconfirmed = $site->hasUnconfirmedFailure() && SiteState::Stale !== $state;
                $problems[] = [
                    'title' => $unconfirmed ? $site->getName().' : un échec, à confirmer' : $state->titleFor($site->getName()),
                    'name' => $site->getName(),
                    'kind' => 'Site',
                    'state' => $unconfirmed ? 'Un échec, à confirmer' : $state->label(),
                    'tone' => $unconfirmed ? 'warning' : $state->tone(),
                    'detail' => $this->siteDetail($site, $state, $now, $since),
                    'url' => $this->siteUrl($site),
                ];
            }
            if ($site->hasCertificateAlertAt($now)) {
                $certificates[] = [
                    'title' => 'Certificat de '.$site->getName(),
                    'name' => $site->getName(),
                    'kind' => 'Site',
                    'state' => 'Certificat',
                    'tone' => 'warning',
                    'detail' => ucfirst(str_replace('Le certificat ', '', self::certificateText((int) $site->getCertificateExpiresAt() - $now))),
                    'url' => $this->siteUrl($site),
                ];
            }
        }

        $running = 0;
        $servicesUrl = $this->urlGenerator->generate('app_service_index');
        if (null !== $report->problem) {
            $problems[] = [
                'title' => 'État des services inconnu',
                'name' => 'Services et conteneurs',
                'kind' => 'Services',
                'state' => ServiceState::Unknown->label(),
                'tone' => ServiceState::Unknown->tone(),
                'detail' => $report->problem,
                'url' => $servicesUrl,
            ];
        } else {
            foreach ($report->services as $service) {
                if (ServiceState::Running === $service->state) {
                    ++$running;
                    continue;
                }
                $problems[] = [
                    'title' => $service->state->titleFor($service->displayName()),
                    'name' => $service->displayName(),
                    'kind' => $service->kindLabel(),
                    'state' => $service->state->label(),
                    'tone' => $service->state->tone(),
                    'detail' => $this->serviceDetail($service),
                    'url' => $servicesUrl,
                ];
            }
        }

        $problems = [...$problems, ...$certificates];
        // Le tri de PHP garde l'ordre des lignes de même gravité.
        usort($problems, static fn (array $a, array $b): int => self::SEVERITY[$a['tone']] <=> self::SEVERITY[$b['tone']]);

        return [
            'problems' => $problems,
            'sites' => $this->sitesText($online, \count($sites) - $paused, $paused),
            'services' => match (true) {
                null !== $report->problem => 'Services et conteneurs : état inconnu.',
                [] === $report->services => 'Aucun service ni conteneur suivi.',
                default => \sprintf('Services et conteneurs : %d en marche sur %d.', $running, \count($report->services)),
            },
            'cards' => $cards,
            'drawers' => $this->drawers($report, $servicesUrl),
            'otherDrawers' => max(0, \count($report->services) - self::MAX_DRAWERS),
            'servicesProblem' => $report->problem,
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

    /**
     * L'ordre du serveur, pour que chaque tiroir garde sa place. S'il y en a trop, ceux qui vont mal passent devant.
     *
     * @return list<Drawer>
     */
    private function drawers(ServiceReport $report, string $url): array
    {
        $services = $report->services;
        if (\count($services) > self::MAX_DRAWERS) {
            usort($services, static fn (ServiceStatus $a, ServiceStatus $b): int => self::SEVERITY[$a->state->tone()] <=> self::SEVERITY[$b->state->tone()]);
        }

        return array_map(static fn (ServiceStatus $service): array => [
            'name' => $service->displayName(),
            'exactName' => $service->name,
            'kind' => $service->kindLabel(),
            'state' => $service->state->shortLabel(),
            'tone' => $service->state->tone(),
            'url' => $url.'#'.$service->anchor(),
        ], \array_slice($services, 0, self::MAX_DRAWERS));
    }

    private function serviceDetail(ServiceStatus $service): string
    {
        return match (true) {
            null === $service->restarts || 0 === $service->restarts => $service->kindLabel().'.',
            1 === $service->restarts => $service->kindLabel().', 1 redémarrage automatique.',
            default => \sprintf('%s, %d redémarrages automatiques.', $service->kindLabel(), $service->restarts),
        };
    }

    private function siteDetail(Site $site, SiteState $state, int $now, ?int $offlineSince): string
    {
        $since = SiteCardBuilder::sinceText($now, $offlineSince);

        return match (true) {
            SiteState::Stale === $state => 'Dernier contrôle il y a '.DurationExtension::format($now - (int) $site->getLastCheckedAt()).'.',
            CheckFailure::WrongStatus === $site->getLastFailure() => 'Code '.$site->getLastStatusCode().('' === $since ? '' : ','.$since).'.',
            null !== $site->getLastFailure() => $site->getLastFailure()->label().('' === $since ? '' : ','.$since).'.',
            SiteState::Slow === $state => \sprintf('Réponse en %s s.', number_format((int) $site->getLastDurationMs() / 1000, 1, ',', ' ')),
            default => 'En attente du premier contrôle.',
        };
    }

    private function siteUrl(Site $site): string
    {
        return $this->urlGenerator->generate('app_site_show', ['id' => $site->getId()]);
    }
}
