<?php

declare(strict_types=1);

namespace App\Cms\Entity;

use App\Cms\Repository\LandingPageSlugHistoryRepository;
use App\Shared\Uid\EntityId;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A former slug of a landing page (#76), so its old address answers a 301. A history slug is
 * unique across all pages. That it never equals another page's current slug is a rule of
 * SaveLandingPageHandler, which also removes the row when a page takes its old slug back.
 * The database checks the slug's form like the page's (chk_landing_page_slug_history_slug).
 */
#[ORM\Entity(repositoryClass: LandingPageSlugHistoryRepository::class)]
#[ORM\Table(name: 'landing_page_slug_history')]
#[ORM\Index(name: 'idx_landing_page_slug_history_landing_page_id', columns: ['landing_page_id'])]
#[ORM\UniqueConstraint(name: 'uk_landing_page_slug_history_slug', columns: ['slug'])]
class LandingPageSlugHistory
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private ?string $id = null;

    #[ORM\ManyToOne(targetEntity: LandingPage::class)]
    #[ORM\JoinColumn(name: 'landing_page_id', nullable: false, onDelete: 'CASCADE')]
    private LandingPage $landingPage;

    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $slug;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    public function __construct(LandingPage $landingPage, string $slug)
    {
        $this->id = EntityId::generate();
        $this->landingPage = $landingPage;
        $this->slug = $slug;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public function id(): string
    {
        \assert(null !== $this->id);

        return $this->id;
    }

    public function landingPage(): LandingPage
    {
        return $this->landingPage;
    }

    public function slug(): string
    {
        return $this->slug;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
