<?php

declare(strict_types=1);

namespace App\Contributions\ReadModel;

/**
 * One invitation with the post made from it, on the page of its topic and in the list of the Location-Empfehlungen
 * (R-90, #92). That list also holds the Erfahrungsberichte nobody was invited for: their `id` is null.
 */
final readonly class InvitationRow
{
    /**
     * @param string      $name      of the invited person, else of the post's author
     * @param string|null $postTitle null before there is a draft
     */
    public function __construct(
        public ?string $id,
        public string $name,
        public ?string $postTitle,
        public ?string $venueName,
        public bool $locked,
        public bool $expired,
        public ?\DateTimeImmutable $lastActivityAt,
        public PieceProgress $progress,
    ) {
    }
}
