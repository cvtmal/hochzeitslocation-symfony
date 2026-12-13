<?php

declare(strict_types=1);

namespace App\Cms\Controller;

use App\Cms\Command\DeleteGuide;
use App\Cms\Exception\GuideNotFound;
use App\Cms\ReadModel\GuideEditorQuery;
use App\Cms\ValueObject\CmsFlash;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Deletes a guide (#80) from its editor. The token `delete-guide-<id>` is checked here, not
 * with `#[IsCsrfTokenValid]`, which would send a logged-in editor to the login page (#25): a
 * bad token flashes `flash.action_failed` and goes back to the editor, nothing deleted.
 */
#[IsGranted('ROLE_EDITOR')]
final class GuideDeleteController extends AbstractController
{
    public function __construct(
        private readonly GuideEditorQuery $guides,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    #[Route('/admin/ratgeber/{id}/loeschen', name: 'admin_guides_delete', requirements: ['id' => Requirement::UUID], methods: ['POST'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function __invoke(string $id, Request $request): Response
    {
        $guide = $this->guides->byId($id) ?? throw $this->createNotFoundException();
        if (!$this->isCsrfTokenValid('delete-guide-'.$guide->id, $request->getPayload()->getString('_token'))) {
            $this->addFlash('error', 'flash.action_failed');

            return $this->redirectToRoute('admin_guides_edit', ['id' => $guide->id], Response::HTTP_SEE_OTHER);
        }

        try {
            $this->commandBus->dispatch(new DeleteGuide($guide->id, $guide->slug));
        } catch (HandlerFailedException $failure) {
            if ([] !== $failure->getWrappedExceptions(GuideNotFound::class)) {
                throw $this->createNotFoundException();
            }
            throw $failure;
        }

        $this->addFlash('success', CmsFlash::message('guides.flash.deleted', ['name' => $guide->h1]));

        return $this->redirectToRoute('admin_guides', status: Response::HTTP_SEE_OTHER);
    }
}
