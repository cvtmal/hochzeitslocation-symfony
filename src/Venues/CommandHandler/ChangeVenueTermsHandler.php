<?php

declare(strict_types=1);

namespace App\Venues\CommandHandler;

use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\ChangeVenueTerms;
use App\Venues\Exception\VenueRuleViolation;
use App\Venues\Repository\VenueRepository;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueKind;
use App\Venues\VenueEditing;
use App\Venues\VenueTermSet;

/**
 * Replaces the six filter groups (eight before #83 dropped suitable_for and furniture) and writes the
 * Haupt-Art and Apéro-Location; the wedding groups stay as they are. The two kind rules span `venues.main_kind` and the `kind` terms, so they are checked
 * here, before the first write (#59, S18).
 *
 * So is the free kind of #96 (`venue_translations.custom_kind`): a text stated with another Haupt-Art than
 * `special` is refused. A stored text that the command does not state is dropped when the Haupt-Art is
 * another one, because it names that kind only; with `special` it stays.
 */
final class ChangeVenueTermsHandler implements CommandHandlerInterface
{
    public const array GROUPS = [
        TermGroup::Setting,
        TermGroup::Kind,
        TermGroup::Style,
        TermGroup::Infrastructure,
        TermGroup::Technology,
        TermGroup::Surroundings,
    ];

    public const int MAX_KINDS = 3;

    public function __construct(
        private readonly VenueEditing $editing,
        private readonly VenueRepository $venues,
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
        $isSpecial = VenueKind::Special === $command->mainKind;
        if (!$isSpecial && [] !== array_filter($command->customKinds, static fn (?string $text): bool => null !== $text)) {
            throw VenueRuleViolation::customKindNeedsSpecial();
        }

        $this->terms->replace($venue, $codes, array_intersect_key($command->main, $codes));
        $venue->changeMainKind($command->mainKind);
        $venue->changeAperoLocation($command->aperoLocation);
        foreach ($this->venues->translationsByLocale($venue) as $locale => $translation) {
            if (!$isSpecial) {
                $translation->changeCustomKind(null);
            } elseif (\array_key_exists($locale, $command->customKinds)) {
                $translation->changeCustomKind($command->customKinds[$locale]);
            }
        }

        $this->editing->close($venue);
    }
}
