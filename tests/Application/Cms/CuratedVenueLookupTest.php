<?php

declare(strict_types=1);

namespace App\Tests\Application\Cms;

use App\Admin\ValueObject\AdminRole;
use App\Factory\VenueFactory;
use App\Tests\Support\Admin\AdminSession;
use App\Venues\ValueObject\VenueStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * The curated list's (#81) combobox source in `ComboboxType`'s shape: venues by folded name or
 * by number, published or not, an unpublished one marked.
 */
final class CuratedVenueLookupTest extends WebTestCase
{
    use AdminSession;
    use Factories;

    public function test_venues_are_found_by_folded_name_published_or_not(): void
    {
        $this->logInAs(AdminRole::Editor);
        $published = VenueFactory::new()->withoutLocation(null)->create(['name' => 'Schloss Zürichblick']);
        $unpublished = VenueFactory::new()->withoutLocation(null)->create(['name' => 'Zürichblick Lodge', 'status' => VenueStatus::Unpublished]);

        self::assertSame(['options' => [
            ['value' => $published->id(), 'label' => 'Schloss Zürichblick', 'detail' => 'Nr. '.$published->number()],
            ['value' => $unpublished->id(), 'label' => 'Zürichblick Lodge', 'detail' => 'Nr. '.$unpublished->number().' · nicht veröffentlicht'],
        ]], $this->get('/admin/api/cms/curated-venues?q=zuerichblick'));
    }

    public function test_a_venue_is_found_by_its_number_from_one_digit(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = VenueFactory::new()->withoutLocation(null)->create(['name' => 'Seeblick']);

        self::assertSame([$venue->id()], array_column($this->get('/admin/api/cms/curated-venues?q='.$venue->number())['options'], 'value'));
        self::assertSame(['options' => []], $this->get('/admin/api/cms/curated-venues?q=99999999999'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unusable(): iterable
    {
        yield 'no q' => [''];
        yield 'array' => ['?q[]=seeblick'];
        yield 'invalid UTF-8' => ['?q=%ff%fe'];
        yield 'NUL' => ['?q=see%00blick'];
        yield 'one letter' => ['?q=%20s%20'];
    }

    #[DataProvider('unusable')]
    public function test_an_unusable_query_gives_no_options(string $query): void
    {
        $this->logInAs(AdminRole::Editor);

        self::assertSame(['options' => []], $this->get('/admin/api/cms/curated-venues'.$query));
    }

    public function test_an_anonymous_visitor_gets_a_json_401(): void
    {
        $this->client->request('GET', '/admin/api/cms/curated-venues?q=seeblick');

        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('Content-Type', 'application/json');
    }

    /**
     * @return array{options: list<array<string, string>>}
     */
    private function get(string $url): array
    {
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        /** @var array{options: list<array<string, string>>} $answer */
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('options', $answer);

        return $answer;
    }
}
