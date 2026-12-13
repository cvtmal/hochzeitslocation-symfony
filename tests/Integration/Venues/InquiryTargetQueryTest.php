<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Shared\Translation\TranslationJoin;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Integration\Search\ListingQueryTest;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Entity\Venue;
use App\Venues\ReadModel\InquiryTargetQuery;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

final class InquiryTargetQueryTest extends KernelTestCase
{
    use Factories;
    use ImportsTownDataset;

    private EntityManagerInterface $em;
    private Connection $connection;
    private InquiryTargetQuery $query;

    protected function setUp(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();
        $locale = ListingQueryTest::enabledLocale();
        $this->query = new InquiryTargetQuery($this->connection, new TranslationJoin($locale), $locale);
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_a_published_venue_with_an_inquiry_address_accepts_inquiries(): void
    {
        $venue = $this->venueWithInquiryEmail('seehaus-anfrage', 'Seehaus Anfrage');

        $targets = $this->query->byNumbers([$venue->number()], 'de');

        self::assertArrayHasKey($venue->number(), $targets);
        $target = $targets[$venue->number()];
        self::assertSame($venue->number(), $target->number);
        self::assertSame($venue->id(), $target->id);
        self::assertSame('seehaus-anfrage', $target->slug);
        self::assertSame('Seehaus Anfrage', $target->name);
        self::assertTrue($target->acceptsInquiries);
    }

    public function test_a_published_venue_without_an_inquiry_address_does_not_accept_inquiries(): void
    {
        $venue = DetailVenues::minimal('gartenhaus-ohne-mail');

        $targets = $this->query->byNumbers([$venue->number()], 'de');

        self::assertArrayHasKey($venue->number(), $targets);
        self::assertFalse($targets[$venue->number()]->acceptsInquiries);
    }

    public function test_an_unpublished_venue_is_absent(): void
    {
        $venue = $this->venueWithInquiryEmail('seehaus-versteckt', 'Seehaus Versteckt');
        $venue->unpublish();
        $this->em->flush();

        self::assertSame([], $this->query->byNumbers([$venue->number()], 'de'));
    }

    public function test_an_unknown_number_is_absent(): void
    {
        $venue = $this->venueWithInquiryEmail('seehaus-bekannt', 'Seehaus Bekannt');

        $targets = $this->query->byNumbers([999999999, $venue->number()], 'de');

        self::assertSame([$venue->number()], array_keys($targets));
    }

    public function test_the_result_is_keyed_by_number_in_the_order_of_the_input(): void
    {
        $first = $this->venueWithInquiryEmail('seehaus-eins', 'Seehaus Eins');
        $second = DetailVenues::minimal('gartenhaus-zwei');
        $third = $this->venueWithInquiryEmail('seehaus-drei', 'Seehaus Drei');

        $order = [$third->number(), $first->number(), $second->number()];
        $targets = $this->query->byNumbers($order, 'de');

        self::assertSame($order, array_keys($targets));
    }

    public function test_an_empty_list_returns_nothing(): void
    {
        self::assertSame([], $this->query->byNumbers([], 'de'));
    }

    private function venueWithInquiryEmail(string $slug, string $name): Venue
    {
        $venue = DetailVenues::minimal($slug, $name);
        $venue->changeContact(null, 'anfrage@'.$slug.'.example.ch', null, null);
        $this->em->flush();

        return $venue;
    }
}
