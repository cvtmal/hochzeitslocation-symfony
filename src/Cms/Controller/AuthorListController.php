<?php

declare(strict_types=1);

namespace App\Cms\Controller;

use App\Cms\ReadModel\AuthorList;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The authors of guides (#80), by name, with a button for a new one.
 */
#[IsGranted('ROLE_EDITOR')]
final class AuthorListController extends AbstractController
{
    public function __construct(
        private readonly AuthorList $authors,
    ) {
    }

    #[Route('/admin/ratgeber/autoren', name: 'admin_authors', methods: ['GET'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function __invoke(): Response
    {
        return $this->render('admin/cms/authors/list.html.twig', ['rows' => $this->authors->all()]);
    }
}
