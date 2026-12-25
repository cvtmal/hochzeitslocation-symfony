<?php

declare(strict_types=1);

namespace App\Tests\Support\Crm;

use App\Tests\Support\Http\WixImageResponses;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Registers invented Google Places and vision-model answers on the test transport for
 * app:crm:download-listing-photos. Every place ID, photo name, author and picture is made up.
 */
final class ListingPhotoResponses
{
    public const string JUDGE_URL = 'https://api.anthropic.com/v1/messages';
    public const string IMAGE_HOST = 'https://lh3.googleusercontent.com/test/';

    private function __construct()
    {
    }

    public static function detailsUrl(string $placeId): string
    {
        return 'https://places.googleapis.com/v1/places/'.$placeId;
    }

    public static function photoName(string $placeId, int $index): string
    {
        return \sprintf('places/%s/photos/TESTPHOTO%04d', $placeId, $index);
    }

    public static function mediaUrl(string $placeId, int $index): string
    {
        return 'https://places.googleapis.com/v1/'.self::photoName($placeId, $index).'/media?maxWidthPx=2048&skipHttpRedirect=true';
    }

    /**
     * One entry of a Place Details `photos` list.
     *
     * @return array<string, mixed>
     */
    public static function photo(string $placeId, int $index, int $width = 2400, int $height = 1600): array
    {
        return [
            'name' => self::photoName($placeId, $index),
            'widthPx' => $width,
            'heightPx' => $height,
            'authorAttributions' => [['displayName' => 'Erfundene Fotografin '.$index, 'uri' => 'https://maps.example.test/contrib/'.$index]],
            'googleMapsUri' => 'https://maps.example.test/photo/'.$index,
        ];
    }

    /**
     * Place Details answers with these photos, and each photo's media call and image answer too.
     *
     * @param list<array<string, mixed>> $photos
     */
    public static function place(WixImageResponses $transport, string $placeId, array $photos, ?string $imageBytes = null): void
    {
        $transport->url(self::detailsUrl($placeId), self::json(['photos' => $photos]));
        foreach (array_keys($photos) as $index) {
            self::image($transport, $placeId, $index, $imageBytes ?? self::jpeg());
        }
    }

    public static function image(WixImageResponses $transport, string $placeId, int $index, string $bytes, string $type = 'image/jpeg', ?string $uri = null): void
    {
        $uri ??= self::IMAGE_HOST.$placeId.'-'.$index;
        $transport->url(self::mediaUrl($placeId, $index), self::json(['name' => self::photoName($placeId, $index).'/media', 'photoUri' => $uri]));
        $transport->url($uri, new MockResponse($bytes, ['response_headers' => ['content-type' => $type, 'content-length' => (string) \strlen($bytes)]]));
    }

    /**
     * The model's answers, one per picture check, in order.
     *
     * @param array{0: string, 1: bool, 2: int}|MockResponse ...$answers subject, suitable, quality, or a raw response
     */
    public static function judgements(WixImageResponses $transport, array|MockResponse ...$answers): void
    {
        $transport->url(self::JUDGE_URL, ...array_map(
            static fn (array|MockResponse $answer): MockResponse => $answer instanceof MockResponse ? $answer : self::judgement($answer[0], $answer[1], $answer[2]),
            array_values($answers),
        ));
    }

    public static function judgement(string $subject, bool $suitable, int $quality, string $stopReason = 'end_turn'): MockResponse
    {
        return self::message(json_encode(['subject' => $subject, 'suitable' => $suitable, 'quality' => $quality, 'reason' => 'Erfundene Begründung.'], \JSON_THROW_ON_ERROR), $stopReason);
    }

    public static function message(string $text, string $stopReason = 'end_turn'): MockResponse
    {
        return self::json([
            'id' => 'msg_test',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-opus-5-6',
            'content' => [['type' => 'text', 'text' => $text]],
            'stop_reason' => $stopReason,
            'stop_sequence' => null,
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
        ]);
    }

    /**
     * A landscape test picture large enough for a listing photo.
     *
     * @param int<1, max> $width
     * @param int<2, max> $height
     */
    public static function jpeg(int $width = 1500, int $height = 1000): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width, intdiv($height, 2), (int) imagecolorallocate($image, 120, 160, 210));
        imagefilledrectangle($image, 0, intdiv($height, 2), $width, $height, (int) imagecolorallocate($image, 70, 120, 60));
        ob_start();
        imagejpeg($image, null, 85);

        return (string) ob_get_clean();
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function json(array $data, int $status = 200): MockResponse
    {
        return new MockResponse(json_encode($data, \JSON_THROW_ON_ERROR), ['http_code' => $status, 'response_headers' => ['content-type' => 'application/json']]);
    }
}
