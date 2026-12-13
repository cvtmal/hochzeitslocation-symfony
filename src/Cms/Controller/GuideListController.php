<?php

declare(strict_types=1);

namespace App\Cms\Controller;

use App\Cms\ReadModel\GuideList;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The guides (#80), the last edited first, with their status, a button for a new one and a
 * link to the authors.
 */
#[IsGranted('ROLE_EDITOR')]
final class GuideListController extends AbstractController
{
    public function __construct(
        private readonly GuideList $guides,
    ) {
    }

    #[Route('/admin/ratgeber', name: 'admin_guides', methods: ['GET'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function __invoke(): Response
    {
        return $this->render('admin/cms/guides/list.html.twig', ['rows' => $this->guides->all()]);
    }
}
