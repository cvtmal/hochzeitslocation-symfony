<?php

declare(strict_types=1);

namespace App\Contributions\Controller;

use App\Admin\Extension\NavigationRegistry;
use App\Contributions\Command\CreateInvitation;
use App\Contributions\Command\DeleteTopic;
use App\Contributions\Command\SetTopicState;
use App\Contributions\Event\ContributionsEvents;
use App\Contributions\Event\InvitationStateChanged;
use App\Contributions\Exception\TopicHasInvitations;
use App\Contributions\Form\InvitationData;
use App\Contributions\Form\InvitationType;
use App\Contributions\Form\TopicStateType;
use App\Contributions\ReadModel\TopicQuery;
use App\Contributions\ReadModel\TopicRow;
use App\Contributions\ValueObject\ContributionsFlash;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\InvitationState;
use App\Contributions\ValueObject\TopicState;
use App\Shared\Translation\LocalizedRoutes;
use App\Shared\Uid\EntityId;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Set the state of a topic, delete it, and invite a person to write about it (R-103, R-105).
 */
#[IsGranted('ROLE_EDITOR')]
#[Route('/admin/themen/{id}', requirements: ['id' => Requirement::UUID], defaults: [NavigationRegistry::ROUTE_ATTRIBUTE => 'admin_guides'], options: [LocalizedRoutes::UNLOCALIZED => true])]
final class TopicActionsController extends AbstractController
{
    private const string CSRF_ID = 'topic';

    public function __construct(
        private readonly TopicQuery $topics,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    #[Route('/status', name: 'admin_topics_state', methods: ['POST'])]
    public function state(string $id, Request $request): Response
    {
        $topic = $this->topic($id);
        $form = $this->createForm(TopicStateType::class);
        $form->handleRequest($request);
        $state = $form->isSubmitted() && $form->isValid() ? $form->get('state')->getData() : null;
        if (!$state instanceof TopicState) {
            $this->addFlash('error', 'flash.action_failed');

            return $this->toScreen($id);
        }

        if ($state !== $topic->state) {
            $this->commandBus->dispatch(new SetTopicState($id, $state));
        }
        $this->addFlash('success', ContributionsFlash::message('topic.flash.state'));

        return $this->toScreen($id);
    }

    #[Route('/loeschen', name: 'admin_topics_delete', methods: ['POST'])]
    public function delete(string $id, Request $request): Response
    {
        $this->topic($id);
        if (!$this->isCsrfTokenValid(self::CSRF_ID, $request->getPayload()->getString('_token'))) {
            $this->addFlash('error', 'flash.action_failed');

            return $this->toScreen($id);
        }

        try {
            $this->commandBus->dispatch(new DeleteTopic($id));
        } catch (HandlerFailedException $failure) {
            if ([] === $failure->getWrappedExceptions(TopicHasInvitations::class)) {
                throw $failure;
            }
            $this->addFlash('error', ContributionsFlash::message('topic.flash.has_invitations'));

            return $this->toScreen($id);
        }
        $this->addFlash('success', ContributionsFlash::message('topic.flash.deleted'));

        return $this->redirectToRoute('admin_guides', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/einladung', name: 'admin_topics_invite', methods: ['GET', 'POST'])]
    public function invite(string $id, Request $request, ContributionsEvents $events): Response
    {
        $topic = $this->topic($id);
        $data = new InvitationData();
        $form = $this->createForm(InvitationType::class, $data);
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->render('admin/contributions/invitation/new.html.twig', ['form' => $form, 'topic' => $topic]);
        }

        $invitationId = EntityId::generate();
        $this->commandBus->dispatch(new CreateInvitation($invitationId, InvitationKind::Guide, (string) $data->name, $data->email, null, null, $data->note, $id));
        $events->invitationStateChanged(new InvitationStateChanged($invitationId, InvitationState::Open));
        $this->addFlash('success', ContributionsFlash::message('flash.created', ['name' => trim((string) $data->name)]));

        return $this->redirectToRoute('admin_invitations_show', ['id' => $invitationId], Response::HTTP_SEE_OTHER);
    }

    private function topic(string $id): TopicRow
    {
        return $this->topics->find($id) ?? throw $this->createNotFoundException();
    }

    private function toScreen(string $id): RedirectResponse
    {
        return $this->redirectToRoute('admin_topics_edit', ['id' => $id], Response::HTTP_SEE_OTHER);
    }
}
