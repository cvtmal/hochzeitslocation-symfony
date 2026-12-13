<?php

declare(strict_types=1);

namespace App\Tests\Application\Cms;

use App\Admin\ValueObject\AdminRole;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\AdminSession;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The town combobox of the region editor (#76): `ComboboxType` select mode, the town id as value.
 */
final class RegionTownLookupTest extends WebTestCase
{
    use AdminSession;
    use ImportsTownDataset;

    public function test_a_name_gives_the_town_id_with_zip_town_and_canton(): void
    {
        $this->logInAs(AdminRole::Editor);

        $options = $this->lookup('kriens');

        self::assertResponseIsSuccessful();
        self::assertSame(['value' => $this->townId('Kriens'), 'label' => '6010 Kriens', 'detail' => 'Luzern'], $options[0]);
    }

    public function test_a_zip_finds_its_town(): void
    {
        $this->logInAs(AdminRole::Editor);

        self::assertSame('8706 Meilen', $this->lookup('8706')[0]['label']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unusable(): iterable
    {
        yield 'no q' => [''];
        yield 'array' => ['?q[]=kriens'];
        yield 'invalid UTF-8' => ['?q=%ff%fe'];
        yield 'NUL' => ['?q=kri%00ens'];
        yield 'one letter' => ['?q=%20k%20'];
    }

    #[DataProvider('unusable')]
    public function test_an_unusable_query_gives_no_options(string $query): void
    {
        $this->logInAs(AdminRole::Editor);

        $this->client->request('GET', '/admin/api/cms/regionen/orte'.$query);

        self::assertResponseIsSuccessful();
        self::assertSame('{"options":[]}', $this->client->getResponse()->getContent());
    }

    public function test_an_anonymous_visitor_gets_a_json_401(): void
    {
        $this->client->request('GET', '/admin/api/cms/regionen/orte?q=kriens');

        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('Content-Type', 'application/json');
    }

    private function townId(string $name): string
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $id = $connection->fetchOne('SELECT id FROM towns WHERE name = :name', ['name' => $name]);
        self::assertIsString($id);

        return $id;
    }

    /**
     * @return list<array{value: string, label: string, detail: string}>
     */
    private function lookup(string $q): array
    {
        $this->client->request('GET', '/admin/api/cms/regionen/orte?q='.rawurlencode($q));
        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertIsArray($body['options']);
        $options = [];
        foreach ($body['options'] as $option) {
            self::assertIsArray($option);
            self::assertIsString($option['value']);
            self::assertIsString($option['label']);
            self::assertIsString($option['detail']);
            $options[] = ['value' => $option['value'], 'label' => $option['label'], 'detail' => $option['detail']];
        }

        return $options;
    }
}
