<?php

declare(strict_types=1);

namespace App\Search\Controller;

use App\Search\ReadModel\ExpertReportQuery;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;

/**
 * «Das sagen Hochzeitsprofis» on a venue's profile (#22), embedded by `venues/detail/show.html.twig`
 * with `render(controller(…))` like SimilarVenuesController, so Venues never depends on Search in
 * PHP. No route on purpose. Without a published report it renders nothing.
 */
final class VenueExpertReportsController extends AbstractController
{
    public function __construct(
        private readonly ExpertReportQuery $reports,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(int $venueNumber): Response
    {
        $reports = $this->reports->forVenue($venueNumber, $this->clock->now());
        if ([] === $reports) {
            return new Response('');
        }

        return $this->render('search/expert_report/_venue_section.html.twig', ['reports' => $reports]);
    }
}
