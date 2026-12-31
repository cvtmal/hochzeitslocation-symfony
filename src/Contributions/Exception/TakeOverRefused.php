<?php

declare(strict_types=1);

namespace App\Contributions\Exception;

use App\Shared\Exception\DomainException;

/**
 * No draft can be made from the answers (#106, #108). `reason` is the last part of the flash key `flash.take_over.*`.
 */
final class TakeOverRefused extends DomainException
{
    private function __construct(public readonly string $reason, string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    /**
     * Also for an invitation of another kind: it has no answers that fit.
     */
    public static function notSubmitted(string $invitationId): self
    {
        return new self('not_submitted', \sprintf('The invitation "%s" has no answers of this kind that were sent.', $invitationId));
    }

    public static function alreadyTakenOver(string $invitationId): self
    {
        return new self('already_taken_over', \sprintf('The answers of the invitation "%s" already have a draft.', $invitationId));
    }

    public static function venueMissing(string $invitationId): self
    {
        return new self('venue_missing', \sprintf('The answers of the invitation "%s" name no venue of the list.', $invitationId));
    }

    /**
     * An answer that the author or the draft cannot hold, in practice a text that is too long.
     */
    public static function invalid(string $invitationId, \Throwable $previous): self
    {
        return new self('invalid', \sprintf('The answers of the invitation "%s" do not fit into a draft.', $invitationId), $previous);
    }
}
