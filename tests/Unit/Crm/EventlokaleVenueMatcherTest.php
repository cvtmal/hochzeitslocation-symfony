<?php

declare(strict_types=1);

namespace App\Tests\Unit\Crm;

use App\Crm\EventlokaleVenueMatcher;
use App\Crm\ReadModel\ListedVenue;
use App\Crm\ValueObject\EventlokaleRefusal;
use App\Crm\ValueObject\EventlokaleResult;
use App\Crm\ValueObject\EventlokaleSubject;
use App\Crm\ValueObject\SheetRegion;
use PHPUnit\Framework\TestCase;

/**
 * Each rule of the listings export's matcher on invented venues. Name keys stand in for `geo_fold_de()`.
 */
final class EventlokaleVenueMatcherTest extends TestCase
{
    public function test_a_venue_nobody_knows_is_exported(): void
    {
        $verdict = self::matcher([self::venue(1, 'gasthof stern', ['8001'])], [], [$subject = self::subject(10, 'schloss neu', '3000')])->match($subject);

        self::assertSame([EventlokaleResult::Export, '', null], [$verdict->result, $verdict->reason, $verdict->venueNumber]);
    }

    public function test_the_same_name_in_one_of_the_towns_zips_is_listed(): void
    {
        $verdict = self::matcher([self::venue(4, 'gasthof stern', ['8001', '8002'])], [], [$subject = self::subject(10, 'gasthof stern', '8002')])->match($subject);

        self::assertSame([EventlokaleResult::Listed, 'same name and ZIP', 4], [$verdict->result, $verdict->reason, $verdict->venueNumber]);
    }

    public function test_the_same_inquiry_email_is_listed(): void
    {
        $venues = [self::venue(5, 'anders', ['8001'], email: 'info@stern.example.test')];
        $verdict = self::matcher($venues, [], [$subject = self::subject(10, 'gasthof stern', '3000', email: 'info@stern.example.test')])->match($subject);

        self::assertSame([EventlokaleResult::Listed, 'same inquiry e-mail', 5], [$verdict->result, $verdict->reason, $verdict->venueNumber]);
    }

    public function test_a_host_that_occurs_once_on_both_sides_is_listed(): void
    {
        $venues = [self::venue(6, 'anders', ['8001'], website: 'https://www.stern.example.test/feiern')];
        $verdict = self::matcher($venues, [], [$subject = self::subject(10, 'gasthof stern', '3000', host: 'stern.example.test')])->match($subject);

        self::assertSame([EventlokaleResult::Listed, 'same website', 6], [$verdict->result, $verdict->reason, $verdict->venueNumber]);
    }

    public function test_a_host_shared_by_a_chain_is_doubtful(): void
    {
        $venues = [self::venue(6, 'kette eins', ['8001'], website: 'https://kette.example.test/eins')];
        $subjects = [$first = self::subject(10, 'kette zwei', '3000', host: 'kette.example.test'), self::subject(11, 'kette drei', '4000', host: 'kette.example.test')];

        $verdict = self::matcher($venues, [], $subjects)->match($first);

        self::assertSame([EventlokaleResult::Doubtful, 'website shared by several venues', 6], [$verdict->result, $verdict->reason, $verdict->venueNumber]);
    }

    public function test_a_chain_the_site_does_not_have_is_exported(): void
    {
        $subjects = [$first = self::subject(10, 'kette zwei', '3000', host: 'kette.example.test'), self::subject(11, 'kette drei', '4000', host: 'kette.example.test')];

        self::assertSame(EventlokaleResult::Export, self::matcher([], [], $subjects)->match($first)->result);
    }

    public function test_a_platform_host_proves_nothing(): void
    {
        self::assertNull(EventlokaleVenueMatcher::host('https://www.facebook.com/gasthof.stern'));
        self::assertSame('stern.example.test', EventlokaleVenueMatcher::host('www.stern.example.test/kontakt'));
    }

    public function test_the_same_name_in_another_zip_is_doubtful(): void
    {
        $verdict = self::matcher([self::venue(4, 'gasthof stern', ['8001'])], [], [$subject = self::subject(10, 'gasthof stern', '3000')])->match($subject);

        self::assertSame([EventlokaleResult::Doubtful, 'same name in another ZIP', 4], [$verdict->result, $verdict->reason, $verdict->venueNumber]);
    }

    public function test_a_venue_within_100_metres_is_doubtful_and_one_further_away_is_not(): void
    {
        $venues = [self::venue(8, 'anders', ['8001'], lat: 47.0, lng: 8.0)];
        // 0.0008° of latitude are about 89 m, 0.0010° about 111 m.
        $near = self::subject(10, 'neu eins', '8001', lat: 47.0008, lng: 8.0);
        $far = self::subject(11, 'neu zwei', '8001', lat: 47.0010, lng: 8.0);
        $matcher = self::matcher($venues, [], [$near, $far]);

        self::assertSame([EventlokaleResult::Doubtful, 'a venue within 100 m', 8], [$matcher->match($near)->result, $matcher->match($near)->reason, $matcher->match($near)->venueNumber]);
        self::assertSame(EventlokaleResult::Export, $matcher->match($far)->result);
    }

