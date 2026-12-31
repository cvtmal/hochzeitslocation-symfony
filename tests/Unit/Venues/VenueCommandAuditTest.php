<?php

declare(strict_types=1);

namespace App\Tests\Unit\Venues;

use App\Shared\Messenger\AuditableCommand;
use App\Venues\Command\AddRoom;
use App\Venues\Command\AddVenueDocument;
use App\Venues\Command\AddVenuePhoto;
use App\Venues\Command\AssignVenueGooglePlace;
use App\Venues\Command\ChangeRoom;
use App\Venues\Command\ChangeVenueBasics;
use App\Venues\Command\ChangeVenueBilling;
use App\Venues\Command\ChangeVenueCapacity;
use App\Venues\Command\ChangeVenueContact;
use App\Venues\Command\ChangeVenueFaqEntries;
use App\Venues\Command\ChangeVenueGooglePlace;
use App\Venues\Command\ChangeVenueOffer;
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
use App\Venues\Command\DeleteVenue;
use App\Venues\Command\DescribeVenuePhoto;
use App\Venues\Command\GrantVenuePackage;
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
use App\Venues\Command\RevokeGrantedPackage;
use App\Venues\Command\UnpublishVenue;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\ContactSalutation;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PartyAllowed;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\VenueKind;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every auditable venue command of #24, #25, #28 and #70 (D9, D11, S12): the subject is the venue's number,
 * and the summary stored in the append-only audit log holds field names and short
 * vocabulary values only, never free text, contact data or a coordinate.
 */
final class VenueCommandAuditTest extends TestCase
{
    private const int NUMBER = 4711;

    /** Values that must never reach a summary. */
    private const array SECRETS = [
        'GEHEIMTEXT',
        'geheim@beispiel.ch',
        '+41449998877',
        'https://geheim.example',
        'Geheime Person',
        '47.123456',
        '8.654321',
        'Seestrasse 99',
        'Geheimregion',
        'ChIJGEHEIM12345',
    ];

    /**
     * @return iterable<string, array{AuditableCommand}>
     */
    public static function commands(): iterable
    {
        $text = 'GEHEIMTEXT';
        $changed = ['name', 'summary'];

        yield 'basics' => [new ChangeVenueBasics(self::NUMBER, '1', $changed, 'Schloss Muster', 'schloss-muster', 10, 40, 80, 100)];
        yield 'capacity' => [new ChangeVenueCapacity(self::NUMBER, '1', $changed, 10, 40, 80, 180)];
        yield 'texts' => [new ChangeVenueTexts(self::NUMBER, '1', $changed, ['de' => ['summary' => $text, 'description' => $text, 'metaDescription' => $text, 'parkingText' => $text]])];
        yield 'relocate' => [new RelocateVenue(self::NUMBER, '1', $changed, '8706 Meilen', 'zh', 'Seestrasse 99', 47.123456, 8.654321, '1.5', $text, '2.5', $text, '30.0', $text, ['de' => 'Geheimregion'], true, true)];
        yield 'terms' => [new ChangeVenueTerms(self::NUMBER, '1', $changed, ['kind' => ['castle']], ['setting' => 'lake'], VenueKind::Special, true, ['de' => $text])];
        yield 'wedding facts' => [new ChangeVenueWeddingFacts(self::NUMBER, '1', $changed, 120, PartyAllowed::Yes, true, '23:00', ['de' => ['ambience' => $text, 'partyNote' => $text, 'languagesOther' => $text]], ['ceremony' => ['chapel'], 'rules' => ['candles']], true, '1.5', Catering::OwnOnly, 1_500, 12, 40, true)];
        yield 'prices' => [new ChangeVenuePrices(self::NUMBER, '1', ['roomRentFrom', 'menuFrom'], 150_000, 300_000, 15_000, 1_000_000, PriceLevel::Medium, 50_000)];
        yield 'billing' => [new ChangeVenueBilling(self::NUMBER, '1', ['legalName', 'billingAddress'], 'Geheime Person', $text)];
        yield 'team note' => [new ChangeVenueTeamNote(self::NUMBER, '1', ['teamNote'], $text)];
        yield 'offer' => [new ChangeVenueOffer(self::NUMBER, '1', ['offerFrom', 'offerText'], '2027-05-01', '2027-09-30', ['de' => $text])];
        yield 'story' => [new ChangeVenueStory(self::NUMBER, '1', ['videoUrl', 'answerUnique'], 'https://geheim.example/video', ['de' => ['answerUnique' => $text, 'answerPhotoSpot' => $text, 'answerTip' => $text]])];
        yield 'wedding packages' => [new ChangeVenueWeddingPackages(self::NUMBER, '1', ['packages'], [['title' => $text, 'priceRappen' => 12_000, 'priceUnit' => 'per_guest', 'content' => $text, 'minGuests' => 40]])];
        yield 'partners' => [new ChangeVenuePartners(self::NUMBER, '1', ['partners'], [['category' => 'photography', 'name' => 'Geheime Person', 'website' => 'https://geheim.example']])];
        yield 'faq entries' => [new ChangeVenueFaqEntries(self::NUMBER, '1', ['rows'], [['question' => $text, 'answer' => $text]])];
        yield 'contact' => [new ChangeVenueContact(self::NUMBER, '1', $changed, '+41449998877', 'geheim@beispiel.ch', 'https://geheim.example', 'Geheime Person', 'https://geheim.example/insta', ContactSalutation::Ms)];
        yield 'google_place' => [new ChangeVenueGooglePlace(self::NUMBER, '1', ['placeId', 'ratingHidden'], 'ChIJGEHEIM12345', true)];
        yield 'regions' => [new ChangeVenueRegions(self::NUMBER, '1', $changed, ['0199a1b2-0000-7000-8000-000000000001'], null, false)];
        yield 'google_place_assign' => [new AssignVenueGooglePlace(self::NUMBER, 'ChIJGEHEIM12345')];
        yield 'created' => [new RecordVenueCreated(self::NUMBER, 'Schloss Muster')];
        yield 'package' => [new ChangeVenuePackage(self::NUMBER, Package::Premium, Award::Empfehlung)];
        yield 'grant package' => [new GrantVenuePackage(self::NUMBER, Package::Premium)];
        yield 'revoke granted package' => [new RevokeGrantedPackage(self::NUMBER)];
        yield 'publish' => [new PublishVenue(self::NUMBER)];
        yield 'unpublish' => [new UnpublishVenue(self::NUMBER)];
        yield 'delete' => [new DeleteVenue(self::NUMBER, 'Schloss Muster', 'schloss-muster')];
        yield 'add photo' => [new AddVenuePhoto(self::NUMBER, null, '/tmp/php/GEHEIMTEXT.jpg', 'jpg')];
        yield 'replace hosts photo' => [new ReplaceVenueHostsPhoto(self::NUMBER, '/tmp/php/GEHEIMTEXT.jpg', 'jpg')];
        yield 'remove hosts photo' => [new RemoveVenueHostsPhoto(self::NUMBER)];
        yield 'reorder photos' => [new ReorderVenuePhotos(self::NUMBER, null, ['0199a1b2-0000-7000-8000-000000000001'])];
        yield 'describe photo' => [new DescribeVenuePhoto(self::NUMBER, '0199a1b2-0000-7000-8000-000000000001', '1', ['de' => $text])];
        yield 'move photo' => [new MoveVenuePhotoToRoom(self::NUMBER, '0199a1b2-0000-7000-8000-000000000001', null)];
        yield 'remove photo' => [new RemoveVenuePhoto(self::NUMBER, '0199a1b2-0000-7000-8000-000000000001')];
        yield 'add room' => [new AddRoom(self::NUMBER, ['de' => $text], ['de' => $text], 120, true, ['banquet' => ['min' => 10, 'max' => 80]])];
        yield 'change room' => [new ChangeRoom(self::NUMBER, '0199a1b2-0000-7000-8000-000000000001', '1', ['de' => $text], ['de' => $text], 120, false, [])];
        yield 'reorder rooms' => [new ReorderRooms(self::NUMBER, ['0199a1b2-0000-7000-8000-000000000001'])];
        yield 'remove room' => [new RemoveRoom(self::NUMBER, '0199a1b2-0000-7000-8000-000000000001')];
        yield 'add document' => [new AddVenueDocument(self::NUMBER, '/tmp/php/GEHEIMTEXT.pdf', ['de' => $text])];
        yield 'retitle document' => [new RetitleVenueDocument(self::NUMBER, '0199a1b2-0000-7000-8000-000000000001', '1', ['de' => $text])];
        yield 'reorder documents' => [new ReorderVenueDocuments(self::NUMBER, ['0199a1b2-0000-7000-8000-000000000001'])];
        yield 'remove document' => [new RemoveVenueDocument(self::NUMBER, '0199a1b2-0000-7000-8000-000000000001')];
    }

