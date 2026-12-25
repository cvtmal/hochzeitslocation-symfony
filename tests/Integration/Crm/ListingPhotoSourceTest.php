<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Crm\ListingPhotoSource;
use App\Crm\ValueObject\ListingPhotoCandidate;
use App\Tests\Support\Crm\ListingPhotoResponses;
use App\Tests\Support\Http\WixImageResponses;
use App\Tests\Support\Media\MediaFiles;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Google's photos of a place over the test transport: which candidates are kept, and that a download is
 * complete or absent. No request leaves the container.
 */
final class ListingPhotoSourceTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private const string PLACE = 'ChIJTESTPLACE0000001';

    private string $directory;
    private WixImageResponses $transport;
    private ListingPhotoSource $source;

    protected function setUp(): void
    {
        self::bootKernel();
        self::mockTime('2026-12-25 12:00:00');
        $this->directory = \dirname(__DIR__, 3).'/var/test-listing-photos-'.uniqid();
        $transport = self::getContainer()->get(WixImageResponses::class);
        $source = self::getContainer()->get(ListingPhotoSource::class);
        \assert($transport instanceof WixImageResponses && $source instanceof ListingPhotoSource);
        $this->transport = $transport;
        $this->source = $source;
    }

    protected function tearDown(): void
    {
        MediaFiles::removeDirectory($this->directory);
        parent::tearDown();
    }

    public function test_candidates_are_landscape_wide_enough_and_at_most_five_in_googles_order(): void
    {
        $details = new MockResponse(json_encode(['photos' => [
            ListingPhotoResponses::photo(self::PLACE, 0, 1600, 2400), // portrait
            ListingPhotoResponses::photo(self::PLACE, 1, 1199, 800),  // too narrow
            ListingPhotoResponses::photo(self::PLACE, 2),
            ['name' => 'places/'.self::PLACE.'/../../secret', 'widthPx' => 2400, 'heightPx' => 1600], // not a photo name
            ListingPhotoResponses::photo(self::PLACE, 4, 1200, 1200), // square counts as landscape
            ListingPhotoResponses::photo(self::PLACE, 5),
            ListingPhotoResponses::photo(self::PLACE, 6),
            ListingPhotoResponses::photo(self::PLACE, 7),
            ListingPhotoResponses::photo(self::PLACE, 8),
        ]], \JSON_THROW_ON_ERROR));
        $this->transport->url(ListingPhotoResponses::detailsUrl(self::PLACE), $details);

        $candidates = $this->source->candidates(self::PLACE);

        self::assertSame([2, 4, 5, 6, 7], array_map(static fn (ListingPhotoCandidate $candidate): int => $candidate->index, $candidates));
        self::assertSame(['Erfundene Fotografin 2', 'https://maps.example.test/contrib/2', 'https://maps.example.test/photo/2'], [$candidates[0]->author, $candidates[0]->authorUri, $candidates[0]->sourceUri]);
        self::assertNull($candidates[0]->file);
        $headers = $details->getRequestOptions()['normalized_headers'];
        self::assertSame(['X-Goog-Api-Key: test-places-key'], $headers['x-goog-api-key']);
        self::assertSame(['X-Goog-FieldMask: photos'], $headers['x-goog-fieldmask']);
    }

    public function test_a_place_without_photos_has_no_candidates_and_a_bad_id_makes_no_request(): void
    {
        $this->transport->url(ListingPhotoResponses::detailsUrl(self::PLACE), new MockResponse('{}'));
        self::assertSame([], $this->source->candidates(self::PLACE));

        try {
            $this->source->candidates('../other');
            self::fail('Not a place ID.');
        } catch (\InvalidArgumentException) {
            self::assertCount(1, $this->transport->requested());
        }
    }

    public function test_a_download_asks_for_the_images_address_and_keeps_the_file(): void
    {
        $bytes = ListingPhotoResponses::jpeg();
        ListingPhotoResponses::image($this->transport, self::PLACE, 3, $bytes);

        $file = $this->source->download($this->candidate(3), $this->directory);

        self::assertSame('3.jpg', $file);
        self::assertSame($bytes, file_get_contents($this->directory.'/3.jpg'));
        self::assertSame([ListingPhotoResponses::mediaUrl(self::PLACE, 3), ListingPhotoResponses::IMAGE_HOST.self::PLACE.'-3'], $this->transport->requested());
        self::assertSame([], glob($this->directory.'/*.part'));
    }

    public function test_a_png_keeps_its_type(): void
    {
        $image = imagecreatetruecolor(1300, 900);
        ob_start();
        imagepng($image);
        ListingPhotoResponses::image($this->transport, self::PLACE, 1, (string) ob_get_clean(), 'image/png');

        self::assertSame('1.png', $this->source->download($this->candidate(1), $this->directory));
    }

    public function test_an_address_on_a_foreign_host_is_never_fetched(): void
    {
        ListingPhotoResponses::image($this->transport, self::PLACE, 3, ListingPhotoResponses::jpeg(), 'image/jpeg', 'https://googleusercontent.com.example.test/x');

        self::assertNull($this->source->download($this->candidate(3), $this->directory));
        self::assertSame([ListingPhotoResponses::mediaUrl(self::PLACE, 3)], $this->transport->requested());
        self::assertSame([], glob($this->directory.'/*'));
    }

    public function test_a_failed_an_oversized_a_short_or_a_non_image_download_leaves_nothing(): void
    {
        $uri = ListingPhotoResponses::IMAGE_HOST.'x';
        $media = static fn (): MockResponse => new MockResponse(json_encode(['photoUri' => $uri], \JSON_THROW_ON_ERROR));
        $bytes = ListingPhotoResponses::jpeg();
        $answers = [
            'a 500' => new MockResponse('', ['http_code' => 500]),
            'too large' => new MockResponse($bytes, ['response_headers' => ['content-type' => 'image/jpeg', 'content-length' => (string) (ListingPhotoSource::MAX_BYTES + 1)]]),
            'not an image type' => new MockResponse('<html>', ['response_headers' => ['content-type' => 'text/html']]),
            'bytes that are no image' => new MockResponse('kein Bild', ['response_headers' => ['content-type' => 'image/jpeg', 'content-length' => '9']]),
        ];

        foreach ($answers as $case => $answer) {
            $this->transport->url(ListingPhotoResponses::mediaUrl(self::PLACE, 3), $media());
            $this->transport->url($uri, $answer);

            self::assertNull($this->source->download($this->candidate(3), $this->directory), $case);
            self::assertSame([], glob($this->directory.'/*') ?: [], $case);
        }

        $this->transport->url(ListingPhotoResponses::mediaUrl(self::PLACE, 3), new MockResponse('', ['http_code' => 403]));
        self::assertNull($this->source->download($this->candidate(3), $this->directory));
    }

    private function candidate(int $index): ListingPhotoCandidate
    {
        return new ListingPhotoCandidate($index, ListingPhotoResponses::photoName(self::PLACE, $index), 2400, 1600, '', '', '');
    }
}
