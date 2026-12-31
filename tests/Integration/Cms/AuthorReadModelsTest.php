<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Cms\ReadModel\AuthorChoices;
use App\Cms\ReadModel\AuthorEditorQuery;
use App\Cms\ReadModel\AuthorList;
use App\Cms\ReadModel\AuthorListRow;
use App\Factory\VenueFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * The back office's author read models (#80) against `app_test`: the list with its guide and report counts, the editor's
 * row with the stale token and the photo URL from the stored basename, the guide form's choices.
 */
final class AuthorReadModelsTest extends KernelTestCase
{
    use Factories;
    use RollsBackDatabase;

    private const string TONI = '01890000-0000-7000-8000-000000000001';
    private const string ANNA = '01890000-0000-7000-8000-000000000002';

    public function test_the_list_is_by_name_with_the_number_of_guides_and_reports(): void
    {
        $this->seed();
        $venue = VenueFactory::createOne();
        $this->connection->executeStatement(
            "INSERT INTO expert_reports (id, slug, h1, venue_id, author_id) VALUES ('01890000-0000-7000-8000-0000000000b1', 'bericht', 'Titel', ?, ?)",
            [$venue->id(), self::ANNA],
        );

        self::assertEquals(
            [
                new AuthorListRow(self::ANNA, 'anna', 'Anna', null, 0, 1),
                new AuthorListRow(self::TONI, 'toni', 'Toni', 'Redaktion', 2, 0),
            ],
            (new AuthorList($this->connection))->all(),
        );
    }

    public function test_the_editor_row_carries_every_field_the_token_and_the_photo_url(): void
    {
        $this->seed();

        $toni = (new AuthorEditorQuery($this->connection))->byId(self::TONI);

        self::assertNotNull($toni);
        self::assertSame(['toni', 'Toni', 'Redaktion', 'Über **Toni**.', 'https://example.ch', 'https://www.instagram.com/toni'], [$toni->slug, $toni->name, $toni->role, $toni->bio, $toni->linkUrl, $toni->instagram]);
        self::assertSame('/media/authors/b-1-360.jpg', $toni->photoUrl);
        self::assertTrue($toni->hasPhoto());
        self::assertSame((string) strtotime('2026-12-13 10:00:00+00'), $toni->loadedAt);

        $anna = (new AuthorEditorQuery($this->connection))->byId(self::ANNA);
        self::assertNotNull($anna);
        self::assertFalse($anna->hasPhoto());
        self::assertNull((new AuthorEditorQuery($this->connection))->byId('01890000-0000-7000-8000-00000000ffff'));
        self::assertNull((new AuthorEditorQuery($this->connection))->byId('not-a-uuid'));
    }

    public function test_the_choices_map_names_to_ids_by_name(): void
    {
        $this->seed();

        self::assertSame(['Anna' => self::ANNA, 'Toni' => self::TONI], (new AuthorChoices($this->connection))->all());
    }

    private function seed(): void
    {
        $photo = '{"width": 800, "height": 400, "dominantColor": "#aabbcc", "variants": {"widths": [360, 640], "formats": ["jpg"]}, "basename": "b-1"}';
        $this->connection->executeStatement(
            "INSERT INTO authors (id, slug, name, role, bio, link_url, instagram, photo, photo_extension, updated_at) VALUES (?, 'toni', 'Toni', 'Redaktion', 'Über **Toni**.', 'https://example.ch', 'https://www.instagram.com/toni', ?, 'jpg', '2026-12-13 10:00:00+00')",
            [self::TONI, $photo],
        );
        $this->connection->executeStatement("INSERT INTO authors (id, slug, name) VALUES (?, 'anna', 'Anna')", [self::ANNA]);
        foreach (['01890000-0000-7000-8000-0000000000a1' => 'apero', '01890000-0000-7000-8000-0000000000a2' => 'trauung'] as $id => $slug) {
            $this->connection->executeStatement("INSERT INTO guides (id, slug, h1, author_id) VALUES (?, ?, 'Titel', ?)", [$id, $slug, self::TONI]);
        }
    }
}
