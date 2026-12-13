<?php

declare(strict_types=1);

namespace App\Tests\Application\Cms;

use App\Admin\ValueObject\AdminRole;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Http\RecordingHttpCachePurger;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Command\ChangeVenueFaqEntries;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Package;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Zenstruck\Foundry\Test\Factories;

/**
 * The card «Häufige Fragen» (#83, tab row 96), shaped as the list cards of #70: fixed rows, the stored entries in
 * position order and then blank ones; a filled blank row adds, the position numbers reorder, «Frage entfernen»
 * removes, and a save replaces the whole list with positions 1…n. A Gratis venue gets #71's line, a paid one none.
 */
final class VenueFaqCardTest extends WebTestCase
{
    use AdminSession;
    use Factories;
    use ImportsTownDataset;

    public function test_entries_are_added_through_blank_rows_then_reordered_and_removed(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue(Package::Premium);

        $crawler = $this->editor($venue);
        self::assertCount(3, $crawler->filter('#haeufige-fragen fieldset.venue-card__row'));
        self::assertSame(['1', '2', '3'], $crawler->filter('#haeufige-fragen input[name$="[position]"]')->extract(['value']));

        $this->save($venue, [
            'rows][0][question' => 'Gibt es Parkplätze?',
            'rows][0][answer' => "Ja, 40.\r\nSie sind gratis.",
            'rows][1][question' => 'Dürfen Hunde mit?',
            'rows][1][answer' => 'Ja, an der Leine.',
            'rows][2][question' => 'Gibt es ein Feuerwerk?',
            'rows][2][answer' => 'Nur am 1. August.',
        ]);

        self::assertResponseRedirects($this->url($venue).'#haeufige-fragen');
        self::assertSame([
            [1, 'Gibt es Parkplätze?', "Ja, 40.\nSie sind gratis."],
            [2, 'Dürfen Hunde mit?', 'Ja, an der Leine.'],
            [3, 'Gibt es ein Feuerwerk?', 'Nur am 1. August.'],
        ], $this->entries($venue));
        self::assertSame(ChangeVenueFaqEntries::class, $this->connection->fetchOne("SELECT command FROM admin_audit_log WHERE subject_type = 'venue' AND subject_id = ?", [(string) $venue->number()]));
        self::assertSame([$venue->number()], $this->purger()->venues);
        self::assertSame(0, $this->purger()->listings);

        $crawler = $this->client->followRedirect();
        self::assertSame('«Häufige Fragen» gespeichert.', $crawler->filter('.toast')->text());
        self::assertCount(6, $crawler->filter('#haeufige-fragen fieldset.venue-card__row'));
        self::assertStringContainsString('hat die häufigen Fragen geändert', $crawler->filter('section[aria-labelledby="venue-history"]')->text());

        // Parkplätze to the end, Feuerwerk to the front, Hunde removed.
        $this->save($venue, ['rows][0][position' => '9', 'rows][2][position' => '1'], ['rows][1][remove']);

        self::assertResponseRedirects($this->url($venue).'#haeufige-fragen');
        self::assertSame([
            [1, 'Gibt es ein Feuerwerk?', 'Nur am 1. August.'],
            [2, 'Gibt es Parkplätze?', "Ja, 40.\nSie sind gratis."],
        ], $this->entries($venue));
    }

    public function test_an_idle_save_changes_nothing(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = DetailVenues::withFaqEntries($this->em(), $this->venue(Package::Premium));

        $this->save($venue, []);

        self::assertResponseRedirects($this->url($venue).'#haeufige-fragen');
        self::assertSame('Keine Änderungen in «Häufige Fragen».', $this->client->followRedirect()->filter('.toast')->text());
        self::assertFalse($this->connection->fetchOne("SELECT command FROM admin_audit_log WHERE subject_type = 'venue' AND subject_id = ?", [(string) $venue->number()]));
    }

    public function test_a_question_without_answer_is_a_422_on_that_row(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue(Package::Premium);

        $crawler = $this->save($venue, ['rows][0][question' => 'Gibt es Parkplätze?']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('true', $crawler->filter('#venue_faq_rows_0_answer')->attr('aria-invalid'));
        self::assertStringContainsString('Bitte eine Antwort eingeben.', $crawler->filter('#haeufige-fragen')->text());
        self::assertSame([], $this->entries($venue));
    }

    public function test_a_stale_save_is_a_409(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue(Package::Premium);

        $form = $this->editor($venue)->filter('form[name="venue_faq"]')->form();
        $this->connection->executeStatement("UPDATE venues SET updated_at = updated_at + INTERVAL '1 hour' WHERE id = ?", [$venue->id()]);
        $crawler = $this->client->submit($form, ['venue_faq[rows][0][question]' => 'Gibt es Parkplätze?', 'venue_faq[rows][0][answer]' => 'Ja.']);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('Gibt es Parkplätze?', $crawler->filter('#venue_faq_rows_0_question')->attr('value'));
        self::assertCount(1, $crawler->filter('#haeufige-fragen .venue-card__stale'));
        self::assertSame([], $this->entries($venue));
    }

    public function test_a_gratis_venue_says_the_profile_hides_the_questions(): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->editor($this->venue(Package::Free));

        self::assertSame('Im Paket Gratis zeigt das Profil die Häufigen Fragen nicht.', $crawler->filter('#haeufige-fragen .package-notice')->text());
    }

    public function test_a_standard_venue_shows_no_notice(): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->editor($this->venue(Package::Standard));

        self::assertCount(0, $crawler->filter('#haeufige-fragen .package-notice'));
    }

    private function venue(Package $package): Venue
    {
        $venue = DetailVenues::minimal();
        $venue->changePackage($package, null);
        $this->em()->flush();

        return $venue;
    }

    /**
     * @return list<list<mixed>>
     */
    private function entries(Venue $venue): array
    {
        return $this->connection->fetchAllNumeric('SELECT position, question, answer FROM venue_faq_entries WHERE venue_id = ? ORDER BY position', [$venue->id()]);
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
     * Opens the editor, fills the named fields of the card's form and submits it, as a browser would.
     *
     * @param array<string, string> $values field paths below the form name, `rows][0][question` for a row's field
     * @param list<string>          $ticks  checkboxes to tick, as paths
     */
    private function save(Venue $venue, array $values, array $ticks = []): Crawler
    {
        $form = $this->editor($venue)->filter('form[name="venue_faq"]')->form();
        foreach ($values as $path => $value) {
            $form['venue_faq['.$path.']'] = $value;
        }
        foreach ($ticks as $path) {
            $box = $form['venue_faq['.$path.']'];
            self::assertInstanceOf(ChoiceFormField::class, $box);
            $box->tick();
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
