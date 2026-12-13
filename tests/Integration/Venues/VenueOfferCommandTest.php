<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Factory\VenueFactory;
use App\Factory\VenueTranslationFactory;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\Command\ChangeVenueOffer;
use App\Venues\Entity\Venue;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * ChangeVenueOffer of #79 through command.bus against app_test in a rolled-back transaction: the
 * period and the text stored and cleared, either end open, the text on existing translations only,
 * and a reversed period refused with nothing changed.
 */
final class VenueOfferCommandTest extends KernelTestCase
{
    use DispatchesVenueCommands;
    use Factories;
    use ImportsTownDataset;
    use RollsBackDatabase;

    private const string TEXT = '10 % Rabatt auf die Saalmiete für Hochzeiten im Mai.';

    public function test_the_offer_is_stored_and_cleared_without_a_listings_purge(): void
    {
        $venue = $this->venueWithTranslation();
        $this->ageVenue($venue);
        $token = $this->token($venue);

        $this->dispatch(new ChangeVenueOffer($venue->number(), $token, ['offerFrom', 'offerUntil', 'offerText'], '2027-05-01', '2027-05-31', ['de' => self::TEXT]));

        $saved = $this->reload($venue);
        self::assertSame('2027-05-01', $saved->offerFrom()?->format('Y-m-d'));
        self::assertSame('2027-05-31', $saved->offerUntil()?->format('Y-m-d'));
        self::assertSame(self::TEXT, $this->offerText($venue));
        self::assertNotNull($saved->cmsEditedAt());
        self::assertNotSame($token, $this->token($venue));
        self::assertSame([$venue->number()], $this->purger()->venues);
        self::assertSame(0, $this->purger()->listings);
        self::assertEquals(
            [['command' => ChangeVenueOffer::class, 'changes' => ['changed' => ['offerFrom', 'offerUntil', 'offerText']]]],
            $this->auditRows($venue->number()),
        );

        $this->dispatch(new ChangeVenueOffer($venue->number(), $this->token($venue), ['offerFrom', 'offerUntil', 'offerText'], null, null, ['de' => null]));

        $cleared = $this->reload($venue);
        self::assertNull($cleared->offerFrom());
        self::assertNull($cleared->offerUntil());
        self::assertNull($this->offerText($venue));
    }

    public function test_either_end_may_stay_open_and_one_day_is_a_period(): void
    {
        $venue = $this->venueWithTranslation();

        $this->dispatch(new ChangeVenueOffer($venue->number(), $this->token($venue), ['offerUntil'], null, '2027-06-30', []));
        self::assertSame([null, '2027-06-30'], $this->period($venue));

        $this->dispatch(new ChangeVenueOffer($venue->number(), $this->token($venue), ['offerFrom', 'offerUntil'], '2027-07-01', null, []));
        self::assertSame(['2027-07-01', null], $this->period($venue));

        $this->dispatch(new ChangeVenueOffer($venue->number(), $this->token($venue), ['offerUntil'], '2027-07-01', '2027-07-01', []));
        self::assertSame(['2027-07-01', '2027-07-01'], $this->period($venue));
    }

    public function test_a_reversed_period_is_refused_and_nothing_changes(): void
    {
        $venue = $this->venueWithTranslation();
        $token = $this->token($venue);

        $violation = $this->violation(new ChangeVenueOffer($venue->number(), $token, ['offerFrom', 'offerUntil', 'offerText'], '2027-06-01', '2027-05-31', ['de' => self::TEXT]));

        self::assertSame('venue.error.offer_period', $violation->translationKey());
        self::assertSame('offerUntil', $violation->field);
        $saved = $this->reload($venue);
        self::assertNull($saved->offerFrom());
        self::assertNull($saved->offerUntil());
        self::assertNull($this->offerText($venue));
        self::assertSame($token, $this->token($venue));
        self::assertSame([], $this->auditRows($venue->number()));
    }

    public function test_a_missing_translation_row_is_not_created(): void
    {
        $venue = VenueFactory::createOne();

        $this->dispatch(new ChangeVenueOffer($venue->number(), $this->token($venue), ['offerText'], null, null, ['de' => self::TEXT]));

        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM venue_translations WHERE venue_id = ?', [$venue->id()]));
    }

    private function venueWithTranslation(): Venue
    {
        $venue = VenueFactory::createOne();
        VenueTranslationFactory::createOne(['venue' => $venue, 'slug' => 'angebot-'.$venue->number(), 'summary' => 'Ein Ort für die Hochzeit.']);

        return $venue;
    }

    /**
     * @return array{?string, ?string}
     */
    private function period(Venue $venue): array
    {
        $saved = $this->reload($venue);

        return [$saved->offerFrom()?->format('Y-m-d'), $saved->offerUntil()?->format('Y-m-d')];
    }

    private function offerText(Venue $venue): ?string
    {
        $text = $this->connection->fetchOne("SELECT offer_text FROM venue_translations WHERE venue_id = ? AND locale = 'de'", [$venue->id()]);

        return false === $text || null === $text ? null : (string) $text;
    }
}
