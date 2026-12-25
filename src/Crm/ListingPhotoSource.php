<?php

declare(strict_types=1);

namespace App\Crm;

use App\Crm\ValueObject\ListingPhotoCandidate;
use App\Venues\ValueObject\GooglePlaceId;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Google's photos of a place for `app:crm:download-listing-photos` (owner decisions O-2 and O-5: one Google
 * photo per listing, downloaded once and served from our server; the owner clears the permission).
 *
 * `candidates()` is one Place Details (New) call with the field mask `photos`, the "IDs Only" SKU, which
 * costs nothing. `download()` is one Place Photo call (billed per photo) at MAX_WIDTH_PX. One request at a
 * time, with a pause after each.
 *
 * Nothing here trusts a URL it was handed: the photo's resource name is checked before it becomes part of
 * a path, the media call asks for the image's address instead of following a redirect, and that address
 * must lie on Google's image host. A file is complete or absent: the body goes to `.part`, is checked
 * (status, type, size, decodable) and only then renamed, the pattern of `Venues\WixPhotoCache`. The key
 * and the URLs never reach a log, a message or a file.
 */
final class ListingPhotoSource
{
    public const string API = 'https://places.googleapis.com/v1/';
    public const string IMAGE_HOST_SUFFIX = '.googleusercontent.com';

    /** Narrower photos would be enlarged on a card's largest variant. */
    public const int MIN_WIDTH = 1200;
    public const int MAX_CANDIDATES = 5;
    public const int MAX_WIDTH_PX = 2048;
    public const int MAX_BYTES = 15 * 1024 * 1024;

    private const string NAME_PATTERN = '~\Aplaces/[A-Za-z0-9_-]{10,255}/photos/[A-Za-z0-9_-]{10,1000}\z~';
    private const array EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    private const float PAUSE_SECONDS = 0.2;
    private const int HTTP_OK = 200;

    public function __construct(
        private readonly HttpClientInterface $client,
        private readonly ClockInterface $clock,
        private readonly string $apiKey,
    ) {
    }

    public function hasKey(): bool
    {
        return '' !== $this->apiKey;
    }

    /**
     * Up to MAX_CANDIDATES photos in Google's order, without portrait photos and those narrower than
     * MIN_WIDTH. Google does not say what a photo shows.
     *
     * @return list<ListingPhotoCandidate>
     *
     * @throws ExceptionInterface        on a transport error or a status other than 200
     * @throws \InvalidArgumentException for a value that is no place ID, before any request
     */
    public function candidates(string $placeId): array
    {
        if (1 !== preg_match(GooglePlaceId::PATTERN, $placeId)) {
            throw new \InvalidArgumentException('Not a Google place ID.');
        }

        try {
            $data = $this->client->request('GET', self::API.'places/'.$placeId, [
                'headers' => ['X-Goog-Api-Key' => $this->apiKey, 'X-Goog-FieldMask' => 'photos'],
                'max_redirects' => 0,
            ])->toArray();
        } finally {
            $this->clock->sleep(self::PAUSE_SECONDS);
        }

        $candidates = [];
        foreach (\is_array($data['photos'] ?? null) ? array_values($data['photos']) : [] as $index => $photo) {
            if (\count($candidates) >= self::MAX_CANDIDATES) {
                break;
            }
            $name = \is_array($photo) ? $photo['name'] ?? null : null;
            $width = \is_array($photo) ? $photo['widthPx'] ?? null : null;
            $height = \is_array($photo) ? $photo['heightPx'] ?? null : null;
            if (!\is_array($photo) || !\is_string($name) || 1 !== preg_match(self::NAME_PATTERN, $name) || !\is_int($width) || !\is_int($height)) {
                continue;
            }
            if ($height > $width || $width < self::MIN_WIDTH) {
                continue;
            }
            $author = \is_array($photo['authorAttributions'][0] ?? null) ? $photo['authorAttributions'][0] : [];
            $candidates[] = new ListingPhotoCandidate(
                $index,
                $name,
                $width,
                $height,
                \is_string($author['displayName'] ?? null) ? $author['displayName'] : '',
                \is_string($author['uri'] ?? null) ? $author['uri'] : '',
                \is_string($photo['googleMapsUri'] ?? null) ? $photo['googleMapsUri'] : '',
            );
        }

        return $candidates;
    }

    /**
     * Downloads the photo to `<directory>/<index>.<ext>` and answers the file's name, or null when it
     * failed (transport error, another status, a foreign host, not an image, too large, a short body),
     * with nothing left behind.
     */
    public function download(ListingPhotoCandidate $candidate, string $directory): ?string
    {
        if (1 !== preg_match(self::NAME_PATTERN, $candidate->name)) {
            return null;
        }
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException(\sprintf('Cannot create "%s".', $directory));
        }
        $part = $directory.'/'.$candidate->index.'.part';

        try {
            $extension = $this->fetch($candidate->name, $part);
            if (null === $extension || !rename($part, $directory.'/'.$candidate->index.'.'.$extension)) {
                return null;
            }

            return $candidate->index.'.'.$extension;
        } catch (ExceptionInterface) {
            return null;
        } finally {
            @unlink($part);
            $this->clock->sleep(self::PAUSE_SECONDS);
        }
    }

    /**
     * @throws ExceptionInterface
     */
    private function fetch(string $name, string $part): ?string
    {
        $media = $this->client->request('GET', self::API.$name.'/media', [
            'headers' => ['X-Goog-Api-Key' => $this->apiKey],
            'query' => ['maxWidthPx' => self::MAX_WIDTH_PX, 'skipHttpRedirect' => 'true'],
            'max_redirects' => 0,
        ]);
        if (self::HTTP_OK !== $media->getStatusCode()) {
            return null;
        }
        $uri = $media->toArray(false)['photoUri'] ?? null;
        $host = \is_string($uri) ? parse_url($uri, \PHP_URL_HOST) : null;
        if (!\is_string($uri) || !\is_string($host) || 'https' !== parse_url($uri, \PHP_URL_SCHEME) || !str_ends_with(strtolower($host), self::IMAGE_HOST_SUFFIX)) {
            return null;
        }

        // No key here: the address is the image's own, on Google's image host.
        $response = $this->client->request('GET', $uri, ['max_redirects' => 0]);
        if (self::HTTP_OK !== $response->getStatusCode()) {
            $response->cancel();

            return null;
        }
        $headers = $response->getHeaders(false);
        $extension = self::EXTENSIONS[strtolower(trim(explode(';', $headers['content-type'][0] ?? '')[0]))] ?? null;
        $length = $headers['content-length'][0] ?? null;
        if (null === $extension || (null !== $length && (int) $length > self::MAX_BYTES)) {
            $response->cancel();

            return null;
        }

        $handle = fopen($part, 'w');
        if (false === $handle) {
            return null;
        }
        try {
            $written = 0;
            foreach ($this->client->stream($response) as $chunk) {
                $written += (int) fwrite($handle, $chunk->getContent());
                if ($written > self::MAX_BYTES) {
                    $response->cancel();

                    return null;
                }
            }
        } finally {
            fclose($handle);
        }
        // gd decodes a truncated JPEG without complaint, so the length is checked first.
        if (0 === $written || (null !== $length && (int) $length !== $written) || false === @getimagesize($part)) {
            return null;
        }

        return $extension;
    }
}
