<?php

declare(strict_types=1);

namespace App\Tests\Application\Cms;

use App\Admin\ValueObject\AdminRole;
use App\Factory\VenueFactory;
use App\Geo\Command\SaveRegion;
use App\Geo\Repository\TownRepository;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\AdminSession;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Zenstruck\Foundry\Test\Factories;

/**
 * The region screens of #76: the list, a new region with a circle (its venue listed, then its
 * landing page created and opened: Done when), refused slugs, the municipality and circle
 * rows, the no-op save (no audit row, no recompute) and the login for anyone else. The town
 * lookup has its own test, RegionTownLookupTest.
 */
final class RegionEditorTest extends WebTestCase
{
    use AdminSession;
    use Factories;
    use ImportsTownDataset;

    public function test_anonymous_is_sent_to_the_login(): void
    {
        foreach (['/admin/regionen', '/admin/regionen/neu', '/admin/regionen/'.$this->regionId('luzern')] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseRedirects('/admin/login');
        }
    }

    public function test_the_list_shows_every_region_with_its_landing_page(): void
    {
        $this->logInAs(AdminRole::Editor);
        $this->connection->executeStatement("DELETE FROM landing_pages WHERE slug = 'zuercher-oberland'");

        $crawler = $this->client->request('GET', '/admin/regionen');

        self::assertResponseIsSuccessful();
        self::assertSame('Regionen', $crawler->filter('.sidebar [aria-current="page"] .sidebar__label')->text());
        self::assertCount(37, $crawler->filter('#region-list tbody tr'));
        self::assertSame('/admin/regionen/'.$this->regionId('luzern'), $crawler->filter('#region-list a:contains("Luzern")')->first()->attr('href'));
        self::assertSame('/admin/regionen/neu', $crawler->selectLink('Region anlegen')->attr('href'));
        $oberland = $crawler->filter('#region-list tbody tr')->reduce(static fn (Crawler $row): bool => str_contains($row->text(), 'zuercher-oberland'));
        self::assertSame('/admin/landingpages/neu?region=zuercher-oberland', $oberland->selectLink('anlegen')->attr('href'));
    }

    public function test_the_editor_of_an_unknown_region_is_a_404(): void
    {
        $this->logInAs(AdminRole::Editor);

        $this->client->request('GET', '/admin/regionen/01890000-0000-7000-8000-000000000000');

        self::assertResponseStatusCodeSame(404);
    }

