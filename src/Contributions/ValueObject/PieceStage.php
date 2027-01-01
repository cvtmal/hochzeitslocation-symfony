<?php

declare(strict_types=1);

namespace App\Contributions\ValueObject;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * How far a Hochzeitstipp or a Location-Empfehlung has come, from the idea to the public page. Computed when it is
 * read and never stored: a post made from the answers decides by its date, before that the topic or the invitation.
 */
enum PieceStage: string implements TranslatableInterface
{
    case Open = 'open';
    case Requested = 'requested';
    case InProgress = 'in_progress';
    case Submitted = 'submitted';
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Published = 'published';

    public static function ofTopic(TopicState $state): self
    {
        return self::from($state->value);
    }

    public static function ofInvitation(InvitationState $state): self
    {
        return match ($state) {
            InvitationState::Open, InvitationState::Opened => self::Requested,
            InvitationState::Started => self::InProgress,
            InvitationState::Submitted => self::Submitted,
        };
    }

    /**
     * Whether the person still has to write or send something, so that the link matters.
     */
    public function waitsForAnswers(): bool
    {
        return self::Requested === $this || self::InProgress === $this;
    }

    /**
     * The pill's tone in `admin/components/_pill`.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Open => 'grey',
            self::Requested, self::Scheduled => 'blue',
            self::InProgress => 'pink',
            self::Submitted => 'amber',
            self::Draft => 'dark',
            self::Published => 'green',
        };
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('stage.'.$this->value, [], 'contributions', $locale);
    }
}
