<?php

declare(strict_types=1);

namespace App\Contributions\Controller;

use App\Contributions\ReadModel\GuideWithoutTopicQuery;
use App\Contributions\ReadModel\TopicQuery;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The one list of the Hochzeitstipps (#92): every topic, then the guides without one, each with its stage and next
 * step. It stands here because `Cms` may not know this module; the menu item and the editors of `Cms` name the route.
 */
#[IsGranted('ROLE_EDITOR')]
final class GuideOverviewController extends AbstractController
{
    #[Route('/admin/ratgeber', name: 'admin_guides', methods: ['GET'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function __invoke(TopicQuery $topics, GuideWithoutTopicQuery $guides): Response
    {
        return $this->render('admin/contributions/guide/index.html.twig', ['topics' => $topics->all(), 'guides' => $guides->all()]);
    }
}
