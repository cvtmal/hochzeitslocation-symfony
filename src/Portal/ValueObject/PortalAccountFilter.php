<?php

declare(strict_types=1);

namespace App\Portal\ValueObject;

use Symfony\Component\HttpFoundation\InputBag;

/**
 * What the staff list of accounts is narrowed to. An unknown state or source counts as none, so an old link still
 * shows the list.
 */
final readonly class PortalAccountFilter
{
    /** «Ohne Quelle» in `source`; `SignupSource` allows no underscore, so no link can carry it. */
    public const string WITHOUT_SOURCE = '_';

    public function __construct(
        public ?string $q = null,
        public ?PortalAccountState $state = null,
        public ?string $source = null,
    ) {
    }

    /**
     * @param InputBag<string> $query
     * @param list<string>     $sources the sources that occur
     */
    public static function fromQuery(?string $q, InputBag $query, array $sources): self
    {
        $values = $query->all();
        $state = $values['state'] ?? null;
        $source = $values['source'] ?? null;
        $q = trim($q ?? '');

        return new self(
            '' === $q ? null : $q,
            \is_string($state) ? PortalAccountState::tryFrom($state) : null,
            \in_array($source, [self::WITHOUT_SOURCE, ...$sources], true) ? $source : null,
        );
    }

    public function isEmpty(): bool
    {
        return null === $this->q && null === $this->state && null === $this->source;
    }
}
