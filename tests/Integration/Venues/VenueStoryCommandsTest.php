<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Factory\VenueFactory;
use App\Factory\VenueTranslationFactory;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\Command\ChangeVenueStory;
use App\Venues\Entity\Venue;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * ChangeVenueStory of #70 through command.bus against app_test in a rolled-back transaction: the
 * video link stored canonical, a link of another host refused with nothing changed, the three
 * answers on existing translations only, and the CHECK behind the canonical form.
 */
final class VenueStoryCommandsTest extends KernelTestCase
{
    use DispatchesVenueCommands;
    use Factories;
    use ImportsTownDataset;
    use RollsBackDatabase;

    private const string VIDEO_ID = 'dQw4w9WgXcQ';

    public function test_a_short_youtube_link_is_stored_canonical_without_a_listings_purge(): void
    {
        $venue = $this->venueWithTranslation();
        $this->ageVenue($venue);
        $token = $this->token($venue);

        $this->dispatch(new ChangeVenueStory($venue->number(), $token, ['videoUrl'], ' https://youtu.be/'.self::VIDEO_ID.' ', []));

        $saved = $this->reload($venue);
        self::assertSame('https://www.youtube.com/watch?v='.self::VIDEO_ID, $saved->videoUrl());
        self::assertNotNull($saved->cmsEditedAt());
        self::assertNotSame($token, $this->token($venue));
        self::assertSame([$venue->number()], $this->purger()->venues);
        self::assertSame(0, $this->purger()->listings);
        self::assertEquals(
            [['command' => ChangeVenueStory::class, 'changes' => ['changed' => ['videoUrl']]]],
            $this->auditRows($venue->number()),
        );
    }

    public function test_a_vimeo_link_is_stored_and_a_blank_one_clears_it(): void
    {
        $venue = $this->venueWithTranslation();

        $this->dispatch(new ChangeVenueStory($venue->number(), $this->token($venue), ['videoUrl'], 'https://vimeo.com/76979871', []));
        self::assertSame('https://vimeo.com/76979871', $this->reload($venue)->videoUrl());

        $this->dispatch(new ChangeVenueStory($venue->number(), $this->token($venue), ['videoUrl'], '  ', []));
        self::assertNull($this->reload($venue)->videoUrl());
    }

    public function test_a_link_of_another_host_is_refused_and_nothing_changes(): void
    {
        $venue = $this->venueWithTranslation();
        $this->dispatch(new ChangeVenueStory($venue->number(), $this->token($venue), ['videoUrl'], 'https://youtu.be/'.self::VIDEO_ID, []));
        $this->em->clear();
        $token = $this->token($venue);

        $violation = $this->violation(new ChangeVenueStory(
            $venue->number(),
            $token,
            ['videoUrl', 'answerUnique'],
            'https://example.com/v',
            ['de' => ['answerUnique' => 'Der Blick über den See.', 'answerPhotoSpot' => null, 'answerTip' => null]],
        ));

        self::assertSame('venue.error.video_host', $violation->translationKey());
        self::assertSame('videoUrl', $violation->field);
        self::assertSame('https://www.youtube.com/watch?v='.self::VIDEO_ID, $this->reload($venue)->videoUrl());
        self::assertNull($this->answers($venue)['answer_unique']);
        self::assertSame($token, $this->token($venue));
    }

    public function test_answers_land_on_the_existing_de_row(): void
    {
        $venue = $this->venueWithTranslation();

        $this->dispatch(new ChangeVenueStory($venue->number(), $this->token($venue), ['answerUnique', 'answerPhotoSpot', 'answerTip'], null, [
            'de' => ['answerUnique' => 'Der Blick über den See.', 'answerPhotoSpot' => 'Der Steg im Abendlicht.', 'answerTip' => 'Früh reservieren.'],
        ]));

        self::assertSame(
            ['answer_unique' => 'Der Blick über den See.', 'answer_photo_spot' => 'Der Steg im Abendlicht.', 'answer_tip' => 'Früh reservieren.'],
            $this->answers($venue),
        );

        $this->dispatch(new ChangeVenueStory($venue->number(), $this->token($venue), ['answerPhotoSpot'], null, [
            'de' => ['answerUnique' => 'Der Blick über den See.', 'answerPhotoSpot' => null, 'answerTip' => 'Früh reservieren.'],
        ]));

        self::assertSame(
            ['answer_unique' => 'Der Blick über den See.', 'answer_photo_spot' => null, 'answer_tip' => 'Früh reservieren.'],
            $this->answers($venue),
        );
    }

    public function test_a_missing_translation_row_is_not_created(): void
    {
        $venue = VenueFactory::createOne();

        $this->dispatch(new ChangeVenueStory($venue->number(), $this->token($venue), ['answerUnique'], null, [
            'de' => ['answerUnique' => 'Der Blick über den See.', 'answerPhotoSpot' => null, 'answerTip' => null],
        ]));

        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM venue_translations WHERE venue_id = ?', [$venue->id()]));
    }

    public function test_the_database_refuses_a_video_link_that_is_not_canonical(): void
    {
        $venue = VenueFactory::createOne();

        try {
            $this->connection->executeStatement('UPDATE venues SET video_url = ? WHERE number = ?', ['https://youtu.be/'.self::VIDEO_ID, $venue->number()]);
            self::fail('chk_venues_video_url should refuse a short link.');
        } catch (DriverException $exception) {
            self::assertStringContainsString('"chk_venues_video_url"', $exception->getMessage());
        }
    }

    private function venueWithTranslation(): Venue
    {
        $venue = VenueFactory::createOne();
        VenueTranslationFactory::createOne(['venue' => $venue, 'slug' => 'geschichte-'.$venue->number(), 'summary' => 'Ein Ort für die Hochzeit.']);

        return $venue;
    }

    /**
     * @return array<string, mixed>
     */
    private function answers(Venue $venue): array
    {
        $row = $this->connection->fetchAssociative("SELECT answer_unique, answer_photo_spot, answer_tip FROM venue_translations WHERE venue_id = ? AND locale = 'de'", [$venue->id()]);
        self::assertIsArray($row);

        return $row;
    }
}
