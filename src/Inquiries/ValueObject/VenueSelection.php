<?php

declare(strict_types=1);

namespace App\Inquiries\ValueObject;

/**
 * The venue numbers of a batch inquiry, parsed from the `nr[]` query parameter of `/anfrage`
 * (#74): first-seen order, no duplicates, anything that is not a public venue number dropped
 * and remembered as invalid.
 */
final readonly class VenueSelection
{
    public const int MAX = 10;

    /** `venues.number` is an INTEGER: a larger number is no venue, and Postgres would refuse it as a parameter. */
    private const int MAX_NUMBER = 2147483647;

    /**
     * @param list<int> $numbers
     */
    private function __construct(
        private array $numbers,
        private bool $invalid,
    ) {
    }

    /**
     * Takes what `$request->query->all('nr')` returns; anything other than an array counts as
     * an empty selection, invalid unless it is null or empty.
     */
    public static function fromRaw(mixed $raw): self
    {
        if (!\is_array($raw)) {
            return new self([], null !== $raw && '' !== $raw);
        }

        $numbers = [];
        $invalid = false;
        foreach ($raw as $value) {
            if (!\is_int($value) && !\is_string($value)) {
                $invalid = true;
                continue;
            }
            $value = (string) $value;
            if (1 !== preg_match('/^[1-9]\d{0,9}$/', $value)) {
                $invalid = true;
                continue;
            }
            $number = (int) $value;
            if ($number > self::MAX_NUMBER) {
                $invalid = true;
                continue;
            }
            if (!\in_array($number, $numbers, true)) {
                $numbers[] = $number;
            }
        }

        return new self($numbers, $invalid);
    }

    /**
     * @return list<int>
     */
    public function numbers(): array
    {
        return $this->numbers;
    }

    public function hasInvalid(): bool
    {
        return $this->invalid;
    }

    public function isEmpty(): bool
    {
        return [] === $this->numbers;
    }

    public function isOverLimit(): bool
    {
        return \count($this->numbers) > self::MAX;
    }
}
