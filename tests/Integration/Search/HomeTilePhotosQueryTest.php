<?php

declare(strict_types=1);

namespace App\Tests\Integration\Search;

use App\Factory\RoomFactory;
use App\Factory\VenueFactory;
use App\Factory\VenuePhotoFactory;
use App\Factory\VenueTranslationFactory;
use App\Search\ReadModel\HomeTilePhotosQuery;
use App\Shared\Translation\EnabledLocale;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * The photos of the home page's kind tiles (#94), under the hero photo's rule (HomeHeroQueryTest).
 * Each test runs in a rolled-back transaction.
 */
final class HomeTilePhotosQueryTest extends KernelTestCase
{
    use Factories;

    private const HASH = 'cfbf9375b66ff088996ab8a64d99552e0caac0dcd0ca86189a54e4858c8b96d1';
    private const PATH = 'cms/7/'.self::HASH.'.jpg';

    private EntityManagerInterface $em;
    private Connection $connection;

    protected function setUp(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_each_kind_gets_the_photo_of_its_hash_and_two_kinds_may_share_one(): void
    {
        $venue = $this->venue();
        $other = VenuePhotoFactory::createOne(['venue' => $venue, 'position' => 1, 'originalPath' => 'content/some-key/other.png']);
        $photo = VenuePhotoFactory::createOne(['venue' => $venue, 'position' => 2, 'originalPath' => self::PATH]);

        $photos = $this->query(['castle' => self::HASH, 'hall' => 'other', 'villa' => self::HASH])->photos();

        self::assertSame(['castle', 'hall', 'villa'], array_keys($photos));
        self::assertSame($photo->id(), $photos['castle']->photoId);
        self::assertSame($other->id(), $photos['hall']->photoId);
        self::assertSame($photo->id(), $photos['villa']->photoId);
        self::assertSame($venue->number(), $photos['castle']->venueNumber);
        self::assertTrue($photos['castle']->hasVariants());
    }

    public function test_an_unpublished_venue_a_room_photo_and_an_unknown_hash_give_no_photo(): void
    {
        $venue = $this->venue();
        VenuePhotoFactory::createOne(['venue' => $this->venue(VenueStatus::Unpublished), 'originalPath' => 'cms/8/unpublished.jpg']);
        VenuePhotoFactory::createOne(['venue' => $venue, 'room' => RoomFactory::createOne(['venue' => $venue]), 'originalPath' => 'cms/7/room.jpg']);

        self::assertSame([], $this->query(['castle' => 'unpublished', 'hall' => 'room', 'villa' => self::HASH])->photos());
    }

    public function test_no_entry_gives_no_photo(): void
    {
        VenuePhotoFactory::createOne(['venue' => $this->venue(), 'originalPath' => self::PATH]);

        self::assertSame([], $this->query([])->photos());
    }

    private function venue(VenueStatus $status = VenueStatus::Published): Venue
    {
        $venue = VenueFactory::createOne(['status' => $status]);
        VenueTranslationFactory::createOne(['venue' => $venue]);

        return $venue;
    }

    /**
     * @param array<string, string> $hashes
     */
    private function query(array $hashes): HomeTilePhotosQuery
    {
        $locale = self::getContainer()->get(EnabledLocale::class);
        self::assertInstanceOf(EnabledLocale::class, $locale);

        return new HomeTilePhotosQuery($this->connection, $locale, $hashes);
    }
}
