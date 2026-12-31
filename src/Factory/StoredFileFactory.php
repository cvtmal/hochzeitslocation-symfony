<?php

declare(strict_types=1);

namespace App\Factory;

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
