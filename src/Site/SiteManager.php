<?php

declare(strict_types=1);

namespace App\Site;

use App\Entity\Site;
use App\Enum\SiteAction;
use App\Exception\SiteRuleException;
use App\Repository\SiteRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Seul passage pour ajouter un site ou changer son suivi.
 */
final class SiteManager
{
    /**
     * Un site muet occupe dix secondes : au-delà, un passage durerait plus de cinq minutes.
     */
    public const MAX_ACTIVE = 20;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SiteRepository $siteRepository,
    ) {
    }

    /**
     * @throws SiteRuleException
     */
    public function add(Site $site): void
    {
        $this->checkRoom();
        $this->entityManager->persist($site);
        $this->entityManager->flush();
    }

    /**
     * @throws SiteRuleException
     */
    public function apply(Site $site, SiteAction $action): void
    {
        if (SiteAction::Restore === $action && $site->isArchived()) {
            $this->checkRoom();
        }
        $site->apply($action);
        $this->entityManager->flush();
    }

    private function checkRoom(): void
    {
        if ($this->siteRepository->count(['isArchived' => false]) >= self::MAX_ACTIVE) {
            throw new SiteRuleException(\sprintf('Vous suivez déjà %d sites, le maximum. Archivez-en un d\'abord.', self::MAX_ACTIVE));
        }
    }
}
