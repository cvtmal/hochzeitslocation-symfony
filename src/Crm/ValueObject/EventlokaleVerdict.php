<?php

declare(strict_types=1);

namespace App\Crm\ValueObject;

/**
 * The result for one crawled venue with its reason and, where a venue of the site caused it, that venue's
 * number. The reason names rules and numbers only, never a contact value.
 */
final readonly class EventlokaleVerdict
{
    private function __construct(
        public EventlokaleResult $result,
        public string $reason,
        public ?int $venueNumber,
    ) {
    }

    public static function export(): self
    {
        return new self(EventlokaleResult::Export, '', null);
    }

    public static function released(string $doubt): self
    {
        return new self(EventlokaleResult::Export, 'released by include; was doubtful: '.$doubt, null);
    }

    public static function listed(string $reason, int $venueNumber): self
    {
        return new self(EventlokaleResult::Listed, $reason, $venueNumber);
    }

    public static function refused(string $reason): self
    {
        return new self(EventlokaleResult::Refused, $reason, null);
    }

    public static function doubtful(string $reason, ?int $venueNumber = null): self
    {
        return new self(EventlokaleResult::Doubtful, $reason, $venueNumber);
    }

    public static function unusable(string $reason): self
    {
        return new self(EventlokaleResult::Unusable, $reason, null);
    }

    public function is(EventlokaleResult $result): bool
    {
        return $result === $this->result;
    }
}
