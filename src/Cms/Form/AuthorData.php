<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\Command\SaveAuthor;
use App\Cms\ReadModel\AuthorEditorRow;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The author editor's input (#80). The form checks shape and length (P1); the slug's form, the
 * link's scheme and a readable photo are `SaveAuthorHandler`'s, whose `InvalidAuthor` names the
 * field. A new author carries the token `0`, which the command never sends.
 */
final class AuthorData
{
    use CarriesLoadedAt;

    public const int SLUG_MAX = 64;
    public const int NAME_MAX = 120;
    public const int ROLE_MAX = 120;
    public const int BIO_MAX = 5000;
    public const int LINK_MAX = 255;

    #[Assert\NotBlank(message: 'cms.author.slug.required')]
    #[Assert\Length(max: self::SLUG_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $slug = null;

    #[Assert\NotBlank(message: 'cms.author.name.required')]
    #[Assert\Length(max: self::NAME_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $name = null;

    #[Assert\Length(max: self::ROLE_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $role = null;

    #[Assert\Length(max: self::BIO_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $bio = null;

    #[Assert\Length(max: self::LINK_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $linkUrl = null;

    /** The full address: `AuthorType` turns a name or another form of the address into it. */
    #[Assert\Length(max: self::LINK_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $instagram = null;

    /** Checked by `AuthorType`'s `Image` constraint; its client name made safe there (SafeClientName). */
    public ?UploadedFile $photo = null;

    public bool $removePhoto = false;

    public static function fromRow(?AuthorEditorRow $row): self
    {
        $data = new self();
        $data->loadedAt = $row->loadedAt ?? '0';
        if (null === $row) {
            return $data;
        }
        $data->slug = $row->slug;
        $data->name = $row->name;
        $data->role = $row->role;
        $data->bio = $row->bio;
        $data->linkUrl = $row->linkUrl;
        $data->instagram = $row->instagram;

        return $data;
    }

    /**
     * Whether saving would change anything against `$loaded`: a text field, a new photo, or the
     * removal of a photo that exists.
     */
    public function changes(self $loaded, bool $hasPhoto): bool
    {
        $texts = array_diff(ChangedFields::between($loaded, $this), ['photo', 'removePhoto']);

        return [] !== $texts || null !== $this->photo || ($this->removePhoto && $hasPhoto);
    }

    /**
     * Call only after the form validated.
     */
    public function toCommand(?string $id): SaveAuthor
    {
        return new SaveAuthor(
            $id,
            (string) $this->slug,
            (string) $this->name,
            $this->role,
            $this->bio,
            $this->linkUrl,
            $this->photo?->getPathname(),
            $this->photo?->getMimeType(),
            $this->removePhoto,
            null === $id ? null : $this->token(),
            $this->instagram,
        );
    }
}
