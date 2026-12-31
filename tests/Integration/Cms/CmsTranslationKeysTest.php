<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Admin\ValueObject\AuditActorType;
use App\Cms\Command\DeleteExpertReport;
use App\Cms\Command\DeleteGuide;
use App\Cms\Command\SaveAuthor;
use App\Cms\Command\SaveExpertReport;
use App\Cms\Command\SaveGuide;
use App\Cms\Command\UploadArticleImage;
use App\Cms\ReadModel\VenueEdit;
use App\Cms\ReadModel\VenueListRow;
use App\Cms\ValueObject\GuideStatus;
use App\Cms\ValueObject\TriState;
use App\Cms\ValueObject\VenueCard;
use App\Geo\Exception\InvalidRegion;
use App\Geo\ValueObject\RegionType;
use App\Shared\Translation\EnabledLocale;
use App\Shared\ValueObject\LandingPageType;
use App\Venues\Command\AddRoom;
use App\Venues\Command\AddVenueDocument;
use App\Venues\Command\AddVenuePhoto;
use App\Venues\Command\AssignVenueGooglePlace;
use App\Venues\Command\ChangeRoom;
use App\Venues\Command\ChangeVenueBasics;
use App\Venues\Command\ChangeVenueCapacity;
use App\Venues\Command\ChangeVenueContact;
use App\Venues\Command\ChangeVenueGooglePlace;
use App\Venues\Command\ChangeVenuePackage;
use App\Venues\Command\ChangeVenuePartners;
use App\Venues\Command\ChangeVenuePrices;
use App\Venues\Command\ChangeVenueRegions;
use App\Venues\Command\ChangeVenueStory;
use App\Venues\Command\ChangeVenueTeamNote;
use App\Venues\Command\ChangeVenueTerms;
use App\Venues\Command\ChangeVenueTexts;
use App\Venues\Command\ChangeVenueWeddingFacts;
use App\Venues\Command\ChangeVenueWeddingPackages;
use App\Venues\Command\DescribeVenuePhoto;
use App\Venues\Command\MoveVenuePhotoToRoom;
use App\Venues\Command\PublishVenue;
use App\Venues\Command\RecordVenueCreated;
use App\Venues\Command\RelocateVenue;
use App\Venues\Command\RemoveRoom;
use App\Venues\Command\RemoveVenueDocument;
use App\Venues\Command\RemoveVenueHostsPhoto;
use App\Venues\Command\RemoveVenuePhoto;
use App\Venues\Command\ReorderRooms;
use App\Venues\Command\ReorderVenueDocuments;
use App\Venues\Command\ReorderVenuePhotos;
use App\Venues\Command\ReplaceVenueHostsPhoto;
use App\Venues\Command\RetitleVenueDocument;
use App\Venues\Command\UnpublishVenue;
use App\Venues\Exception\VenueRuleViolation;
use App\Venues\ValueObject\VenueRegionSource;
use App\Venues\ValueObject\VenueStatus;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\TranslatorBagInterface;

/**
 * Keys of the `cms` catalogue that are built at runtime, invisible to `debug:translation`.
 */
