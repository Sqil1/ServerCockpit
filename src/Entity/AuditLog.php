<?php

namespace App\Entity;

use App\Enum\AuditAction;
use App\Repository\AuditLogRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: AuditLogRepository::class)]
#[ORM\Index(name: 'IDX_AUDIT_LOG_CREATED_AT', columns: ['created_at'])]
#[ORM\Index(name: 'IDX_AUDIT_LOG_ACTION_CREATED_AT', columns: ['action', 'created_at'])]
class AuditLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 50)]
    private ?string $action = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $entityType = null;

    #[ORM\Column(nullable: true)]
    private ?int $entityId = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?User $user = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $oldData = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $newData = null;

    #[ORM\Column(length: 45, nullable: true)]
    private ?string $ipAddress = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $userAgent = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $createdAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAction(): ?string
    {
        return $this->action;
    }

    public function getActionLabel(): string
    {
        return AuditAction::labelOf($this->action);
    }

    public function setAction(string $action): static
    {
        $this->action = $action;

        return $this;
    }

    public function getEntityType(): ?string
    {
        return $this->entityType;
    }

    public function getEntityTypeLabel(): string
    {
        return self::labelOfEntityType($this->entityType);
    }

    public static function labelOfEntityType(?string $entityType): string
    {
        return match ($entityType) {
            'User' => 'Compte',
            'AuditLog' => 'Journal',
            'Site' => 'Site',
            default => (string) $entityType,
        };
    }

    public function setEntityType(?string $entityType): static
    {
        $this->entityType = $entityType;

        return $this;
    }

    public function getEntityId(): ?int
    {
        return $this->entityId;
    }

    public function setEntityId(?int $entityId): static
    {
        $this->entityId = $entityId;

        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getOldData(): ?array
    {
        return $this->oldData;
    }

    public function setOldData(?array $oldData): static
    {
        $this->oldData = $oldData;

        return $this;
    }

    public function getNewData(): ?array
    {
        return $this->newData;
    }

    public function setNewData(?array $newData): static
    {
        $this->newData = $newData;

        return $this;
    }

    public function getIpAddress(): ?string
    {
        return $this->ipAddress;
    }

    public function setIpAddress(?string $ipAddress): static
    {
        $this->ipAddress = $ipAddress;

        return $this;
    }

    public function getUserAgent(): ?string
    {
        return $this->userAgent;
    }

    public function setUserAgent(?string $userAgent): static
    {
        $this->userAgent = $userAgent;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    /**
     * La description à lire. Une page vue est enregistrée avec le nom technique de sa route :
     * le nom français est choisi à l'affichage, donc les anciennes lignes l'ont aussi.
     */
    public function getDescriptionLabel(): ?string
    {
        if (AuditAction::PageView->value !== $this->action || 1 !== preg_match('/^(\w+) (\(.*\))$/s', (string) $this->description, $parts)) {
            return $this->description;
        }

        return self::labelOfPage($parts[1]).' '.$parts[2];
    }

    /**
     * Une route inconnue garde son nom technique : mieux vaut un nom obscur qu'un nom faux.
     */
    public static function labelOfPage(string $route): string
    {
        return match ($route) {
            // « app_dashboard », « app_audit_log » et « app_audit_log_show » : noms des premières versions.
            'dashboard_index', 'app_dashboard' => 'Système',
            'app_site_index' => 'Sites',
            'app_site_show' => 'Fiche du site',
            'app_site_new' => 'Ajouter un site',
            'app_site_edit' => 'Modifier le site',
            'app_service_index' => 'Services et conteneurs',
            'app_audit_log_index', 'app_audit_log' => 'Journal',
            'app_audit_log_index_show', 'app_audit_log_show' => 'Détail d\'une ligne du journal',
            'app_user_index' => 'Comptes',
            'app_user_show' => 'Fiche du compte',
            'app_user_new' => 'Nouveau compte',
            'app_user_edit' => 'Modifier le compte',
            default => $route,
        };
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }
}
