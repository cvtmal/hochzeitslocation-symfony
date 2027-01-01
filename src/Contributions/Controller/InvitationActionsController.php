<?php

declare(strict_types=1);

namespace App\Contributions\Controller;

use App\Contributions\Command\DeleteFile;
use App\Contributions\Command\DeleteInvitation;
use App\Contributions\Command\ExtendInvitation;
use App\Contributions\Command\LockInvitation;
use App\Contributions\Command\SendInvitation;
use App\Contributions\Command\TakeOverPhotos;
use App\Contributions\Exception\FileNotDeletable;
use App\Contributions\Exception\InvitationNotFound;
use App\Contributions\Exception\InvitationNotSendable;
use App\Contributions\ReadModel\FileQuery;
use App\Contributions\ReadModel\InvitationDetail;
use App\Contributions\ReadModel\InvitationQuery;
use App\Contributions\ValueObject\ContributionsFlash;
use App\Shared\Translation\LocalizedRoutes;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Extend, lock, delete and send an invitation (R-87, R-89), delete one of its files, and take over the photos the draft of its Hochzeitstipp
 * left for later (R-107). Each form carries the token `invitation`; a wrong one changes nothing. Locking and deleting
 * end where the invitation is listed, the others on its screen.
 */
#[IsGranted('ROLE_EDITOR')]
#[Route('/admin/einladungen/{id}', requirements: ['id' => Requirement::UUID], options: [LocalizedRoutes::UNLOCALIZED => true], methods: ['POST'])]
final class InvitationActionsController extends AbstractController
{
    private const string CSRF_ID = 'invitation';

    public function __construct(
        private readonly InvitationQuery $invitations,
        private readonly MessageBusInterface $commandBus,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('/verlaengern', name: 'admin_invitations_extend')]
    public function extend(string $id, Request $request): Response
    {
        $invitation = $this->invitation($id);
        if ($this->tokenIsValid($request)) {
            if ($invitation->locked) {
                $this->addFlash('error', ContributionsFlash::message('flash.extend_locked', ['name' => $invitation->name]));
            } else {
                $this->dispatch(new ExtendInvitation($id));
                $this->addFlash('success', ContributionsFlash::message('flash.extended', ['name' => $invitation->name]));
            }
        }

        return $this->toScreen($id);
    }

    #[Route('/sperren', name: 'admin_invitations_lock')]
    public function lock(string $id, Request $request): Response
    {
        $invitation = $this->invitation($id);
        if (!$this->tokenIsValid($request)) {
            return $this->toScreen($id);
        }
        if (!$invitation->locked) {
            $this->dispatch(new LockInvitation($id));
        }
        $this->addFlash('success', ContributionsFlash::message('flash.locked', ['name' => $invitation->name]));

        return $this->toList($invitation);
    }

    #[Route('/loeschen', name: 'admin_invitations_delete')]
    public function delete(string $id, Request $request): Response
    {
        $invitation = $this->invitation($id);
        if (!$this->tokenIsValid($request)) {
            return $this->toScreen($id);
        }
        $this->dispatch(new DeleteInvitation($id));
        $this->addFlash('success', ContributionsFlash::message('flash.deleted', ['name' => $invitation->name]));

        return $this->toList($invitation);
    }

    #[Route('/senden', name: 'admin_invitations_send')]
    public function send(string $id, Request $request): Response
    {
        $invitation = $this->invitation($id);
        if (!$this->tokenIsValid($request)) {
            return $this->toScreen($id);
        }

        try {
            $sent = true === $this->dispatch(new SendInvitation($id));
            $this->addFlash($sent ? 'success' : 'error', ContributionsFlash::message($sent ? 'flash.sent' : 'flash.send_failed', ['name' => $invitation->name]));
        } catch (InvitationNotSendable) {
            $this->addFlash('error', ContributionsFlash::message('flash.not_sendable', ['name' => $invitation->name]));
        }

        return $this->toScreen($id);
    }

    #[Route('/dateien/{file}/loeschen', name: 'admin_invitation_file_delete', requirements: ['file' => Requirement::UUID])]
    public function deleteFile(string $id, string $file, Request $request, FileQuery $files): Response
    {
        $detail = $files->one($id, $file) ?? throw $this->createNotFoundException();
        // A second click finds it deleted, and the screen says so.
        if ($this->tokenIsValid($request) && null === $detail->deletedAt) {
            $this->dispatch(new DeleteFile($id, $file));
            $this->addFlash('success', ContributionsFlash::message('flash.file_deleted', ['name' => $detail->originalName]));
        }

        return $this->toScreen($id);
    }

    #[Route('/bilder-uebernehmen', name: 'admin_invitations_take_over_photos')]
    public function takeOverPhotos(string $id, Request $request): Response
    {
        $this->invitation($id);
        if ($this->tokenIsValid($request)) {
            $this->addFlash('success', ContributionsFlash::message('flash.photos_taken_over', ['count' => $this->dispatch(new TakeOverPhotos($id))]));
        }

        return $this->toScreen($id);
    }

    private function invitation(string $id): InvitationDetail
    {
        return $this->invitations->byId($id, $this->clock->now()) ?? throw $this->createNotFoundException();
    }

    private function tokenIsValid(Request $request): bool
    {
        if ($this->isCsrfTokenValid(self::CSRF_ID, $request->getPayload()->getString('_token'))) {
            return true;
        }
        $this->addFlash('error', 'flash.action_failed');

        return false;
    }

    /**
     * @return mixed what the handler returned
     *
     * @throws InvitationNotSendable
     */
    private function dispatch(object $command): mixed
    {
        try {
            return $this->commandBus->dispatch($command)->last(HandledStamp::class)?->getResult();
        } catch (HandlerFailedException $failure) {
            foreach ($failure->getWrappedExceptions(InvitationNotSendable::class) as $notSendable) {
                throw $notSendable;
            }

            throw [] !== $failure->getWrappedExceptions(InvitationNotFound::class) || [] !== $failure->getWrappedExceptions(FileNotDeletable::class) ? $this->createNotFoundException() : $failure;
        }
    }

    private function toScreen(string $id): RedirectResponse
    {
        return $this->redirectToRoute('admin_invitations_show', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    /**
     * The page of its topic, or the list of the Location-Empfehlungen.
     */
    private function toList(InvitationDetail $invitation): RedirectResponse
    {
        return null === $invitation->topicId
            ? $this->redirectToRoute('admin_expert_reports', [], Response::HTTP_SEE_OTHER)
            : $this->redirectToRoute('admin_topics_edit', ['id' => $invitation->topicId], Response::HTTP_SEE_OTHER);
    }
}
