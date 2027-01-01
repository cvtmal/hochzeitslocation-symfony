<?php

declare(strict_types=1);

namespace App\Admin\Controller;

use App\Admin\Command\MarkAllNotificationsRead;
use App\Admin\Command\MarkNotificationRead;
use App\Admin\Exception\NotificationNotFound;
use App\Admin\ReadModel\UnreadNotification;
use App\Admin\ReadModel\UnreadNotificationsQuery;
use App\Admin\Security\AdminIdentity;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The bell of the top bar (S40), read by js/admin/notifications.js after the page has loaded. The user is always
 * the viewer, never a parameter. Like the search it belongs to no module, so its path departs from
 * `/admin/api/<module>/…`.
 */
#[Route('/admin/api/notifications', options: [LocalizedRoutes::UNLOCALIZED => true])]
#[IsGranted('ROLE_EDITOR')]
#[IsCsrfTokenValid('admin_api', tokenKey: 'X-CSRF-Token', methods: ['POST', 'PUT', 'PATCH', 'DELETE'], tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
final class NotificationsController extends AbstractController
{
    public function __construct(
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    #[Route('', name: 'admin_api_notifications', methods: ['GET'])]
    public function list(#[CurrentUser] AdminIdentity $user, UnreadNotificationsQuery $notifications): JsonResponse
    {
        return new JsonResponse([
            'notifications' => array_map(fn (UnreadNotification $notification): array => [
                'text' => $notification->text,
                'path' => $notification->path,
                'readUrl' => $this->generateUrl('admin_api_notification_read', ['id' => $notification->id]),
            ], $notifications->forUser($user->id())),
        ]);
    }

    #[Route('/{id}/read', name: 'admin_api_notification_read', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function read(string $id, #[CurrentUser] AdminIdentity $user): Response
    {
        try {
            $this->commandBus->dispatch(new MarkNotificationRead($id, $user->id()));
        } catch (HandlerFailedException $failure) {
            if ([] !== $failure->getWrappedExceptions(NotificationNotFound::class)) {
                throw $this->createNotFoundException(previous: $failure);
            }

            throw $failure;
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/read-all', name: 'admin_api_notifications_read_all', methods: ['POST'])]
    public function readAll(#[CurrentUser] AdminIdentity $user): Response
    {
        $this->commandBus->dispatch(new MarkAllNotificationsRead($user->id()));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
