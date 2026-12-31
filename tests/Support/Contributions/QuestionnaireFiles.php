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
 * Files for the uploads of the questionnaire (#102, #105).
 */
final class QuestionnaireFiles
{
    /**
     * finfo sees `image/heic`, gd and getimagesize() read nothing, as with an iPhone's photo.
     */
    public static function heic(): string
    {
        return self::box('ftyp', "heic\0\0\0\0mif1heic").self::box('mdat', 'no picture');
    }

    /**
     * The first bytes of a video as finfo needs them, here and in the three below; nothing can play them.
     */
    public static function mp4(): string
    {
        return self::box('ftyp', "isom\0\0\2\0isomiso2avc1mp41");
    }

    public static function mov(): string
    {
        return self::box('ftyp', "qt  \0\0\2\0qt  ").self::box('wide', '');
    }

    public static function webm(): string
    {
        return "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\xF7\x81\x01\x42\xF2\x81\x04\x42\xF3\x81\x08\x42\x82\x84webm\x42\x87\x81\x04\x42\x85\x81\x02";
    }

    /**
     * Matroska, which is not accepted.
     */
    public static function mkv(): string
    {
        return "\x1A\x45\xDF\xA3\x93\x42\x82\x88matroska\x42\x87\x81\x04\x42\x85\x81\x02";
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

    private static function box(string $type, string $data): string
    {
        return pack('N', 8 + \strlen($data)).$type.$data;
    }
}
