<?php

declare(strict_types=1);

namespace App\Factory;

use App\Contributions\Entity\Invitation;
use App\Contributions\Entity\StoredFile;
use App\Contributions\ValueObject\FileKind;
use App\Shared\Uid\EntityId;
use Symfony\Component\Clock\Clock;
use Zenstruck\Foundry\Object\Instantiator;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * The row of a photo of 1 MB on a begun invitation, without any bytes on disk (those come with the command
 * `StoreFiles`). The clock follows `mockTime()`.
 *
 * @extends PersistentObjectFactory<StoredFile>
 */
final class StoredFileFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return StoredFile::class;
    }

    /**
     * A video of which `$received` bytes have arrived; it is complete when that is its size.
     */
    public function video(int $size, int $received): static
    {
        return $this->with(['originalName' => 'Film.mp4', 'size' => $size])->instantiateWith(static function (array $attributes) use ($received): StoredFile {
            \assert(\is_string($attributes['id']) && $attributes['invitation'] instanceof Invitation && \is_string($attributes['originalName'])
                && \is_int($attributes['size']) && $attributes['at'] instanceof \DateTimeImmutable);
            $file = StoredFile::announceVideo($attributes['id'], $attributes['invitation'], $attributes['originalName'], $attributes['size'], $attributes['at']);
            if ($received > 0) {
                $file->identify('video/mp4', $attributes['id'].'.mp4');
                $file->receive($received, $attributes['at']);
            }

            return $file;
        });
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(Instantiator::namedConstructor('create'));
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        $id = EntityId::generate();

        return [
            'id' => $id,
            'invitation' => InvitationFactory::new()->started(),
            'kind' => FileKind::Photo,
            'originalName' => 'Foto.jpg',
            'storedName' => $id.'.jpg',
            'size' => 1_000_000,
            'mimeType' => 'image/jpeg',
            'at' => Clock::get()->now(),
        ];
    }
}
