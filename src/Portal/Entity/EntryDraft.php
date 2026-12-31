<?php

declare(strict_types=1);

namespace App\Portal\Entity;

use App\Portal\Repository\EntryDraftRepository;
use App\Portal\ValueObject\EntryScreen;
use App\Shared\Uid\EntityId;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A location's first answers (#97, S29), kept until the first chapter ends: then the location exists and the draft is
 * deleted. It goes with its manager (CASCADE).
 */
#[ORM\Entity(repositoryClass: EntryDraftRepository::class)]
#[ORM\Table(name: 'portal_entry_drafts')]
#[ORM\Index(name: 'idx_portal_entry_drafts_portal_user_id', columns: ['portal_user_id'])]
class EntryDraft
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: PortalUser::class)]
    #[ORM\JoinColumn(name: 'portal_user_id', nullable: false, onDelete: 'CASCADE')]
    private PortalUser $user;

    /**
     * The keys of `EntryAnswers`. No answers are held as a stdClass, so they are stored as `{}`, not as the `[]` an
     * empty PHP array encodes to.
     *
     * @var array<string, scalar>|\stdClass
     */
    #[ORM\Column(type: Types::JSONB, options: ['default' => '{}'])]
    private array|\stdClass $answers;

    #[ORM\Column(type: Types::STRING, length: 12, enumType: EntryScreen::class, options: ['default' => 'art'])]
    private EntryScreen $currentScreen = EntryScreen::Kind;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    public function __construct(PortalUser $user, \DateTimeImmutable $now)
    {
        $this->id = EntityId::generate();
        $this->user = $user;
        $this->answers = new \stdClass();
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function belongsTo(string $portalUserId): bool
    {
        return $this->user->id() === $portalUserId;
    }

    public function currentScreen(): EntryScreen
    {
        return $this->currentScreen;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * @param array<string, scalar|null> $answers the saved screen's own keys; null takes an answer back
     */
    public function save(array $answers, EntryScreen $screen, \DateTimeImmutable $at): void
    {
        $merged = array_filter([...(array) $this->answers, ...$answers], static fn (mixed $answer): bool => null !== $answer);

        $this->answers = [] === $merged ? new \stdClass() : $merged;
        $this->currentScreen = $screen;
        $this->updatedAt = $at;
    }
}