    public function test_a_new_region_with_a_circle_gets_its_venue_and_then_its_landing_page(): void
    {
        $this->logInAs(AdminRole::Editor);
        $kriens = $this->kriensVenue();
        $town = $this->town();

        $form = $this->client->request('GET', '/admin/regionen/neu')->filter('form#region-form')->form();
        $this->client->submit($form, [
            'region_editor[name]' => 'Testregion',
            'region_editor[slug]' => 'testregion',
            'region_editor[type]' => 'area',
            'region_editor[parentId]' => $this->regionId('luzern'),
            'region_editor[mainKeyword]' => 'Hochzeitslocation Testregion',
            'region_editor[newCircleRows][1][town]' => $town['id'],
            'region_editor[newCircleRows][1][km]' => '5',
        ]);

        self::assertResponseStatusCodeSame(303);
        $id = $this->regionId('testregion');
        self::assertResponseRedirects('/admin/regionen/'.$id);
        $rule = $this->rule('testregion');
        self::assertSame([], $rule['cantons']);
        self::assertSame([], $rule['municipalities']);
        self::assertEquals([['label' => 'Kriens', 'lat' => $town['lat'], 'lng' => $town['lng'], 'km' => 5]], $rule['circles']);
        self::assertSame(5, $rule['circles'][0]['km']);
        self::assertSame($this->regionId('luzern'), $this->connection->fetchOne("SELECT parent_id FROM regions WHERE slug = 'testregion'"));
        self::assertSame([$kriens], $this->venuesIn('testregion'));
        self::assertSame([SaveRegion::class], $this->auditCommands('testregion'));

        $crawler = $this->client->followRedirect();
        self::assertSame('«Testregion» angelegt. 1 Location neu zugeordnet, 0 ohne Region.', $crawler->filter('.toast')->text());
        self::assertSame('Testregion bearbeiten', $crawler->filter('h1')->text());
        $venueLink = $crawler->filter('#region-venue-list a');
        self::assertSame('Festsaal Kriens', $venueLink->text());
        self::assertSame('/admin/locations/'.$kriens, $venueLink->attr('href'));

        // Done when: the region gets its landing page, which then opens.
        $this->client->click($crawler->selectLink('Landingpage anlegen')->link());
        self::assertResponseIsSuccessful();
        $this->client->submit($this->client->getCrawler()->filter('form#landing-form')->form());
        self::assertResponseStatusCodeSame(303);
        self::assertSame('testregion', $this->connection->fetchOne("SELECT lp.slug FROM landing_pages lp JOIN regions r ON r.id = lp.region_id WHERE r.slug = 'testregion'"));

        $this->client->request('GET', '/testregion');
        self::assertResponseIsSuccessful();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedSlugs(): iterable
    {
        yield 'a reserved path' => ['admin', 'Diese Adresse gehört schon zu einem anderen Teil der Website. Bitte wähle einen anderen Slug.'];
        yield 'a public directory' => ['media', 'Diese Adresse gehört schon zu einem anderen Teil der Website. Bitte wähle einen anderen Slug.'];
        yield 'another region' => ['bern', 'Diesen Slug hat schon eine andere Region. Bitte wähle einen anderen.'];
        yield 'a malformed slug' => ['Neu Region', 'Nur Kleinbuchstaben, Ziffern und einzelne Bindestriche, zum Beispiel «zuerichsee».'];
    }

    #[DataProvider('refusedSlugs')]
    public function test_a_refused_slug_is_a_422_and_saves_nothing(string $slug, string $message): void
    {
        $this->logInAs(AdminRole::Editor);

        $form = $this->client->request('GET', '/admin/regionen/neu')->filter('form#region-form')->form();
        $crawler = $this->client->submit($form, [
            'region_editor[name]' => 'Neue Region',
            'region_editor[slug]' => $slug,
            'region_editor[mainKeyword]' => 'Hochzeit',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($message, $crawler->filter('#region_editor_slug_error')->text());
        self::assertSame(0, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM regions WHERE name = 'Neue Region'"));
        self::assertSame([], $this->auditCommands($slug));
    }

    public function test_a_hub_with_a_parent_is_a_422_on_the_parent(): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->client->submit($this->form('zug'), ['region_editor[type]' => 'hub']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Eine Region kann keine übergeordnete Region haben. Wähle «Teilgebiet» oder «keine».', $crawler->filter('#region_editor_parentId_error')->text());
        self::assertSame('area', $this->connection->fetchOne("SELECT type FROM regions WHERE slug = 'zug'"));
    }

    public function test_a_town_row_adds_its_municipality_number(): void
    {
        $this->logInAs(AdminRole::Editor);
        $town = $this->town();

        $this->client->submit($this->form('aarau'), ['region_editor[addTown1]' => $town['id']]);

        self::assertResponseStatusCodeSame(303);
        self::assertSame([$town['bfs']], $this->rule('aarau')['municipalities']);
        self::assertSame([SaveRegion::class], $this->auditCommands('aarau'));
    }

    public function test_an_unknown_town_is_a_422_on_its_row(): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->client->submit($this->form('aarau'), ['region_editor[addTown2]' => '01890000-0000-7000-8000-000000000000']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Bitte einen Ort aus der Liste wählen.', $crawler->filter('#region_editor_addTown2_error')->text());
        self::assertSame([], $this->rule('aarau')['municipalities']);
    }

    public function test_an_unticked_municipality_and_a_removed_circle_leave_the_rule(): void
    {
        $this->logInAs(AdminRole::Editor);
        $before = $this->rule('thun');
        self::assertCount(10, $before['municipalities']);
        self::assertCount(1, $before['circles']);

        $form = $this->form('thun');
        $values = $form->getPhpValues();
        self::assertIsArray($values['region_editor']);
        $values['region_editor']['municipalities'] = \array_slice($before['municipalities'], 1);
        $values['region_editor']['circleRows'][1]['remove'] = '1';
        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseStatusCodeSame(303);
        $after = $this->rule('thun');
        self::assertSame(\array_slice($before['municipalities'], 1), $after['municipalities']);
        self::assertSame([], $after['circles']);
    }

    public function test_a_changed_radius_is_stored(): void
    {
        $this->logInAs(AdminRole::Editor);

        $this->client->submit($this->form('thun'), ['region_editor[circleRows][1][km]' => '12.5']);

        self::assertResponseStatusCodeSame(303);
        self::assertSame(12.5, $this->rule('thun')['circles'][0]['km']);
    }

    public function test_an_unchanged_save_dispatches_nothing(): void
    {
        $this->logInAs(AdminRole::Editor);
        $this->kriensVenue();

        $this->client->submit($this->form('luzern'));

        self::assertResponseStatusCodeSame(303);
        self::assertSame('Keine Änderungen an «Luzern».', $this->client->followRedirect()->filter('.toast')->text());
        self::assertSame([], $this->auditCommands('luzern'));
        // A recompute would have put the Kriens venue into luzern.
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM venue_regions'));
    }

    public function test_the_editor_shows_the_rule_and_the_landing_page_link(): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->client->request('GET', '/admin/regionen/'.$this->regionId('thun'));

        self::assertResponseIsSuccessful();
        self::assertSame('Thun bearbeiten', $crawler->filter('h1')->text());
        self::assertCount(10, $crawler->filter('input[name="region_editor[municipalities][]"]:checked'));
        self::assertStringStartsWith('Thun: ', $crawler->filter('.region-rule__circle-centre')->text());
        self::assertSame('15', $crawler->filter('#region_editor_circleRows_1_km')->attr('value'));
        self::assertCount(27, $crawler->filter('input[name="region_editor[cantons][]"]'));
        self::assertSame('/admin/landingpages/'.$this->pageId('thun'), $crawler->selectLink('Landingpage bearbeiten')->attr('href'));
        self::assertSame('Noch keine Location in dieser Region.', $crawler->filter('section[aria-labelledby="region-venues"] p.muted')->text());
    }

    private function form(string $slug): Form
    {
        return $this->client->request('GET', '/admin/regionen/'.$this->regionId($slug))->filter('form#region-form')->form();
    }

    private function regionId(string $slug): string
    {
        $id = $this->connection->fetchOne('SELECT id FROM regions WHERE slug = ?', [$slug]);
        self::assertIsString($id);

        return $id;
    }

    private function pageId(string $regionSlug): string
    {
        $id = $this->connection->fetchOne("SELECT lp.id FROM landing_pages lp JOIN regions r ON r.id = lp.region_id WHERE lp.type = 'region' AND r.slug = ?", [$regionSlug]);
        self::assertIsString($id);

        return $id;
    }

    /**
     * @return array{cantons: list<string>, municipalities: list<int>, circles: list<array<string, mixed>>}
     */
    private function rule(string $slug): array
    {
        $rule = $this->connection->fetchOne('SELECT rule::text FROM regions WHERE slug = ?', [$slug]);
        self::assertIsString($rule);
        /** @var array{cantons: list<string>, municipalities: list<int>, circles: list<array<string, mixed>>} $decoded */
        $decoded = json_decode($rule, true, flags: \JSON_THROW_ON_ERROR);

        return $decoded;
    }

    /**
     * @return array{id: string, bfs: int, lat: float, lng: float}
     */
    private function town(): array
    {
        $row = $this->connection->fetchAssociative("SELECT id, bfs_number, lat, lng FROM towns WHERE name = 'Kriens' AND canton_code = 'lu'");
        self::assertIsArray($row);

        return ['id' => (string) $row['id'], 'bfs' => (int) $row['bfs_number'], 'lat' => (float) $row['lat'], 'lng' => (float) $row['lng']];
    }

    /**
     * A published venue in Kriens without regions yet; answers its number.
     */
    private function kriensVenue(): int
    {
        $towns = self::getContainer()->get(TownRepository::class);
        self::assertInstanceOf(TownRepository::class, $towns);
        $venue = VenueFactory::createOne(['name' => 'Festsaal Kriens', 'town' => $towns->findByZipAndName('6010', 'Kriens', 'lu')[0]]);

        return (int) $venue->number();
    }

    /**
     * @return list<int>
     */
    private function venuesIn(string $slug): array
    {
        return array_map(intval(...), $this->connection->fetchFirstColumn('SELECT v.number FROM venue_regions vr JOIN venues v ON v.id = vr.venue_id JOIN regions r ON r.id = vr.region_id WHERE r.slug = ? ORDER BY v.number', [$slug]));
    }

    /**
     * @return list<string>
     */
    private function auditCommands(string $slug): array
    {
        /* @var list<string> */
        return $this->connection->fetchFirstColumn("SELECT command FROM admin_audit_log WHERE subject_type = 'region' AND subject_id = ?", [$slug]);
    }
}
