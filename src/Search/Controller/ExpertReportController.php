<?php

declare(strict_types=1);

namespace App\Search\Controller;

use App\Search\ReadModel\ExpertReportQuery;
use App\Search\ReadModel\ListingQuery;
use App\Shared\Http\PublicCache;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * One Erfahrungsbericht (#22): the video, the article, the author box and the card of its venue,
 * which an unpublished venue does not have. An unknown or not yet published report is a 404 with
 * the kernel's `no-cache, private`; a 200 is cached until the next Zurich midnight, as a guide.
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
}
