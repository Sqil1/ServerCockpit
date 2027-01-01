<?php

declare(strict_types=1);

namespace App\Entity;

use App\Doctrine\InstantType;
use App\Enum\CheckFailure;
use App\Enum\SiteAction;
use App\Enum\SiteState;
use App\Repository\SiteRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un site suivi, avec le résumé de son dernier contrôle.
 *
 * Les instants sont des secondes universelles : le changement d'heure ne fausse aucune durée.
 * Le résumé est écrit par SiteCheckRecorder, en SQL direct : l'application ne fait ici que le lire.
 */
#[ORM\Entity(repositoryClass: SiteRepository::class)]
#[ORM\Table(name: 'site')]
class Site
{
    /** Au-delà, une réponse correcte est « lente ». */
    public const SLOW_MS = 2000;
    /** Trois passages manqués : le dernier résultat ne dit plus rien. */
    public const STALE_SECONDS = 900;
    public const FAILURES_BEFORE_OFFLINE = 2;
    public const CERTIFICATE_ALERT_SECONDS = 14 * 86400;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    private string $name = '';

    #[ORM\Column(length: 255)]
    private string $url = '';

    #[ORM\Column(type: Types::SMALLINT)]
    private int $expectedStatus = 200;

    #[ORM\Column(length: 200, nullable: true)]
    private ?string $expectedText = null;

    #[ORM\Column]
    private bool $isPaused = false;

    #[ORM\Column]
    private bool $isArchived = false;

    /** Début du suivi de cette adresse : rien n'est compté avant. */
    #[ORM\Column(type: InstantType::NAME)]
    private int $watchedSince;

    #[ORM\Column(type: InstantType::NAME, nullable: true)]
    private ?int $lastCheckedAt = null;

    #[ORM\Column(type: InstantType::NAME, nullable: true)]
    private ?int $lastSuccessAt = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $lastStatusCode = null;

    #[ORM\Column(nullable: true)]
    private ?int $lastDurationMs = null;

    #[ORM\Column(length: 30, nullable: true, enumType: CheckFailure::class)]
    private ?CheckFailure $lastFailure = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $consecutiveFailures = 0;

    #[ORM\Column(type: InstantType::NAME, nullable: true)]
    private ?int $certificateExpiresAt = null;

    public function __construct(int $now)
    {
        $this->watchedSince = $now;
    }

    public function stateAt(int $now): SiteState
    {
        return match (true) {
            $this->isPaused => SiteState::Paused,
            null === $this->lastCheckedAt => SiteState::NeverChecked,
            $now - $this->lastCheckedAt > self::STALE_SECONDS => SiteState::Stale,
            $this->consecutiveFailures >= self::FAILURES_BEFORE_OFFLINE => SiteState::Offline,
            // Un premier échec ne prouve rien encore : on garde ce qu'on savait, et l'écran le précise.
            null === $this->lastSuccessAt => SiteState::NeverChecked,
            0 === $this->consecutiveFailures && $this->lastDurationMs > self::SLOW_MS => SiteState::Slow,
            default => SiteState::Online,
        };
    }

    /**
     * Le dernier contrôle a échoué, mais il faut un second échec pour le dire hors ligne.
     */
    public function hasUnconfirmedFailure(): bool
    {
        return $this->consecutiveFailures > 0 && $this->consecutiveFailures < self::FAILURES_BEFORE_OFFLINE;
    }

    public function hasCertificateAlertAt(int $now): bool
    {
        return null !== $this->certificateExpiresAt && $this->certificateExpiresAt - $now <= self::CERTIFICATE_ALERT_SECONDS;
    }

    public function apply(SiteAction $action): void
    {
        match ($action) {
            SiteAction::Pause => $this->isPaused = true,
            SiteAction::Resume => $this->isPaused = false,
            SiteAction::Archive => $this->isArchived = true,
            SiteAction::Restore => $this->isArchived = false,
        };
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    /**
     * Une nouvelle adresse repart de zéro : les anciens résultats parlent d'un autre site.
     */
    public function setUrl(string $url, int $now): static
    {
        if ($url !== $this->url) {
            $this->url = $url;
            $this->watchedSince = $now;
            $this->lastCheckedAt = $this->lastSuccessAt = $this->lastStatusCode = $this->lastDurationMs = null;
            $this->lastFailure = null;
            $this->certificateExpiresAt = null;
            $this->consecutiveFailures = 0;
        }

        return $this;
    }

    public function getExpectedStatus(): int
    {
        return $this->expectedStatus;
    }

    public function setExpectedStatus(int $expectedStatus): static
    {
        $this->expectedStatus = $expectedStatus;

        return $this;
    }

    public function getExpectedText(): ?string
    {
        return $this->expectedText;
    }

    public function setExpectedText(?string $expectedText): static
    {
        $this->expectedText = $expectedText;

        return $this;
    }

    public function isPaused(): bool
    {
        return $this->isPaused;
    }

    public function isArchived(): bool
    {
        return $this->isArchived;
    }

    public function getWatchedSince(): int
    {
        return $this->watchedSince;
    }

    public function getLastCheckedAt(): ?int
    {
        return $this->lastCheckedAt;
    }

    public function getLastSuccessAt(): ?int
    {
        return $this->lastSuccessAt;
    }

    public function getLastStatusCode(): ?int
    {
        return $this->lastStatusCode;
    }

    public function getLastDurationMs(): ?int
    {
        return $this->lastDurationMs;
    }

    public function getLastFailure(): ?CheckFailure
    {
        return $this->lastFailure;
    }

    public function getCertificateExpiresAt(): ?int
    {
        return $this->certificateExpiresAt;
    }
}
