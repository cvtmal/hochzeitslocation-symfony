<?php

declare(strict_types=1);

namespace App\Cms\Controller;

use App\Cms\ReadModel\LandingPageEditQuery;
use App\Shared\Extension\LandingPagePreview;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The landing pages (#76): every stored page by type, then slug, with its venue count from
 * `LandingPagePreview` and whether search engines may index it. A page is indexed when it is
 * marked indexable and lists at least `%landing.min_venues%` venues, the rule of its robots
 * tag and of the sitemap. About fifty rows, so no paging.
 */
#[IsGranted('ROLE_EDITOR')]
final class LandingPageListController extends AbstractController
{
    #[Route('/admin/landingpages', name: 'admin_landing_pages', methods: ['GET'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function __invoke(
        LandingPageEditQuery $pages,
        LandingPagePreview $preview,
        #[Autowire('%landing.min_venues%')]
        int $minVenues,
    ): Response {
        $counts = $preview->venueCounts();
        $rows = [];
        foreach ($pages->list() as $page) {
            $count = $counts[$page->slug] ?? 0;
            $rows[] = [
                'page' => $page,
                'count' => $count,
                'noindex_reason' => match (true) {
                    !$page->indexable => 'marked',
                    $count < $minVenues => 'few_venues',
                    default => null,
                },
            ];
        }

        return $this->render('admin/cms/landing/index.html.twig', ['rows' => $rows, 'min_venues' => $minVenues]);
    }
}
