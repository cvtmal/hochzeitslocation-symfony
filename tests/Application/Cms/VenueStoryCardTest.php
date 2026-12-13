<?php

declare(strict_types=1);

namespace App\Tests\Application\Cms;

use App\Admin\ValueObject\AdminRole;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Http\RecordingHttpCachePurger;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Command\ChangeVenueStory;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Package;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * The card "Fragen und Video" (#70, R-13): a video link from YouTube or Vimeo only, stored as its canonical URL,
 * and the three answers per locale. A link from another host is a field error and changes nothing (Done-when).
 * The card says when the package hides the video, and stores the link anyway (S19).
 */
final class VenueStoryCardTest extends WebTestCase
{
    use AdminSession;
    use Factories;
    use ImportsTownDataset;

    public function test_a_vimeo_link_is_stored_audited_and_purges_the_venue(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue(Package::Premium);

        $this->save($venue, ['videoUrl' => 'https://vimeo.com/123']);

        self::assertResponseRedirects($this->url($venue).'#fragen-video');
        self::assertSame('https://vimeo.com/123', $this->connection->fetchOne('SELECT video_url FROM venues WHERE id = ?', [$venue->id()]));
        self::assertSame([$venue->number()], $this->purger()->venues);
        self::assertSame(0, $this->purger()->listings);
        $audit = $this->connection->fetchAssociative("SELECT command, changes FROM admin_audit_log WHERE subject_type = 'venue' AND subject_id = ?", [(string) $venue->number()]);
        self::assertIsArray($audit);
        self::assertSame(ChangeVenueStory::class, $audit['command']);
        self::assertSame(['changed' => ['videoUrl']], json_decode((string) $audit['changes'], true));

        $crawler = $this->client->followRedirect();
        self::assertSame('«Fragen und Video» gespeichert.', $crawler->filter('.toast')->text());
        self::assertSame('https://vimeo.com/123', $crawler->filter('#venue_story_videoUrl')->attr('value'));
        self::assertStringContainsString('hat die Fragen und das Video geändert', $crawler->filter('section[aria-labelledby="venue-history"]')->text());
    }

    public function test_a_youtube_short_link_is_stored_as_the_watch_url(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue(Package::Premium);

        $this->save($venue, ['videoUrl' => 'https://youtu.be/dQw4w9WgXcQ?t=3']);

        self::assertResponseRedirects($this->url($venue).'#fragen-video');
        self::assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $this->connection->fetchOne('SELECT video_url FROM venues WHERE id = ?', [$venue->id()]));
    }

    public function test_a_link_from_another_host_is_a_field_error_and_changes_nothing(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = DetailVenues::withPricesAndLists($this->em(), $this->venue(Package::Premium));
        $before = $this->connection->fetchAssociative('SELECT video_url, updated_at FROM venues WHERE id = ?', [$venue->id()]);

        $crawler = $this->save($venue, ['videoUrl' => 'https://example.com/x']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('true', $crawler->filter('#venue_story_videoUrl')->attr('aria-invalid'));
        self::assertSame('https://example.com/x', $crawler->filter('#venue_story_videoUrl')->attr('value'));
        self::assertStringContainsString('Nur Links von YouTube oder Vimeo.', $crawler->filter('#fragen-video')->text());
        self::assertSame($before, $this->connection->fetchAssociative('SELECT video_url, updated_at FROM venues WHERE id = ?', [$venue->id()]));
        self::assertSame('https://vimeo.com/76979871', $before['video_url'] ?? null);
        self::assertSame([], $this->purger()->venues);
    }

    public function test_an_emptied_link_removes_the_video(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = DetailVenues::withPricesAndLists($this->em(), $this->venue(Package::Premium));

        $this->save($venue, ['videoUrl' => '']);

        self::assertResponseRedirects($this->url($venue).'#fragen-video');
        self::assertNull($this->connection->fetchOne('SELECT video_url FROM venues WHERE id = ?', [$venue->id()]));
    }

    public function test_the_answers_are_saved_in_the_locales_row(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue(Package::Premium);

        $crawler = $this->editor($venue);
        self::assertSame(
            ['Was ist an deiner Location einzigartig?', 'Wo ist der schönste Fotospot?', 'Dein Tipp für Paare'],
            $crawler->filter('#fragen-video label[for^="venue_story_answers_de_"]')->each(static fn (Crawler $label): string => $label->text()),
        );

        $this->save($venue, [
            'answers][de][answerUnique' => 'Der Blick über den See.',
            'answers][de][answerPhotoSpot' => "Am Steg,\r\nbei Sonnenuntergang.",
            'answers][de][answerTip' => 'Früh buchen.',
        ]);

        self::assertResponseRedirects($this->url($venue).'#fragen-video');
        self::assertSame(
            ['Der Blick über den See.', "Am Steg,\nbei Sonnenuntergang.", 'Früh buchen.'],
            $this->connection->fetchNumeric("SELECT answer_unique, answer_photo_spot, answer_tip FROM venue_translations WHERE venue_id = ? AND locale = 'de'", [$venue->id()]),
        );
        $crawler = $this->client->followRedirect();
        self::assertSame('Früh buchen.', $crawler->filter('#venue_story_answers_de_answerTip')->text());
    }

    public function test_an_answer_above_500_characters_is_a_field_error(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue(Package::Premium);

        $crawler = $this->save($venue, ['answers][de][answerTip' => str_repeat('a', 501)]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('true', $crawler->filter('#venue_story_answers_de_answerTip')->attr('aria-invalid'));
        self::assertNull($this->connection->fetchOne("SELECT answer_tip FROM venue_translations WHERE venue_id = ? AND locale = 'de'", [$venue->id()]));
    }

    public function test_a_standard_venue_shows_the_video_notice_and_still_stores_the_link(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue(Package::Standard);

        self::assertSame(
            ['Im Paket Standard ist das Video im Profil nicht sichtbar. Der Link bleibt gespeichert.'],
            $this->editor($venue)->filter('#fragen-video .venue-card__hint')->each(static fn (Crawler $hint): string => $hint->text()),
        );

        $this->save($venue, ['videoUrl' => 'https://vimeo.com/123']);

        self::assertResponseRedirects($this->url($venue).'#fragen-video');
        self::assertSame('https://vimeo.com/123', $this->connection->fetchOne('SELECT video_url FROM venues WHERE id = ?', [$venue->id()]));
    }

    public function test_a_premium_venue_shows_no_video_notice(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue(Package::Premium);

        self::assertCount(0, $this->editor($venue)->filter('#fragen-video .venue-card__hint'));
    }

    public function test_a_stale_save_is_a_409(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue(Package::Premium);

        $form = $this->editor($venue)->filter('form[name="venue_story"]')->form();
        $this->connection->executeStatement("UPDATE venues SET updated_at = updated_at + INTERVAL '1 hour' WHERE id = ?", [$venue->id()]);
        $crawler = $this->client->submit($form, ['venue_story[videoUrl]' => 'https://vimeo.com/123']);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('https://vimeo.com/123', $crawler->filter('#venue_story_videoUrl')->attr('value'));
        self::assertCount(1, $crawler->filter('#fragen-video .venue-card__stale'));
        self::assertNull($this->connection->fetchOne('SELECT video_url FROM venues WHERE id = ?', [$venue->id()]));
    }

    private function venue(Package $package): Venue
    {
        $venue = DetailVenues::minimal();
        $venue->changePackage($package, null);
        $this->em()->flush();

        return $venue;
    }

    private function em(): EntityManagerInterface
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }

    private function url(Venue $venue): string
    {
        return '/admin/locations/'.$venue->number();
    }

    private function editor(Venue $venue): Crawler
    {
        $crawler = $this->client->request('GET', $this->url($venue));
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    /**
     * @param array<string, string> $values field paths below the form name, `answers][de][answerTip` for an answer
     */
    private function save(Venue $venue, array $values): Crawler
    {
        $form = $this->editor($venue)->filter('form[name="venue_story"]')->form();
        foreach ($values as $path => $value) {
            $form['venue_story['.$path.']'] = $value;
        }

        return $this->client->submit($form);
    }

    private function purger(): RecordingHttpCachePurger
    {
        $purger = self::getContainer()->get(RecordingHttpCachePurger::class);
        self::assertInstanceOf(RecordingHttpCachePurger::class, $purger);

        return $purger;
    }
}