    #[DataProvider('commands')]
    public function test_the_subject_is_the_venue_number(AuditableCommand $command): void
    {
        self::assertSame('venue', $command->auditSubject()->type);
        self::assertSame((string) self::NUMBER, $command->auditSubject()->id);
    }

    #[DataProvider('commands')]
    public function test_the_summary_holds_no_free_text_contact_data_or_coordinate(AuditableCommand $command): void
    {
        $summary = json_encode($command->auditSummary(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);

        foreach (self::SECRETS as $secret) {
            self::assertStringNotContainsString($secret, $summary);
        }
    }

    /**
     * The command writes all three values, so it names them, and their vocabulary values say what the venue has now.
     * Gratis is never granted, so the summary says so too.
     */
    public function test_the_package_command_names_the_package_the_award_and_the_grant(): void
    {
        self::assertSame(
            ['changed' => ['package', 'award', 'granted'], 'package' => 'premium', 'award' => 'empfehlung', 'granted' => false],
            new ChangeVenuePackage(self::NUMBER, Package::Premium, Award::Empfehlung)->auditSummary(),
        );
        self::assertSame(
            ['changed' => ['package', 'award', 'granted'], 'package' => 'standard', 'award' => null, 'granted' => true],
            new ChangeVenuePackage(self::NUMBER, Package::Standard, null, granted: true)->auditSummary(),
        );
        self::assertSame(
            ['changed' => ['package', 'award', 'granted'], 'package' => 'free', 'award' => null, 'granted' => false],
            new ChangeVenuePackage(self::NUMBER, Package::Free, null, granted: true)->auditSummary(),
        );
    }

    public function test_grant_and_revoke_name_the_package_the_venue_has_afterwards(): void
    {
        self::assertSame(
            ['changed' => ['package', 'granted'], 'package' => 'premium', 'granted' => true],
            new GrantVenuePackage(self::NUMBER, Package::Premium)->auditSummary(),
        );
        self::assertSame(
            ['changed' => ['package', 'granted'], 'package' => 'free', 'granted' => false],
            new RevokeGrantedPackage(self::NUMBER)->auditSummary(),
        );
    }

    public function test_a_form_command_lists_its_changed_fields(): void
    {
        self::assertSame(['changed' => ['phone']], new ChangeVenueContact(self::NUMBER, '1', ['phone'], '+41449998877', null, null, null, null, null)->auditSummary());
    }
}
