<?php

declare(strict_types=1);

namespace App\Tests\Support\Http;

use App\Admin\ValueObject\AdminRole;
use App\Cms\Command\SaveAuthor;
use App\Cms\Command\SaveExpertReport;
use App\Cms\Command\SaveGuide;
use App\Contributions\Command\AnnounceVideo;
use App\Contributions\ValueObject\UploadProgress;
use App\Factory\AdminUserFactory;
use App\Factory\DealOfferFactory;
use App\Factory\InvitationFactory;
use App\Factory\VenueSlugHistoryFactory;
use App\Geo\ValueObject\Canton;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Contributions\QuestionnaireFiles;
use App\Tests\Support\Inquiries\InquiryFormFields;
use App\Tests\Support\Media\TestImages;
use App\Tests\Support\Search\LandingFixtures;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Command\RecomputeVenueRegions;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * The data every public route answers from: a rich venue with a history slug, an unpublished one,
 * and venues enough for the landing pages `zuerich` (region) and `schloss` (kind, #66), their
 * regions assigned through the bus, and an author with a guide (#80) and a report (#22) published the day before, saved
 * through the Cms commands, and an open invitation (#95) with one photo (#102) and an announced video (#105),
 * and an open offer (#119). Run it inside the test's rolled-back transaction.
 * The clock freezes two hours before a Zurich midnight, so a listing's lifetime is known.
 */
trait PublicRouteFixtures
{
    use ImportsTownDataset;
    use LandingFixtures;

    private const FROZEN_NOW = '2026-10-30 22:00:00 Europe/Zurich';
    private const FILL_STARTED = '2026-10-30 21:58:00 Europe/Zurich';
    private const HISTORY_SLUG = 'altes-schloss-seeblick';
    private const GUIDE_SLUG = 'trauung-test';
    private const REPORT_SLUG = 'bericht-test';
    private const AUTHOR_SLUG = 'toni-test';
    private const INVITATION_TOKEN = 'test-einladung-aaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const OFFER_TOKEN = 'test-angebot-aaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    /**
     * @return array{number: int, gone: string, kind: string, started: string, guide: string, report: string, author: string, invitation: string, file: string, video: string, offer: string}
     */
    private function seedPublicRoutes(): array
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        $venue = DetailVenues::full($em);
        VenueSlugHistoryFactory::createOne(['venue' => $venue, 'slug' => self::HISTORY_SLUG]);
        $this->withKind($this->inCanton(Canton::ZH, 5), VenueKind::Castle);
        $this->inTown('Stäfa', 5);
        $gone = $this->inCanton(Canton::BE, 1, VenueStatus::Unpublished)[0];

        foreach (['cache.phone_reveal', 'cache.inquiry_submit', 'cache.portal_package_request', 'cache.portal_partner_submit', 'cache.contribution_save', 'cache.contribution_upload', 'cache.offer_view', 'cache.offer_confirm'] as $name) {
            $pool = self::getContainer()->get($name);
            self::assertInstanceOf(CacheItemPoolInterface::class, $pool);
            $pool->clear();
        }

        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch(new RecomputeVenueRegions());

        $author = $bus->dispatch(new SaveAuthor(null, self::AUTHOR_SLUG, 'Toni Test', null, null, null))->last(HandledStamp::class)?->getResult();
        self::assertIsString($author);
        $bus->dispatch(new SaveGuide(
            null, self::GUIDE_SLUG, null, null, 'Trauung im Test', null, "## Ablauf\n\nText.", ['canton' => 'zh'], null, [], $author,
            new \DateTimeImmutable(self::FROZEN_NOW)->modify('-1 day')->format('Y-m-d'),
        ));
        $bus->dispatch(new SaveExpertReport(
            null, self::REPORT_SLUG, null, null, 'Bericht im Test', null, 'Text.', null, null, $venue->number(), $author,
            new \DateTimeImmutable(self::FROZEN_NOW)->modify('-1 day')->format('Y-m-d'),
        ));

        $invitation = InvitationFactory::createOne(['token' => self::INVITATION_TOKEN, 'at' => new \DateTimeImmutable(self::FROZEN_NOW)]);

        $video = $bus->dispatch(new AnnounceVideo($invitation->id(), 'Film.mp4', 1000))->last(HandledStamp::class)?->getResult();
        self::assertInstanceOf(UploadProgress::class, $video);

        // Confirming it gives an administrator the task «Rechnung stellen».
        AdminUserFactory::createOne(['role' => AdminRole::Admin]);
        DealOfferFactory::createOne(['token' => self::OFFER_TOKEN, 'sentAt' => new \DateTimeImmutable(self::FROZEN_NOW)]);

        return [
            'number' => $venue->number(),
            'gone' => (string) $em->getConnection()->fetchOne('SELECT slug FROM venue_translations WHERE venue_id = ?', [$gone->id()]),
            'kind' => 'schloss',
            'started' => InquiryFormFields::tokenFrom(self::FILL_STARTED),
            'guide' => self::GUIDE_SLUG,
            'report' => self::REPORT_SLUG,
            'author' => self::AUTHOR_SLUG,
            'invitation' => self::INVITATION_TOKEN,
            'file' => QuestionnaireFiles::store(self::getContainer(), $invitation->id(), 'Foto.jpg', TestImages::jpeg()),
            'video' => $video->id,
            'offer' => self::OFFER_TOKEN,
        ];
    }
}
