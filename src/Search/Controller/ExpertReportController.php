<?php

declare(strict_types=1);

namespace App\Search\Controller;

use App\Search\ReadModel\ExpertReportQuery;
use App\Search\ReadModel\ListingQuery;
use App\Shared\Http\PublicCache;
use App\Shared\Translation\LocalizedRoutes;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * One Erfahrungsbericht (#22): the video, the article, the author box and the card of its venue,
 * which an unpublished venue does not have. An unknown or not yet published report is a 404 with
 * the kernel's `no-cache, private`; a 200 is cached until the next Zurich midnight, as a guide.
 * The staff preview of a saved one lives here because Cms may not use Search (issue #36); its
 * `/admin` path gives it the firewall and the `no-store` and `noindex` headers.
 */
final class ExpertReportController extends AbstractController
{
    private const string SLUG = '[a-z0-9]+(?:-[a-z0-9]+)*';

    public function __construct(
        private readonly ExpertReportQuery $reports,
        private readonly ListingQuery $listing,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route(path: ['de' => '/profi-empfehlungen/{slug}'], name: 'expert_report', requirements: ['slug' => self::SLUG], methods: ['GET'])]
    public function __invoke(Request $request, string $slug): Response
    {
        $now = $this->clock->now();
        $report = $this->reports->bySlug($slug, $now);
        if (null === $report) {
            throw $this->createNotFoundException();
        }

        return $this->render('search/expert_report/show.html.twig', [
            'report' => $report,
            'card' => $this->listing->cardsByNumbers([$report->venueNumber], $request->getLocale(), 1)[0] ?? null,
        ])->setCache(PublicCache::listing($now));
    }

    #[Route('/admin/profi-empfehlungen/{id}/vorschau', name: 'admin_expert_reports_preview', requirements: ['id' => Requirement::UUID], methods: ['GET'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    #[IsGranted('ROLE_EDITOR')]
    public function preview(Request $request, string $id): Response
    {
        $report = $this->reports->byId($id, $this->clock->now());
        if (null === $report) {
            throw $this->createNotFoundException();
        }

        return $this->render('admin/cms/expert_reports/preview.html.twig', [
            'report' => $report,
            'card' => $this->listing->cardsByNumbers([$report->venueNumber], $request->getLocale(), 1)[0] ?? null,
            'id' => $id,
        ]);
    }
}
