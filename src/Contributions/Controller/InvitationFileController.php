<?php

declare(strict_types=1);

namespace App\Contributions\Controller;

use App\Contributions\FileResponder;
use App\Contributions\ReadModel\FileQuery;
use App\Contributions\ReadModel\InvitationQuery;
use App\Contributions\ReadModel\SubmissionQuery;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The files of an invited person for that person (#102, R-93), until the answers are sent. A 404 is rendered, never
 * thrown: the router's message would put the token into the log.
 */
final class InvitationFileController extends AbstractController
{
    #[Route(path: ['de' => '/einladung/{token}/dateien/{file}/{variant}'], name: 'invitation_file', requirements: ['variant' => FileResponder::PERSON_VARIANTS], methods: ['GET'])]
    public function __invoke(string $token, string $file, string $variant, InvitationQuery $invitations, SubmissionQuery $submissions, FileQuery $files, FileResponder $responder, ClockInterface $clock): Response
    {
        $invitation = $invitations->byToken($token, $clock->now());
        if (null !== $invitation && null !== $submissions->byInvitation($invitation->id)?->submittedAt) {
            return $this->redirectToRoute('invitation_thanks', ['token' => $token]);
        }

        $detail = null === $invitation ? null : $files->one($invitation->id, $file);

        return (null === $detail ? null : $responder->respond($detail, $variant))
            ?? $this->render('contributions/invitation_unavailable.html.twig', response: new Response(status: Response::HTTP_NOT_FOUND));
    }
}