    public function test_a_refusal_matches_by_email_host_or_name(): void
    {
        $refusals = [
            new EventlokaleRefusal(12, 'hof nein', 'nein@hof.example.test', 'hof.example.test', SheetRegion::fromSheet('Bern')),
        ];
        $byEmail = self::subject(10, 'a', '3000', email: 'nein@hof.example.test');
        $byHost = self::subject(11, 'b', '3000', host: 'hof.example.test');
        $byName = self::subject(12, 'hof nein', '3000', cantons: ['be']);
        $elsewhere = self::subject(13, 'hof nein', '8001', cantons: ['zh']);
        $matcher = self::matcher([], $refusals, [$byEmail, $byHost, $byName, $elsewhere]);

        self::assertSame([EventlokaleResult::Refused, 'customer sheet row 12 (Absage): same e-mail'], [$matcher->match($byEmail)->result, $matcher->match($byEmail)->reason]);
        self::assertSame([EventlokaleResult::Refused, 'customer sheet row 12 (Absage): same website'], [$matcher->match($byHost)->result, $matcher->match($byHost)->reason]);
        self::assertSame([EventlokaleResult::Refused, 'customer sheet row 12 (Absage): same name'], [$matcher->match($byName)->result, $matcher->match($byName)->reason]);
        self::assertSame([EventlokaleResult::Doubtful, 'customer sheet row 12 (Absage): same name, another region'], [$matcher->match($elsewhere)->result, $matcher->match($elsewhere)->reason]);
    }

    public function test_listed_wins_over_refused(): void
    {
        $venues = [self::venue(5, 'anders', ['8001'], email: 'info@stern.example.test')];
        $refusals = [new EventlokaleRefusal(3, 'x', 'info@stern.example.test', null, SheetRegion::fromSheet(''))];

        self::assertSame(EventlokaleResult::Listed, self::matcher($venues, $refusals, [$subject = self::subject(10, 'gasthof stern', '3000', email: 'info@stern.example.test')])->match($subject)->result);
    }

    public function test_two_crawl_rows_for_one_place_are_both_doubtful(): void
    {
        $a = self::subject(10, 'hotel doppelt', '3000', email: 'info@doppelt.example.test', lat: 47.0, lng: 8.0);
        $b = self::subject(11, 'hotel doppelt restaurant', '3000', email: 'info@doppelt.example.test', lat: 47.0001, lng: 8.0);
        // The same e-mail a street away is another venue of the same host.
        $c = self::subject(12, 'hotel doppelt see', '3000', email: 'info@doppelt.example.test', lat: 47.01, lng: 8.0);
        // Next door without a shared e-mail or host: a neighbour.
        $d = self::subject(13, 'nachbar', '3000', email: 'info@nachbar.example.test', lat: 47.0001, lng: 8.0);
        $matcher = self::matcher([], [], [$a, $b, $c, $d]);

        self::assertSame([EventlokaleResult::Doubtful, 'crawl row 11 is the same place'], [$matcher->match($a)->result, $matcher->match($a)->reason]);
        self::assertSame([EventlokaleResult::Doubtful, 'crawl row 10 is the same place'], [$matcher->match($b)->result, $matcher->match($b)->reason]);
        self::assertSame(EventlokaleResult::Export, $matcher->match($c)->result);
        self::assertSame(EventlokaleResult::Export, $matcher->match($d)->result);
    }

    public function test_the_batchs_own_venues_never_count_as_listed(): void
    {
        $venues = [self::venue(900, 'gasthof stern', ['3000'], email: 'info@stern.example.test', contentKey: 'gasthof-stern-el10')];

        self::assertSame(EventlokaleResult::Export, self::matcher($venues, [], [$subject = self::subject(10, 'gasthof stern', '3000', email: 'info@stern.example.test')])->match($subject)->result);
    }

    /**
     * @param list<ListedVenue>        $venues
     * @param list<EventlokaleRefusal> $refusals
     * @param list<EventlokaleSubject> $subjects
     */
    private static function matcher(array $venues, array $refusals, array $subjects): EventlokaleVenueMatcher
    {
        return new EventlokaleVenueMatcher($venues, $refusals, $subjects);
    }

    /**
     * @param list<string> $zips
     */
    private static function venue(int $number, string $nameKey, array $zips, ?string $email = null, ?string $website = null, ?float $lat = null, ?float $lng = null, ?string $contentKey = 'gasthof-1a2b3c4d'): ListedVenue
    {
        return new ListedVenue($number, $nameKey, $zips, $email, $website, $lat, $lng, $contentKey);
    }

    /**
     * @param list<string> $cantons
     */
    private static function subject(int $id, string $nameKey, ?string $zip, ?string $email = null, ?string $host = null, ?float $lat = null, ?float $lng = null, array $cantons = []): EventlokaleSubject
    {
        return new EventlokaleSubject($id, $nameKey, $zip, $email, $host, $lat, $lng, $cantons);
    }
}
