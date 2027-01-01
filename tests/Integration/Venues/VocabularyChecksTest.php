<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Admin\ValueObject\AdminRole;
use App\Admin\ValueObject\AuditActorType;
use App\Billing\ValueObject\InvoiceStatus;
use App\Contributions\ValueObject\FileKind;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\InvitationState;
use App\Contributions\ValueObject\Profession;
use App\Contributions\ValueObject\TopicState;
use App\Geo\ValueObject\RegionType;
use App\Geo\ValueObject\TransportKind;
use App\Portal\ValueObject\EntryScreen;
use App\Portal\ValueObject\PartnerCategory;
use App\Portal\ValueObject\PartnerLinkState;
use App\Portal\ValueObject\PartnerStatus;
use App\Portal\ValueObject\PortalVenueAccessStatus;
use App\Portal\ValueObject\SubmissionStatus;
use App\Shared\ValueObject\LandingPageType;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\ContactSalutation;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PartnerCategory as VenuePartnerCategory;
use App\Venues\ValueObject\PartyAllowed;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\PriceUnit;
use App\Venues\ValueObject\RatingHighlight;
use App\Venues\ValueObject\ReviewerRole;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenueRegionSource;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Every enum stored in a CHECK-constrained column has exactly the values of its CHECK's
 * IN list, in the same order, so neither can change without the other.
 */
final class VocabularyChecksTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string, class-string<\BackedEnum>}>
     */
    public static function checks(): iterable
    {
        yield 'package' => ['chk_venues_package', Package::class];
        yield 'award' => ['chk_venues_award', Award::class];
        yield 'status' => ['chk_venues_status', VenueStatus::class];
        yield 'catering' => ['chk_venues_catering', Catering::class];
        yield 'reviewer role' => ['chk_venue_reviews_role', ReviewerRole::class];
        yield 'rating highlight' => ['chk_venue_rating_highlights_code', RatingHighlight::class];
        yield 'term group' => ['chk_taxonomy_terms_term_group', TermGroup::class];
        yield 'price level' => ['chk_venues_price_level', PriceLevel::class];
        yield 'party' => ['chk_venues_party', PartyAllowed::class];
        yield 'contact salutation' => ['chk_venues_contact_salutation', ContactSalutation::class];
        yield 'main kind' => ['chk_venues_main_kind', VenueKind::class];
        yield 'wedding package price unit' => ['chk_venue_wedding_packages_price_unit', PriceUnit::class];
        yield 'venue partner category' => ['chk_venue_partners_category', VenuePartnerCategory::class];
        yield 'admin role' => ['chk_admin_users_role', AdminRole::class];
        yield 'audit actor type' => ['chk_admin_audit_log_actor_type', AuditActorType::class];
        yield 'portal venue access status' => ['chk_portal_venue_access_status', PortalVenueAccessStatus::class];
        yield 'portal submission status' => ['chk_portal_submissions_status', SubmissionStatus::class];
        yield 'portal submission screen' => ['chk_portal_submissions_current_screen', EntryScreen::class];
        yield 'portal entry draft screen' => ['chk_portal_entry_drafts_current_screen', EntryScreen::class];
        yield 'region type' => ['chk_regions_type', RegionType::class];
        yield 'venue region source' => ['chk_venue_regions_source', VenueRegionSource::class];
        yield 'landing page type' => ['chk_landing_pages_type', LandingPageType::class];
        yield 'partner category' => ['chk_partner_submissions_category', PartnerCategory::class];
        yield 'partner venue kind' => ['chk_partner_submissions_venue_kind', VenueKind::class];
        yield 'partner status' => ['chk_partner_submissions_status', PartnerStatus::class];
        yield 'partner link state' => ['chk_partner_submissions_link_state', PartnerLinkState::class];
        yield 'transport kind' => ['chk_transport_points_kind', TransportKind::class];
        yield 'invitation kind' => ['chk_contribution_invitations_kind', InvitationKind::class];
        yield 'invitation state' => ['chk_contribution_invitations_state', InvitationState::class];
        yield 'contribution file kind' => ['chk_contribution_files_kind', FileKind::class];
        yield 'topic state' => ['chk_contribution_topics_state', TopicState::class];
        yield 'invoice status' => ['chk_billing_invoices_state', InvoiceStatus::class];
        yield 'invitation profession' => ['chk_contribution_invitations_profession', Profession::class];
    }

    /**
     * @param class-string<\BackedEnum> $enum
     */
    #[DataProvider('checks')]
    public function test_check_lists_the_enum_values(string $constraint, string $enum): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        $definition = $connection->fetchOne('SELECT pg_get_constraintdef(oid) FROM pg_constraint WHERE conname = ?', [$constraint]);
        self::assertIsString($definition, $constraint);
        preg_match_all("/'([^']*)'::/", $definition, $matches);

        self::assertSame(array_map(static fn (\BackedEnum $case): string => (string) $case->value, $enum::cases()), $matches[1]);
    }
}
