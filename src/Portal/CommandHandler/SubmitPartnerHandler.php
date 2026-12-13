<?php

declare(strict_types=1);

namespace App\Portal\CommandHandler;

use App\Geo\Entity\Region;
use App\Geo\Repository\RegionRepository;
use App\Media\ImageVariantGenerator;
use App\Media\MediaPaths;
use App\Portal\Command\SubmitPartner;
use App\Portal\Entity\PartnerSubmission;
use App\Portal\Exception\InvalidPartnerLogo;
use App\Portal\Repository\PartnerSubmissionRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Shared\Uid\EntityId;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Stores a partner submission (#84) with its logo run through the S9 pipeline at upload time: the original goes to
 * `MEDIA_ROOT/partners/<id>.<ext>`, the variants to `public/media/partners/<id>-<width>.<format>`. When the
 * generator fails, the copied original is removed again and the failure rethrown.
 */
final class SubmitPartnerHandler implements CommandHandlerInterface
{
    /** The accepted logo types and the extension each original is stored under. */
    public const array EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(
        private readonly PartnerSubmissionRepository $submissions,
        private readonly RegionRepository $regions,
        private readonly ImageVariantGenerator $generator,
        private readonly MediaPaths $paths,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return string the new submission's id
     *
     * @throws InvalidPartnerLogo for a type other than JPEG, PNG or WebP
     */
    public function __invoke(SubmitPartner $command): string
    {
        $extension = self::EXTENSIONS[$command->logoMime] ?? throw InvalidPartnerLogo::forMime($command->logoMime);
        $id = EntityId::generate();

        $original = $this->paths->partnerLogoOriginal($id, $extension);
        $directory = \dirname($original);
        if (!is_dir($directory) && !@mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new \RuntimeException(\sprintf('Cannot create "%s".', $directory));
        }
        if (!@copy($command->logoPath, $original)) {
            throw new \RuntimeException(\sprintf('Cannot copy the logo to "%s".', $original));
        }

        try {
            $logo = $this->generator->generate($original, $this->paths->partnerLogoDirectory(), $id);
        } catch (\Throwable $failure) {
            @unlink($original);

            throw $failure;
        }

        $this->submissions->save(PartnerSubmission::submit(
            $id,
            $command->name,
            $command->website,
            $command->email,
            $command->category,
            $command->venueKind,
            $this->region($command->regionId),
            $logo,
            $extension,
            $this->clock->now(),
        ));

        return $id;
    }

    /**
     * The form offers the hubs only; a region deleted since the form was rendered leaves the partner without one.
     */
    private function region(?string $regionId): ?Region
    {
        return null !== $regionId && Uuid::isValid($regionId) ? $this->regions->find($regionId) : null;
    }
}
