<?php

declare(strict_types=1);

namespace App\Tests\Application\Cms;

use App\Admin\ValueObject\AdminRole;
use App\Factory\VenueFactory;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\AdminSession;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\VenueStatus;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * Die schönsten (#81, Step 4.5): add, edit with the stale token, move up and down, remove, each
 * POST → 303 → GET with a flash; 422 and 409 keep the input; a bad CSRF token changes nothing.
 */
final class CuratedListScreenTest extends WebTestCase
{
    use AdminSession;
    use Factories;

    private const string URL = '/admin/die-schoensten';

    public function test_an_anonymous_visitor_is_sent_to_the_login(): void
    {
        $this->client->request('GET', self::URL);
        self::assertResponseRedirects('/admin/login');
        $this->client->request('POST', self::URL.'/neu');
        self::assertResponseRedirects('/admin/login');
    }

    public function test_the_empty_list_renders_with_the_add_form(): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->client->request('GET', self::URL);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.empty__title', 'Noch keine Locations');
        self::assertSelectorTextContains('h1', 'Die schönsten');
        self::assertSame('Die schönsten', $crawler->filter('.sidebar__item--active')->text());
        self::assertSame(1, $crawler->filter('form[name="curated_list_add"][data-unsaved-guard]')->count());
        self::assertStringContainsString('ab 3 veröffentlichten', $crawler->filter('#curated-list')->ancestors()->filter('.card')->first()->text());
    }

    public function test_three_added_venues_are_listed_in_order_with_their_texts(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venues = [self::venue('Schloss Laufen'), self::venue('Villa Seeblick'), self::venue('Gut Rheinau', VenueStatus::Unpublished)];

        foreach ($venues as $i => $venue) {
            $this->addVenue($venue, '  Text '.($i + 1).' über '.$venue->name().'  ');
            self::assertResponseStatusCodeSame(303);
            self::assertResponseRedirects(self::URL);
            self::assertSame('«'.$venue->name().'» hinzugefügt.', $this->client->followRedirect()->filter('.toast')->text());
        }

        $crawler = $this->client->request('GET', self::URL);
        self::assertSame(['Schloss Laufen', 'Villa Seeblick', 'Gut Rheinau'], $crawler->filter('.sortable__label a')->each(static fn (Crawler $link): string => $link->text()));
        self::assertSame('Nr. '.$venues[0]->number().' · Text 1 über Schloss Laufen', $crawler->filter('.sortable__detail')->first()->text());
        self::assertSame(['nicht veröffentlicht'], $crawler->filter('.sortable__actions .pill')->each(static fn (Crawler $pill): string => $pill->text()));
        self::assertSame(['Text 1 über Schloss Laufen', 'Text 2 über Villa Seeblick', 'Text 3 über Gut Rheinau'], $this->connection->fetchFirstColumn('SELECT text FROM curated_list_entries ORDER BY position'));
        self::assertSame(3, $this->auditRows());
    }

    public function test_a_venue_already_on_the_list_is_a_422_on_the_venue_field(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = self::venue('Schloss Laufen');
        $this->entry($venue, 1, 'Schon da');

        $crawler = $this->addVenue($venue, 'Nochmals');

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Diese Location ist schon auf der Liste.', self::fieldError($crawler, '#curated_list_add_venue'));
        self::assertSame('Nochmals', $crawler->filter('#curated_list_add_text')->text());
        self::assertSame(1, $this->entryCount());
    }

    /**
     * @return iterable<string, array{string|null, string, string, string}>
     */
    public static function refusedAdds(): iterable
    {
        yield 'no venue' => ['', 'Ein Text', '#curated_list_add_venue', 'Bitte eine Location aus der Liste wählen.'];
        yield 'not an id' => ['Schloss', 'Ein Text', '#curated_list_add_venue', 'Bitte eine Location aus der Liste wählen.'];
        yield 'an unknown venue' => [null, 'Ein Text', '#curated_list_add_venue', 'Diese Location gibt es nicht mehr. Bitte wähle eine andere.'];
        yield 'a blank text' => ['venue', " \n ", '#curated_list_add_text', 'Bitte einen Text eingeben.'];
        yield 'a text of 2001 characters' => ['venue', str_repeat('x', 2001), '#curated_list_add_text', 'Bitte höchstens 2000 Zeichen eingeben.'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('refusedAdds')]
    public function test_an_invalid_add_is_a_422_on_its_field(?string $venue, string $text, string $field, string $message): void
    {
        $this->logInAs(AdminRole::Editor);
        $existing = self::venue('Schloss Laufen');
        $crawler = $this->client->request('GET', self::URL);

        $crawler = $this->client->submit($crawler->filter('form[name="curated_list_add"]')->form(), [
            'curated_list_add[venue]' => match ($venue) {
                null => EntityId::generate(),
                'venue' => $existing->id(),
                default => $venue,
            },
            'curated_list_add[text]' => $text,
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($message, self::fieldError($crawler, $field));
        self::assertSame(0, $this->entryCount());
    }

    public function test_a_text_is_saved_with_the_stale_token(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = $this->entry(self::venue('Schloss Laufen'), 1, 'Alter Text');
        $crawler = $this->client->request('GET', self::URL.'/'.$id);
        self::assertSelectorTextSame('h1', '«Schloss Laufen» bearbeiten');
        self::assertSame('Alter Text', $crawler->filter('#curated_list_entry_text')->text());
        self::assertSame(1, $crawler->filter('form[name="curated_list_entry"][data-unsaved-guard]')->count());

        $this->client->submit($crawler->filter('form[name="curated_list_entry"]')->form(), ['curated_list_entry[text]' => 'Neuer Text']);

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects(self::URL);
        self::assertSame('«Schloss Laufen» gespeichert.', $this->client->followRedirect()->filter('.toast')->text());
        self::assertSame('Neuer Text', $this->text($id));
        self::assertSame(1, $this->auditRows());
    }

    public function test_an_unchanged_text_dispatches_nothing(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = $this->entry(self::venue('Schloss Laufen'), 1, 'Alter Text');
        $crawler = $this->client->request('GET', self::URL.'/'.$id);

        $this->client->submit($crawler->filter('form[name="curated_list_entry"]')->form(), ['curated_list_entry[text]' => ' Alter Text ']);

        self::assertResponseRedirects(self::URL);
        self::assertSame('Keine Änderungen an «Schloss Laufen».', $this->client->followRedirect()->filter('.toast')->text());
        self::assertSame(0, $this->auditRows());
    }

    public function test_a_stale_save_is_a_409_with_the_input_kept(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = $this->entry(self::venue('Schloss Laufen'), 1, 'Alter Text');
        $crawler = $this->client->request('GET', self::URL.'/'.$id);
        $this->connection->executeStatement("UPDATE curated_list_entries SET updated_at = updated_at + INTERVAL '1 minute' WHERE id = ?", [$id]);

        $crawler = $this->client->submit($crawler->filter('form[name="curated_list_entry"]')->form(), ['curated_list_entry[text]' => 'Neuer Text']);

        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('inzwischen geändert', $crawler->filter('.form-error')->text());
        self::assertSame('Neuer Text', $crawler->filter('#curated_list_entry_text')->text());
        self::assertSame(self::URL.'/'.$id, $crawler->filter('.content-editor__stale a')->attr('href'));
        self::assertSame('Alter Text', $this->text($id));
    }

    public function test_a_blank_text_is_a_422(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = $this->entry(self::venue('Schloss Laufen'), 1, 'Alter Text');
        $crawler = $this->client->request('GET', self::URL.'/'.$id);

        $crawler = $this->client->submit($crawler->filter('form[name="curated_list_entry"]')->form(), ['curated_list_entry[text]' => '   ']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Bitte einen Text eingeben.', self::fieldError($crawler, '#curated_list_entry_text'));
        self::assertSame('Alter Text', $this->text($id));
    }

    public function test_the_move_buttons_swap_neighbours(): void
    {
        $this->logInAs(AdminRole::Editor);
        $first = $this->entry(self::venue('Schloss Laufen'), 1, 'Eins');
        $second = $this->entry(self::venue('Villa Seeblick'), 2, 'Zwei');
        $third = $this->entry(self::venue('Gut Rheinau'), 3, 'Drei');
        $crawler = $this->client->request('GET', self::URL);
        self::assertSame('true', $crawler->filter('.sortable__item')->first()->filter('[aria-label="Nach oben: Schloss Laufen"]')->attr('aria-disabled'));

        $this->client->submit($crawler->filter(\sprintf('form[action="%s/%s/nach-unten"]', self::URL, $first))->form());

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects(self::URL);
        $crawler = $this->client->followRedirect();
        self::assertSame('«Schloss Laufen» ist jetzt an Position 2.', $crawler->filter('.toast')->text());
        self::assertSame([$second, $first, $third], $this->order());

        $this->client->submit($crawler->filter(\sprintf('form[action="%s/%s/nach-oben"]', self::URL, $third))->form());
        self::assertSame([$second, $third, $first], $this->order());
    }

    public function test_a_move_past_the_end_changes_nothing(): void
    {
        $this->logInAs(AdminRole::Editor);
        $first = $this->entry(self::venue('Schloss Laufen'), 1, 'Eins');
        $second = $this->entry(self::venue('Villa Seeblick'), 2, 'Zwei');
        $token = $this->client->request('GET', self::URL)->filter('.sortable__moves input[name="_token"]')->attr('value');

        $this->client->request('POST', self::URL.'/'.$first.'/nach-oben', ['_token' => $token]);
        self::assertResponseRedirects(self::URL);
        $this->client->request('POST', self::URL.'/'.$second.'/nach-unten', ['_token' => $token]);
        self::assertResponseRedirects(self::URL);

        self::assertSame([$first, $second], $this->order());
        self::assertSame(0, $this->auditRows());
    }

    public function test_remove_takes_the_venue_off_the_list(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = self::venue('Schloss Laufen');
        $id = $this->entry($venue, 1, 'Eins');
        $crawler = $this->client->request('GET', self::URL);
        $dialog = $crawler->filter('#curated-remove-'.$id);
        self::assertSame('«Schloss Laufen» verschwindet von der Liste. Die Location selbst bleibt.', $dialog->filter('.modal__body')->text());
        self::assertSame('curated-remove-'.$id, $crawler->filter('[aria-label="Entfernen: Schloss Laufen"]')->attr('commandfor'));

        $this->client->submit($dialog->filter('form[method="post"]')->form());

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects(self::URL);
        self::assertSame('«Schloss Laufen» entfernt.', $this->client->followRedirect()->filter('.toast')->text());
        self::assertSame(0, $this->entryCount());
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM venues WHERE id = ?', [$venue->id()]));
    }

    public function test_a_wrong_csrf_token_changes_nothing(): void
    {
        $this->logInAs(AdminRole::Editor);
        $first = $this->entry(self::venue('Schloss Laufen'), 1, 'Eins');
        $second = $this->entry(self::venue('Villa Seeblick'), 2, 'Zwei');

        foreach ([[$first, 'nach-unten'], [$second, 'nach-oben'], [$first, 'entfernen']] as [$id, $action]) {
            $this->client->request('POST', self::URL.'/'.$id.'/'.$action, ['_token' => 'falsch']);

            self::assertResponseRedirects(self::URL, null, $action);
            self::assertStringContainsString('Das hat nicht geklappt', $this->client->followRedirect()->filter('.toast')->text(), $action);
        }
        self::assertSame([$first, $second], $this->order());
        self::assertSame(0, $this->auditRows());
    }

    public function test_a_wrong_csrf_token_refuses_an_add_and_a_save(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = self::venue('Schloss Laufen');
        $id = $this->entry(self::venue('Villa Seeblick'), 1, 'Alter Text');

        $crawler = $this->client->request('GET', self::URL);
        $this->client->submit($crawler->filter('form[name="curated_list_add"]')->form(), ['curated_list_add[venue]' => $venue->id(), 'curated_list_add[text]' => 'Text', 'curated_list_add[_token]' => 'falsch']);
        self::assertResponseStatusCodeSame(422);

        $crawler = $this->client->request('GET', self::URL.'/'.$id);
        $this->client->submit($crawler->filter('form[name="curated_list_entry"]')->form(), ['curated_list_entry[text]' => 'Neu', 'curated_list_entry[_token]' => 'falsch']);
        self::assertResponseStatusCodeSame(422);

        self::assertSame(1, $this->entryCount());
        self::assertSame('Alter Text', $this->text($id));
        self::assertSame(0, $this->auditRows());
    }

    public function test_unknown_entries_are_404(): void
    {
        $this->logInAs(AdminRole::Editor);
        $unknown = EntityId::generate();

        $this->client->request('GET', self::URL.'/'.$unknown);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', self::URL.'/'.$unknown.'/entfernen');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', self::URL.'/'.$unknown.'/nach-oben');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', self::URL.'/nicht-eine-id');
        self::assertResponseStatusCodeSame(404);
    }

    private static function venue(string $name, VenueStatus $status = VenueStatus::Published): Venue
    {
        return VenueFactory::new()->withoutLocation(null)->create(['name' => $name, 'status' => $status]);
    }

    private function addVenue(Venue $venue, string $text): Crawler
    {
        $crawler = $this->client->request('GET', self::URL);

        return $this->client->submit($crawler->filter('form[name="curated_list_add"]')->form(), [
            'curated_list_add[venue]' => $venue->id(),
            'curated_list_add[text]' => $text,
        ]);
    }

    private function entry(Venue $venue, int $position, string $text): string
    {
        $id = EntityId::generate();
        $this->connection->insert('curated_list_entries', ['id' => $id, 'venue_id' => $venue->id(), 'position' => $position, 'text' => $text]);

        return $id;
    }

    private static function fieldError(Crawler $crawler, string $field): string
    {
        $describedBy = (string) $crawler->filter($field)->attr('aria-describedby');
        foreach (explode(' ', $describedBy) as $id) {
            $error = $crawler->filter('#'.$id.'.field__error');
            if ($error->count() > 0) {
                return $error->text();
            }
        }
        self::fail(\sprintf('%s has no error (aria-describedby "%s").', $field, $describedBy));
    }

    private function text(string $id): string
    {
        return (string) $this->connection->fetchOne('SELECT text FROM curated_list_entries WHERE id = ?', [$id]);
    }

    private function entryCount(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM curated_list_entries');
    }

    /**
     * @return list<string>
     */
    private function order(): array
    {
        /* @var list<string> */
        return $this->connection->fetchFirstColumn('SELECT id FROM curated_list_entries ORDER BY position');
    }

    private function auditRows(): int
    {
        return (int) $this->connection->fetchOne("SELECT COUNT(*) FROM admin_audit_log WHERE subject_type IN ('curated_list_entry', 'curated_list')");
    }
}
