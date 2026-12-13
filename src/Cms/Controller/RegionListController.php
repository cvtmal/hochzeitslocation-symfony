<?php

declare(strict_types=1);

namespace App\Cms\Controller;

use App\Cms\ReadModel\RegionAdminQuery;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The regions (#76): every region in tree order with its flags, venue count and region page
 * (a link to its editor, or "anlegen"). 37 rows today, so no paging.
 */
#[IsGranted('ROLE_EDITOR')]
final class RegionListController extends AbstractController
{
    #[Route('/admin/regionen', name: 'admin_regions', methods: ['GET'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function __invoke(RegionAdminQuery $regions): Response
    {
        return $this->render('admin/cms/region/index.html.twig', ['rows' => $regions->list()]);
    }
}
