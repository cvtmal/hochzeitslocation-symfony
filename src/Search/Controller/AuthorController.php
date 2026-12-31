<?php

declare(strict_types=1);

namespace App\Search\Controller;

use App\Search\ReadModel\AuthorQuery;
use App\Search\ReadModel\ExpertReportQuery;
use App\Search\ReadModel\GuideQuery;
use App\Shared\Http\PublicCache;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * An author (#80, R-39, D8): photo, role, bio, their published guides and Erfahrungsberichte
 * (#22). An unknown author is a 404, and so is one without a published article (#106), because a
 * draft must not show its author; a 200 is cached until the next Zurich midnight (P2), because
 * the lists change on an article's publication day.
 */
final class AuthorController extends AbstractController
{
    private const string SLUG = '[a-z0-9]+(?:-[a-z0-9]+)*';

    public function __construct(
        private readonly AuthorQuery $authors,
        private readonly GuideQuery $guides,
        private readonly ExpertReportQuery $reports,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route(path: ['de' => '/ratgeber/autor/{slug}'], name: 'guide_author', requirements: ['slug' => self::SLUG], methods: ['GET'])]
    public function __invoke(string $slug): Response
    {
        $now = $this->clock->now();
        $author = $this->authors->bySlug($slug);
        if (null === $author) {
            throw $this->createNotFoundException();
        }

        $guides = $this->guides->byAuthor($author->slug, $now);
        $reports = $this->reports->byAuthor($author->slug, $now);
        if ([] === $guides && [] === $reports) {
            throw $this->createNotFoundException();
        }

        return $this->render('search/guide/author.html.twig', [
            'author' => $author,
            'guides' => $guides,
            'reports' => $reports,
        ])->setCache(PublicCache::listing($now));
    }
}
