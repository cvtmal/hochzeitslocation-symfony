<?php

declare(strict_types=1);

namespace App\Search\Controller;

use App\Search\ReadModel\ExpertReportQuery;
use App\Shared\Http\PublicCache;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * `/profi-empfehlungen` (#22): every published Erfahrungsbericht, newest first. Cached until the
 * next Zurich midnight, because a report with a future `published_on` must appear on its day.
 */
final class ExpertReportIndexController extends AbstractController
{
    public function __construct(
        private readonly ExpertReportQuery $reports,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route(path: ['de' => '/profi-empfehlungen'], name: 'expert_reports', methods: ['GET'])]
    public function __invoke(): Response
    {
        $now = $this->clock->now();

        return $this->render('search/expert_report/index.html.twig', [
            'reports' => $this->reports->published($now),
        ])->setCache(PublicCache::listing($now));
    }
}
