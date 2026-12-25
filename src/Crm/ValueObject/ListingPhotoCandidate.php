<?php

declare(strict_types=1);

namespace App\Crm\ValueObject;

/**
 * One photo Google lists for a place, as `ListingPhotoSource` keeps it in the private cache: where it was
 * in Google's order, its resource name, its size, who uploaded it and Google's link to it. `file` is the
 * downloaded original's name in the venue's cache folder, null while the download has not succeeded.
 * Author and link reach the owner's private report only, never the site.
 */
final readonly class ListingPhotoCandidate
{
    public function __construct(
        public int $index,
        public string $name,
        public int $width,
        public int $height,
        public string $author,
        public string $authorUri,
        public string $sourceUri,
        public ?string $file = null,
    ) {
    }

    public function withFile(?string $file): self
    {
        return new self($this->index, $this->name, $this->width, $this->height, $this->author, $this->authorUri, $this->sourceUri, $file);
    }

    /**
     * @return array<string, int|string|null>
     */
    public function toArray(): array
    {
        return ['index' => $this->index, 'name' => $this->name, 'width' => $this->width, 'height' => $this->height, 'author' => $this->author, 'authorUri' => $this->authorUri, 'sourceUri' => $this->sourceUri, 'file' => $this->file];
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        if (!\is_int($data['index'] ?? null) || !\is_string($data['name'] ?? null) || !\is_int($data['width'] ?? null) || !\is_int($data['height'] ?? null)) {
            return null;
        }

        return new self(
            $data['index'],
            $data['name'],
            $data['width'],
            $data['height'],
            \is_string($data['author'] ?? null) ? $data['author'] : '',
            \is_string($data['authorUri'] ?? null) ? $data['authorUri'] : '',
            \is_string($data['sourceUri'] ?? null) ? $data['sourceUri'] : '',
            \is_string($data['file'] ?? null) ? $data['file'] : null,
        );
    }
}
