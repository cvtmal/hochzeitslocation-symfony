<?php

declare(strict_types=1);

namespace App\Contributions\Controller;

use App\Admin\Extension\NavigationRegistry;
use App\Contributions\Form\TopicData;
use App\Contributions\Form\TopicStateType;
use App\Contributions\Form\TopicType;
use App\Contributions\ReadModel\InvitationListQuery;
use App\Contributions\ReadModel\TopicQuery;
use App\Contributions\ValueObject\ContributionsFlash;
use App\Shared\Translation\LocalizedRoutes;
use App\Shared\Uid\EntityId;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The page of a topic in the back office (R-103, #92): its form, its invitations and the guide made from them.
 * `GuideOverviewController` lists the topics, `TopicActionsController` holds the state, the deletion and the invitation.
 */
#[IsGranted('ROLE_EDITOR')]
#[Route('/admin/themen', defaults: [NavigationRegistry::ROUTE_ATTRIBUTE => 'admin_guides'], options: [LocalizedRoutes::UNLOCALIZED => true])]
final class TopicsController extends AbstractController
{
    public function __construct(
        private readonly TopicQuery $topics,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    #[Route('/neu', name: 'admin_topics_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $data = TopicData::forNew();
        $form = $this->createForm(TopicType::class, $data);
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->render('admin/contributions/topic/edit.html.twig', ['topic' => null, 'form' => $form, 'state_form' => null, 'invitations' => []]);
        }

        $id = EntityId::generate();
        $this->commandBus->dispatch($data->toCreate($id));
        $this->addFlash('success', ContributionsFlash::message('topic.flash.created'));

        return $this->redirectToRoute('admin_topics_edit', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}', name: 'admin_topics_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request, InvitationListQuery $invitations, ClockInterface $clock): Response
    {
        $topic = $this->topics->find($id) ?? throw $this->createNotFoundException();
        $data = TopicData::fromRow($topic);
        $form = $this->createForm(TopicType::class, $data);
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->render('admin/contributions/topic/edit.html.twig', [
                'topic' => $topic,
                'form' => $form,
                'invitations' => $invitations->ofTopic($id, $clock->now()),
                'state_form' => null !== $topic->progress->postId ? null : $this->createForm(TopicStateType::class, ['state' => $topic->state], [
                    'action' => $this->generateUrl('admin_topics_state', ['id' => $id]),
                ]),
            ]);
        }

        $move = $request->request->getString('move');
        $command = $data->toEdit($id, $move);
        // An unchanged save dispatches nothing, so it leaves no audit row.
        if (!TopicData::matches($command, $topic)) {
            $this->commandBus->dispatch($command);
        }
        $this->addFlash('success', ContributionsFlash::message('topic.flash.saved'));

        return $this->redirectToRoute('admin_topics_edit', ['id' => $id] + ('' === $move ? [] : ['_fragment' => 'topic-questions']), Response::HTTP_SEE_OTHER);
    }
}
