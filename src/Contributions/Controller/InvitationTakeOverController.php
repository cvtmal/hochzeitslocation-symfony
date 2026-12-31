<?php

declare(strict_types=1);

namespace App\Contributions\Controller;

use App\Contributions\Command\TakeOverExpertReport;
use App\Contributions\Command\TakeOverGuide;
use App\Contributions\Command\TakeOverPhotos;
use App\Contributions\Exception\InvitationNotFound;
use App\Contributions\Exception\TakeOverRefused;
use App\Contributions\Form\TakeOverData;
use App\Contributions\Form\TakeOverType;
use App\Contributions\ReadModel\InvitationQuery;
use App\Contributions\ValueObject\ContributionsFlash;
use App\Contributions\ValueObject\InvitationKind;
use App\Shared\Translation\LocalizedRoutes;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * "Als Entwurf übernehmen" of both questionnaires (#106, #108, R-96, R-102, R-107). Every outcome is a flash on the
 * invitation's screen. The photos of a Hochzeitstipp follow in a command of their own, so none of them costs the draft.
 */
#[IsGranted('ROLE_EDITOR')]
#[Route('/admin/einladungen/{id}/uebernehmen', name: 'admin_invitations_take_over', requirements: ['id' => Requirement::UUID], options: [LocalizedRoutes::UNLOCALIZED => true], methods: ['POST'])]
final class InvitationTakeOverController extends AbstractController
{
    public function __construct(
        private readonly InvitationQuery $invitations,
        private readonly MessageBusInterface $commandBus,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(string $id, Request $request): Response
    {
        $invitation = $this->invitations->byId($id, $this->clock->now()) ?? throw $this->createNotFoundException();
        $data = new TakeOverData();
        // Always with the venue: it counts only for an Erfahrungsbericht whose answers name none.
        $form = $this->createForm(TakeOverType::class, $data, ['venue_url' => $this->generateUrl('admin_api_cms_curated_venues')]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $isGuide = InvitationKind::Guide === $invitation->kind;
            $done = $this->takeOver($isGuide ? new TakeOverGuide($id, $data->author) : new TakeOverExpertReport($id, $data->author, $data->venue));
            if ($isGuide && $done) {
                $this->commandBus->dispatch(new TakeOverPhotos($id));
            }
        } else {
            $this->addFlash('error', 'flash.action_failed');
        }

        return $this->redirectToRoute('admin_invitations_show', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    /**
     * @return bool whether there is a draft now
     */
    private function takeOver(TakeOverExpertReport|TakeOverGuide $command): bool
    {
        try {
            $withoutPhoto = true === $this->commandBus->dispatch($command)->last(HandledStamp::class)?->getResult();
        } catch (HandlerFailedException $failure) {
            foreach ($failure->getWrappedExceptions(TakeOverRefused::class) as $refused) {
                $this->addFlash('error', ContributionsFlash::message('flash.take_over.'.$refused->reason));

                return false;
            }

            throw [] !== $failure->getWrappedExceptions(InvitationNotFound::class) ? $this->createNotFoundException() : $failure;
        }
        $this->addFlash('success', ContributionsFlash::message($withoutPhoto ? 'flash.taken_over_without_photo' : 'flash.taken_over'));

        return true;
    }
}