final class CmsTranslationKeysTest extends KernelTestCase
{
    public function test_runtime_keys_exist_in_the_catalogue(): void
    {
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(TranslatorBagInterface::class, $translator);
        $catalogue = $translator->getCatalogue('de');
        $locales = self::getContainer()->get(EnabledLocale::class);
        self::assertInstanceOf(EnabledLocale::class, $locales);

        $keys = [
            'create.flash', 'delete.flash', 'editor.saved', 'editor.unchanged', 'error.stale', 'history.command.fallback',
            'publish.error.missing', 'publish.flash.published', 'publish.flash.unpublished',
            'publish.flash.already_published', 'publish.flash.already_unpublished', 'list.status.incomplete',
            'editor.card.capacity', 'editor.card.team_note',
        ];
        foreach (VenueRuleViolation::all() as $violation) {
            $keys[] = $violation->translationKey();
        }
        foreach (VenueCard::cases() as $card) {
            $keys[] = 'editor.card.'.$card->value;
        }
        foreach ($locales->all() as $locale) {
            $keys[] = 'editor.locale.'.$locale;
        }
        foreach ([VenueEdit::MISSING_SUMMARY, VenueEdit::MISSING_MAIN_KIND, VenueEdit::MISSING_PHOTO] as $code) {
            $keys[] = 'editor.checklist.item.'.$code;
        }
        foreach ([VenueListRow::MISSING_PHOTO, VenueListRow::MISSING_INQUIRY_EMAIL, VenueListRow::MISSING_SUMMARY, VenueListRow::MISSING_MAIN_KIND] as $code) {
            $keys[] = 'dashboard.incomplete.missing.'.$code;
        }
        foreach (VenueStatus::cases() as $status) {
            $keys[] = 'list.status.'.$status->value;
        }
        foreach (AuditActorType::cases() as $actor) {
            $keys[] = 'history.actor.'.$actor->value;
        }
        foreach (TriState::cases() as $state) {
            $keys[] = 'tri_state.'.$state->value;
        }
        foreach (GuideStatus::cases() as $status) {
            $keys[] = 'guides.status.'.$status->value;
        }
        foreach (VenueRegionSource::cases() as $case) {
            $keys[] = 'regions.source.'.$case->value;
        }
        foreach (RegionType::cases() as $case) {
            $keys[] = 'regions.type.'.$case->value;
        }
        foreach (LandingPageType::cases() as $case) {
            $keys[] = 'landing.type.'.$case->value;
        }
        foreach (['marked', 'few_venues'] as $reason) {
            $keys[] = 'landing.indexing.reason.'.$reason;
        }
        foreach ([InvalidRegion::SLUG_FORMAT, InvalidRegion::NAME, InvalidRegion::MAIN_KEYWORD, InvalidRegion::UNKNOWN, InvalidRegion::HUB_WITH_PARENT, InvalidRegion::UNKNOWN_PARENT, InvalidRegion::PARENT_LOOP] as $problem) {
            $keys[] = 'region.editor.error.'.$problem;
        }
        $commands = [
            RecordVenueCreated::class, ChangeVenueBasics::class, ChangeVenueTexts::class, RelocateVenue::class,
            ChangeVenueTerms::class, ChangeVenueWeddingFacts::class, ChangeVenueContact::class, ChangeVenueCapacity::class,
            ChangeVenuePackage::class, PublishVenue::class, UnpublishVenue::class,
            AddVenuePhoto::class, ReorderVenuePhotos::class, DescribeVenuePhoto::class, MoveVenuePhotoToRoom::class, RemoveVenuePhoto::class,
            AddRoom::class, ChangeRoom::class, ReorderRooms::class, RemoveRoom::class,
            AddVenueDocument::class, RetitleVenueDocument::class, ReorderVenueDocuments::class, RemoveVenueDocument::class,
            ChangeVenueGooglePlace::class, AssignVenueGooglePlace::class, ChangeVenueRegions::class,
            ChangeVenuePrices::class, ChangeVenueWeddingPackages::class, ChangeVenueStory::class, ChangeVenuePartners::class,
            ChangeVenueTeamNote::class, ReplaceVenueHostsPhoto::class, RemoveVenueHostsPhoto::class,
            SaveGuide::class, DeleteGuide::class, SaveAuthor::class, UploadArticleImage::class,
            SaveExpertReport::class, DeleteExpertReport::class,
        ];
        foreach ($commands as $command) {
            $keys[] = 'history.command.'.substr($command, strrpos($command, '\\') + 1);
        }
        // Retired in #53, #65 (ChangeVenueTier) and #83 (AnswerVenueFaq): the commands are gone, but old audit rows still name them in the Verlauf.
        foreach (['RateVenue', 'AddVenueReview', 'ChangeVenueReview', 'RemoveVenueReview', 'ChangeVenueTier', 'AnswerVenueFaq'] as $retired) {
            $keys[] = 'history.command.'.$retired;
        }

        foreach ($keys as $key) {
            self::assertTrue($catalogue->defines($key, 'cms+intl-icu') || $catalogue->defines($key, 'cms'), $key);
        }
    }
}
