<?php

declare(strict_types=1);

namespace App\Tests\Integration\Portal;

use App\Media\MediaPaths;
use App\Media\ValueObject\ImageFormat;
use App\Portal\Command\SubmitPartner;
use App\Portal\Exception\InvalidPartnerLogo;
use App\Portal\ValueObject\PartnerCategory;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Media\MediaFiles;
use App\Tests\Support\Media\TestImages;
use App\Venues\ValueObject\VenueKind;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * SubmitPartner (#84): the row, the logo's original and its S9 variants.
 */
final class SubmitPartnerTest extends KernelTestCase
{
    use RollsBackDatabase {
        setUp as private openTransaction;
        tearDown as private rollBack;
    }

    private MediaPaths $paths;
    private string $upload;

    protected function setUp(): void
    {
        $this->openTransaction();
        $paths = self::getContainer()->get(MediaPaths::class);
        self::assertInstanceOf(MediaPaths::class, $paths);
        $this->paths = $paths;
        $this->upload = (string) tempnam(sys_get_temp_dir(), 'partner-logo-');
    }

    protected function tearDown(): void
    {
        @unlink($this->upload);
        MediaFiles::removeDirectory($this->paths->mediaRoot().'/partners');
        MediaFiles::removeDirectory($this->paths->partnerLogoDirectory());
        $this->rollBack();
    }

    public function test_a_service_is_stored_submitted_with_its_logo_and_variants(): void
    {
        file_put_contents($this->upload, TestImages::jpeg(800, 400));
        $regionId = $this->connection->fetchOne("SELECT id FROM regions WHERE slug = 'zuerich'");
        self::assertIsString($regionId);

        $id = $this->submit(PartnerCategory::Fotograf, null, $regionId, 'image/jpeg');

        $row = $this->connection->fetchAssociative('SELECT * FROM partner_submissions WHERE id = ?', [$id]);
        self::assertIsArray($row);
        self::assertSame('submitted', $row['status']);
        self::assertSame('fotograf', $row['category']);
        self::assertNull($row['venue_kind']);
        self::assertSame($regionId, $row['region_id']);
        self::assertSame('jpg', $row['logo_extension']);
        self::assertSame('Foto Muster', $row['name']);
        self::assertSame('https://foto-muster.ch', $row['website']);
        self::assertNotNull($row['submitted_at']);
        $logo = json_decode((string) $row['logo'], true);
        self::assertIsArray($logo);
        self::assertSame(800, $logo['width']);
        self::assertSame([360, 640], $logo['variants']['widths']);

        self::assertFileExists($this->paths->partnerLogoOriginal($id, 'jpg'));
        self::assertFileExists($this->paths->publicDirectory().substr(MediaPaths::partnerLogoUrl($id, 360, ImageFormat::Jpeg), \strlen(MediaPaths::URL_PREFIX)));
        self::assertFileExists($this->paths->partnerLogoDirectory().'/'.$id.'-360.jpg');
    }

    public function test_a_location_stores_its_kind(): void
    {
        file_put_contents($this->upload, TestImages::jpeg(400, 200));

        $id = $this->submit(PartnerCategory::Location, VenueKind::Castle, null, 'image/jpeg');

        $row = $this->connection->fetchAssociative('SELECT category, venue_kind, region_id FROM partner_submissions WHERE id = ?', [$id]);
        self::assertSame(['category' => 'location', 'venue_kind' => 'castle', 'region_id' => null], $row);
    }

    public function test_an_svg_is_refused_and_nothing_is_written(): void
    {
        file_put_contents($this->upload, '<svg xmlns="http://www.w3.org/2000/svg"/>');

        try {
            $this->submit(PartnerCategory::Floristik, null, null, 'image/svg+xml');
            self::fail('An SVG logo was accepted.');
        } catch (HandlerFailedException $failure) {
            self::assertInstanceOf(InvalidPartnerLogo::class, $failure->getPrevious());
        }

        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM partner_submissions'));
        self::assertDirectoryDoesNotExist($this->paths->mediaRoot().'/partners');
    }

    public function test_an_undecodable_logo_leaves_no_original(): void
    {
        file_put_contents($this->upload, TestImages::pngHeaderOnly(100, 50));

        try {
            $this->submit(PartnerCategory::Catering, null, null, 'image/png');
            self::fail('An undecodable logo was accepted.');
        } catch (HandlerFailedException) {
        }

        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM partner_submissions'));
        self::assertSame([], glob($this->paths->mediaRoot().'/partners/*') ?: []);
    }

    private function submit(PartnerCategory $category, ?VenueKind $kind, ?string $regionId, string $mime): string
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        $id = $bus->dispatch(new SubmitPartner('Foto Muster', 'https://foto-muster.ch', 'hallo@foto-muster.ch', $category, $kind, $regionId, $this->upload, $mime))
            ->last(HandledStamp::class)?->getResult();
        self::assertIsString($id);

        return $id;
    }
}
