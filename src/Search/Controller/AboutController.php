<?php

declare(strict_types=1);

namespace App\Search\Controller;

use App\Search\ReadModel\AuthorQuery;
use App\Shared\Http\PublicCache;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * `/ueber-uns` (#80, D8): the text block `ueber_uns.text` (`AboutTextBlock`) and the authors with
 * a published guide or Erfahrungsbericht. Cached until the next Zurich midnight (P2), because an
 * author appears on the publication day of their first article.
 */
final class AboutController extends AbstractController
{
    public function __construct(
        private readonly AuthorQuery $authors,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route(path: ['de' => '/ueber-uns'], name: 'about', methods: ['GET'])]
    public function __invoke(): Response
    {
        $now = $this->clock->now();

        return $this->render('search/guide/about.html.twig', [
            'authors' => $this->authors->withPublishedArticles($now),
        ])->setCache(PublicCache::listing($now));
    }
}
