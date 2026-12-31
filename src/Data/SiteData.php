<?php

declare(strict_types=1);

namespace App\Data;

use App\Entity\Site;
use App\Validator\PublicSiteAddress;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Ce que l'administrateur saisit. Rien n'arrive au site suivi avant d'être vérifié.
 */
final class SiteData
{
    #[Assert\NotBlank(message: 'Indiquez un nom.')]
    #[Assert\Length(max: 100, maxMessage: 'Le nom ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $name = null;

    #[Assert\Sequentially([
        new Assert\NotBlank(message: 'Indiquez une adresse, comme https://www.exemple.fr/.'),
        new Assert\Length(max: 255, maxMessage: 'L\'adresse ne peut pas dépasser {{ limit }} caractères.'),
        new PublicSiteAddress(),
    ])]
    public ?string $url = null;

    #[Assert\NotNull(message: 'Indiquez un code entre 200 et 599.')]
    #[Assert\Range(notInRangeMessage: 'Indiquez un code entre 200 et 599.', min: 200, max: 599)]
    public ?int $expectedStatus = 200;

    #[Assert\Length(max: 200, maxMessage: 'Le texte ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $expectedText = null;

    public static function fromSite(Site $site): self
    {
        $data = new self();
        $data->name = $site->getName();
        $data->url = $site->getUrl();
        $data->expectedStatus = $site->getExpectedStatus();
        $data->expectedText = $site->getExpectedText();

        return $data;
    }

    public function applyTo(Site $site, int $now): void
    {
        $site->setName((string) $this->name)
            ->setUrl((string) $this->url, $now)
            ->setExpectedStatus((int) $this->expectedStatus)
            ->setExpectedText($this->expectedText);
    }
}
