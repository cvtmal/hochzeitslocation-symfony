<?php

declare(strict_types=1);

namespace App\Venues\CommandHandler;

use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\ChangeVenuePartners;
use App\Venues\Exception\VenueRuleViolation;
use App\Venues\PartnerSet;
use App\Venues\ValueObject\PartnerCategory;
use App\Venues\VenueEditing;

/**
 * Replaces the Partner-Dienstleister of #70 through PartnerSet, which refuses more than its MAX, a row
 * without a name and a website without `http(s)://`; a website longer than the column's 500 characters is
 * refused here too, before the database would. An unknown category is a programming error (the form offers
 * the enum's cases only). Partners show on the detail page only, so the listings stay cached.
 */
final class ChangeVenuePartnersHandler implements CommandHandlerInterface
{
    public const int WEBSITE_MAX = 500;

    public function __construct(
        private readonly VenueEditing $editing,
        private readonly PartnerSet $partners,
    ) {
    }

    public function __invoke(ChangeVenuePartners $command): void
    {
        $venue = $this->editing->open($command->venueNumber, $command->loadedAt);

        $rows = [];
        foreach ($command->partners as $partner) {
            $category = PartnerCategory::tryFrom($partner['category']);
            if (null === $category) {
                throw new \InvalidArgumentException(\sprintf('The partner category "%s" is unknown.', $partner['category']));
            }
            if (null !== $partner['website'] && mb_strlen(trim($partner['website'])) > self::WEBSITE_MAX) {
                throw VenueRuleViolation::partnerIncomplete();
            }
            $rows[] = [
                'category' => $category,
                'name' => $partner['name'],
                'website' => $partner['website'],
            ];
        }
        $this->partners->replace($venue, $rows);

        $this->editing->close($venue, purgeListings: false);
    }
}
