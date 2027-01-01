<?php

declare(strict_types=1);

namespace App\Entity;

use App\Doctrine\InstantType;
use App\Enum\CheckFailure;
use App\Repository\SiteCheckRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Le résultat d'un contrôle, gardé 30 jours. Écrit par SiteCheckRecorder, en SQL direct.
 */
#[ORM\Entity(repositoryClass: SiteCheckRepository::class, readOnly: true)]
#[ORM\Table(name: 'site_check')]
#[ORM\Index(name: 'IDX_SITE_CHECK_SITE_DATE', columns: ['site_id', 'checked_at'])]
#[ORM\Index(name: 'IDX_SITE_CHECK_DATE', columns: ['checked_at'])]
class SiteCheck
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public readonly int $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public readonly Site $site;

    #[ORM\Column(type: InstantType::NAME)]
    public readonly int $checkedAt;

    #[ORM\Column]
    public readonly bool $isOk;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    public readonly ?int $statusCode;

    #[ORM\Column]
    public readonly int $durationMs;

    #[ORM\Column(length: 30, nullable: true, enumType: CheckFailure::class)]
    public readonly ?CheckFailure $failure;
}
