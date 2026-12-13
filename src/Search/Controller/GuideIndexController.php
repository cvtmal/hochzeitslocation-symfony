<?php

declare(strict_types=1);

namespace App\Search\Controller;

use App\Search\ReadModel\GuideQuery;
use App\Shared\Http\PublicCache;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * `/ratgeber` (#80, R-38): every published guide, newest first. Cached until the next Zurich
 * midnight (P2), because a guide with a future `published_on` must appear on its day.
 */
final class GuideIndexController extends AbstractController
{
    public function __construct(
        private readonly GuideQuery $guides,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route(path: ['de' => '/ratgeber'], name: 'guides', methods: ['GET'])]
    public function __invoke(): Response
    {
        $now = $this->clock->now();

        return $this->render('search/guide/index.html.twig', [
            'guides' => $this->guides->published($now),
        ])->setCache(PublicCache::listing($now));
    }
}
