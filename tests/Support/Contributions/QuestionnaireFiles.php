<?php

declare(strict_types=1);

namespace App\Tests\Support\Contributions;

use App\Contributions\Command\StoreFiles;
use App\Contributions\ValueObject\FileKind;
use App\Contributions\ValueObject\IncomingFile;
use Doctrine\DBAL\Connection;
use Psr\Container\ContainerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Files for the uploads of the questionnaire (#102).
 */
final class QuestionnaireFiles
{
    /**
     * finfo sees `image/heic`, gd and getimagesize() read nothing, as with an iPhone's photo.
     */
    public static function heic(): string
    {
        $box = static fn (string $type, string $data): string => pack('N', 8 + \strlen($data)).$type.$data;

        return $box('ftyp', "heic\0\0\0\0mif1heic").$box('mdat', 'no picture');
    }

    /**
     * Stores a file through the command, as an upload does.
     *
     * @param ContainerInterface $container the test's
     *
     * @return string its id
     */
    public static function store(ContainerInterface $container, string $invitationId, string $name, string $bytes, string $mimeType = 'image/jpeg', FileKind $kind = FileKind::Photo): string
    {
        $bus = $container->get(MessageBusInterface::class);
        $connection = $container->get(Connection::class);
        $path = tempnam(sys_get_temp_dir(), 'questionnaire-file-');
        \assert($bus instanceof MessageBusInterface && $connection instanceof Connection && false !== $path);
        file_put_contents($path, $bytes);
        try {
            $bus->dispatch(new StoreFiles($invitationId, $kind, [new IncomingFile($path, $name, $mimeType, \strlen($bytes))]));
        } finally {
            unlink($path);
        }

        $id = $connection->fetchOne('SELECT id FROM contribution_files WHERE invitation_id = ? AND original_name = ? ORDER BY created_at DESC, id DESC', [$invitationId, $name]);
        \assert(\is_string($id));

        return $id;
    }
}
