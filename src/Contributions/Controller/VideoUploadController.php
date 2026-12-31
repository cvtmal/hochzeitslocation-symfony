<?php

declare(strict_types=1);

namespace App\Contributions\Controller;

use App\Contributions\Command\AnnounceVideo;
use App\Contributions\Command\AppendPiece;
use App\Contributions\Command\RemoveFile;
use App\Contributions\Exception\SubmissionClosed;
use App\Contributions\Exception\UploadLimitReached;
use App\Contributions\Exception\VideoNotFound;
use App\Contributions\ReadModel\InvitationQuery;
use App\Contributions\ReadModel\UsableInvitation;
use App\Contributions\ValueObject\UploadProgress;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A video in pieces (#105, S30), for `assets/js/questionnaire-videos.js`. Both addresses answer `{id, received}`, also
 * when a piece has the wrong offset, or `{error}`. The token in the address is the credential, so there is no CSRF
 * token. Nothing here throws a 404 or redirects: the router's message would put the token into the log, and `fetch`
 * would follow the redirect.
 */
final class VideoUploadController extends AbstractController
{
    public function __construct(
        private readonly InvitationQuery $invitations,
        private readonly MessageBusInterface $commandBus,
        private readonly RateLimiterFactoryInterface $contributionUploadLimiter,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route(path: ['de' => '/einladung/{token}/videos'], name: 'invitation_video', methods: ['POST'])]
    public function announce(string $token, Request $request): JsonResponse
    {
        $invitation = $this->invitations->byToken($token, $this->clock->now());
        if (null === $invitation) {
            return $this->notFound();
        }
        if (null !== $refusal = $this->limit($invitation)) {
            return $refusal;
        }

        $name = str_replace("\0", '', mb_scrub((string) $request->request->get('name'), 'UTF-8'));

        return $this->progress(new AnnounceVideo($invitation->id, $name, (int) $request->request->get('size')));
    }

    #[Route(path: ['de' => '/einladung/{token}/videos/{file}'], name: 'invitation_video_piece', methods: ['POST'])]
    public function piece(string $token, string $file, Request $request): JsonResponse
    {
        $invitation = $this->invitations->byToken($token, $this->clock->now());
        if (null === $invitation) {
            return $this->notFound();
        }
        if (null !== $refusal = $this->limit($invitation)) {
            return $refusal;
        }

        $piece = $request->files->get('piece');
        if (!$piece instanceof UploadedFile || !$piece->isValid()) {
            return $this->refused('contributions.file.failed');
        }

        return $this->progress(new AppendPiece($invitation->id, $file, (int) $request->request->get('offset'), $piece->getPathname(), $piece->getMimeType() ?? ''));
    }

    private function progress(AnnounceVideo|AppendPiece $command): JsonResponse
    {
        try {
            $progress = $this->commandBus->dispatch($command)->last(HandledStamp::class)?->getResult();
        } catch (HandlerFailedException $exception) {
            $refusal = array_first($exception->getWrappedExceptions(UploadLimitReached::class));
            if ($refusal instanceof UploadLimitReached) {
                if ($command instanceof AppendPiece) {
                    $this->commandBus->dispatch(new RemoveFile($command->invitationId, $command->fileId));
                }

                return $this->refused($refusal->messageKey);
            }

            return match (true) {
                [] !== $exception->getWrappedExceptions(SubmissionClosed::class) => new JsonResponse(null, Response::HTTP_CONFLICT),
                [] !== $exception->getWrappedExceptions(VideoNotFound::class) => $this->notFound(),
                default => throw $exception,
            };
        }
        \assert($progress instanceof UploadProgress);

        return new JsonResponse(['id' => $progress->id, 'received' => $progress->received]);
    }

    private function limit(UsableInvitation $invitation): ?JsonResponse
    {
        $limit = $this->contributionUploadLimiter->create($invitation->id)->consume();

        return $limit->isAccepted() ? null : new JsonResponse(
            ['error' => $this->translator->trans('questionnaire.error.rate_limited', [], 'contributions')],
            Response::HTTP_TOO_MANY_REQUESTS,
            ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())],
        );
    }

    private function refused(string $messageKey): JsonResponse
    {
        return new JsonResponse(['error' => $this->translator->trans($messageKey, [], 'validators')], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function notFound(): JsonResponse
    {
        return new JsonResponse(null, Response::HTTP_NOT_FOUND);
    }
}
