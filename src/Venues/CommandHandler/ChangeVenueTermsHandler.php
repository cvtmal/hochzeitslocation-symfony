<?php

declare(strict_types=1);

namespace App\Venues\CommandHandler;

use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\ChangeVenueTerms;
use App\Venues\Exception\VenueRuleViolation;
use App\Venues\ValueObject\TermGroup;
use App\Venues\VenueEditing;
use App\Venues\VenueTermSet;

/**
 * Replaces the eight filter groups and writes the Haupt-Art and Apéro-Location; the six wedding groups
 * stay as they are. The two kind rules span `venues.main_kind` and the `kind` terms, so they are checked
 * here, before the first write (#59, S18).
 */
final class ChangeVenueTermsHandler implements CommandHandlerInterface
{
    public const array GROUPS = [
        TermGroup::Setting,
        TermGroup::Kind,
        TermGroup::Style,
        TermGroup::SuitableFor,
        TermGroup::Infrastructure,
        TermGroup::Furniture,
        TermGroup::Technology,
        TermGroup::Surroundings,
    ];

    public const int MAX_KINDS = 3;

    public function __construct(
        private readonly VenueEditing $editing,
        private readonly VenueTermSet $terms,
    ) {
    }

    public function __invoke(ChangeVenueTerms $command): void
    {
        $venue = $this->editing->open($command->venueNumber, $command->loadedAt);

        $codes = [];
        foreach (self::GROUPS as $group) {
            $codes[$group->value] = $command->terms[$group->value] ?? [];
        }

        $kinds = array_unique($codes[TermGroup::Kind->value]);
        if (\count($kinds) > self::MAX_KINDS) {
            throw VenueRuleViolation::tooManyKinds();
        }
        if (null !== $command->mainKind && \in_array($command->mainKind->value, $kinds, true)) {
            throw VenueRuleViolation::mainKindAmongKinds();
        }
        if (null === $command->mainKind && $venue->isPublished()) {
            throw VenueRuleViolation::mainKindRequired();
        }

        $this->terms->replace($venue, $codes, array_intersect_key($command->main, $codes));
        $venue->changeMainKind($command->mainKind);
        $venue->changeAperoLocation($command->aperoLocation);

        $this->editing->close($venue);
    }
}
