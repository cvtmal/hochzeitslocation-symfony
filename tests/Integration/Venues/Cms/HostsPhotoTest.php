<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues\Cms;

use App\Factory\VenueFactory;
use App\Media\Exception\UnreadableImage;
use App\Venues\Command\RemoveVenueHostsPhoto;
use App\Venues\Command\ReplaceVenueHostsPhoto;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * ReplaceVenueHostsPhoto and RemoveVenueHostsPhoto (#96).
 */
final class HostsPhotoTest extends KernelTestCase
{
    use Factories;
    use HandlesVenueMedia;

    public function test_an_upload_stores_the_original_and_publishes_the_variants(): void
    {
        $number = VenueFactory::createOne()->number();

        $this->replace($number, $source = $this->upload());

        $stored = $this->stored($number);
        self::assertSame('cms/'.$number.'/hosts/'.hash_file('sha256', $source).'.jpg', $stored['original']);
        self::assertFileExists($this->paths->original((string) $stored['original']));
        self::assertNotSame([], $this->variants($number, (string) $stored['id']));
        self::assertTrue($this->cmsEdited($number));
        self::assertSame(0, $this->purger()->listings, 'no card shows this photo');
        self::assertSame([], $this->scope((string) $this->connection->fetchOne('SELECT id FROM venues WHERE number = ?', [$number])), 'it is no gallery photo');
    }

    public function test_a_new_file_replaces_the_old_one_with_its_files_and_gets_new_urls(): void
    {
        $number = VenueFactory::createOne()->number();
        $this->replace($number, $this->upload());
        $old = $this->stored($number);

        $this->replace($number, $this->upload());

        $new = $this->stored($number);
        self::assertNotSame($old['id'], $new['id']);
        self::assertSame([], $this->variants($number, (string) $old['id']));
        self::assertFileDoesNotExist($this->paths->original((string) $old['original']));
        self::assertNotSame([], $this->variants($number, (string) $new['id']));
        self::assertFileExists($this->paths->original((string) $new['original']));
    }

    public function test_the_same_file_again_writes_nothing(): void
    {
        $number = VenueFactory::createOne()->number();
        $this->replace($number, $source = $this->upload());
        $before = $this->stored($number);

        $this->replace($number, $source);

        self::assertSame($before, $this->stored($number));
        self::assertNotSame([], $this->variants($number, (string) $before['id']));
        self::assertFileExists($this->paths->original((string) $before['original']));
    }

    public function test_removing_deletes_the_files_and_removing_nothing_is_no_edit(): void
    {
        $number = VenueFactory::createOne()->number();
        $this->dispatch(new RemoveVenueHostsPhoto($number));
        self::assertFalse($this->cmsEdited($number));
        $this->replace($number, $this->upload());
        $old = $this->stored($number);

        $this->dispatch(new RemoveVenueHostsPhoto($number));

        self::assertSame(['id' => null, 'original' => null], $this->stored($number));
        self::assertSame([], $this->variants($number, (string) $old['id']));
        self::assertFileDoesNotExist($this->paths->original((string) $old['original']));
    }

    public function test_an_original_another_venue_uses_stays(): void
    {
        $number = VenueFactory::createOne()->number();
        $other = VenueFactory::createOne()->number();
        $this->replace($number, $this->upload());
        $original = (string) $this->stored($number)['original'];
        $this->connection->executeStatement(
            'UPDATE venues SET hosts_photo = s.hosts_photo, hosts_photo_original = s.hosts_photo_original FROM venues s WHERE s.number = ? AND venues.number = ?',
            [$number, $other],
        );

        $this->dispatch(new RemoveVenueHostsPhoto($number));

        self::assertFileExists($this->paths->original($original));
    }

    public function test_an_unreadable_image_leaves_nothing(): void
    {
        $number = VenueFactory::createOne()->number();

        self::assertInstanceOf(UnreadableImage::class, $this->failure(new ReplaceVenueHostsPhoto($number, $this->upload('kein Bild'), 'jpg')));

        self::assertSame(['id' => null, 'original' => null], $this->stored($number));
        self::assertDirectoryDoesNotExist($this->paths->original('cms/'.$number.'/hosts'));
        self::assertSame([], glob($this->paths->photoDirectory($number).'/*') ?: []);
    }

    private function replace(int $number, string $source): void
    {
        $this->dispatch(new ReplaceVenueHostsPhoto($number, $source, 'jpg'));
        $this->em->clear();
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(int $number): array
    {
        $row = $this->connection->fetchAssociative("SELECT hosts_photo->>'id' AS id, hosts_photo_original AS original FROM venues WHERE number = ?", [$number]);
        self::assertIsArray($row);

        return $row;
    }

    /**
     * @return list<string>
     */
    private function variants(int $number, string $id): array
    {
        return glob($this->paths->photoDirectory($number).'/'.$id.'-*') ?: [];
    }
}
