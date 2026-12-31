<?php

declare(strict_types=1);

namespace App\Contributions\Controller;

use App\Contributions\FileResponder;
use App\Contributions\ReadModel\FileQuery;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The files of an invitation for staff (#102, R-93).
 */
#[IsGranted('ROLE_EDITOR')]
final class InvitationFilesController extends AbstractController
{
    #[Route(
        '/admin/einladungen/{id}/dateien/{file}/{variant}',
        name: 'admin_invitation_file',
        requirements: ['id' => Requirement::UUID, 'file' => Requirement::UUID, 'variant' => FileResponder::STAFF_VARIANTS],
        options: [LocalizedRoutes::UNLOCALIZED => true],
        methods: ['GET'],
    )]
    public function __invoke(string $id, string $file, string $variant, FileQuery $files, FileResponder $responder): Response
    {
        $detail = $files->one($id, $file);

        return (null === $detail ? null : $responder->respond($detail, $variant)) ?? throw $this->createNotFoundException();
    }
}
