<?php

declare(strict_types=1);

namespace App\Portal\Controller;

use App\Cms\ReadModel\VenueListFilter;
use App\Cms\ReadModel\VenueListQuery;
use App\Cms\ReadModel\VenueListRow;
use App\Portal\Command\CreateOwnLocation;
use App\Portal\Command\SaveEntryDraft;
use App\Portal\Command\StartEntry;
use App\Portal\Exception\EntryDraftNotFound;
use App\Portal\Exception\TooManyUnfinishedLocations;
use App\Portal\Form\EntryForms;
use App\Portal\Form\EntrySaver;
use App\Portal\ReadModel\EntryDraftQuery;
use App\Portal\ReadModel\EntryDraftView;
use App\Portal\Security\PortalIdentity;
use App\Portal\ValueObject\EntryScreen;
use App\Portal\ValueObject\PortalFlash;
use App\Shared\Translation\LocalizedRoutes;
use App\Venues\Exception\VenueRuleViolation;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Chapter 1 of the entry flow (#97), before the location exists: the answers stay in a draft, and «Weiter» on the last
 * screen creates the location from it. `beenden` and `confirmed` are button values outside the form.
 *
 * A draft is read by its id and its manager. One that is gone answers a GET with 404 and sends a POST to `/konto`,
 * because the second click of a double click on the last screen arrives there.
 */
#[IsGranted('ROLE_PORTAL_USER')]
#[Route('/konto/eintragen', options: [LocalizedRoutes::UNLOCALIZED => true])]
final class EntryDraftController extends AbstractController
{
    private const int MATCH_LIMIT = 5;
    private const string TOKEN = 'submit';

    public function __construct(
        private readonly EntryDraftQuery $drafts,
        private readonly EntryForms $forms,
        private readonly EntrySaver $saver,
        private readonly VenueListQuery $venues,
        private readonly MessageBusInterface $commandBus,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('', name: 'portal_entry_start', methods: ['GET', 'POST'])]
    public function start(Request $request, #[CurrentUser] PortalIdentity $identity): Response
    {
        if (!$request->isMethod(Request::METHOD_POST)) {
            return $this->chapter();
        }

        $token = $request->request->all()['_token'] ?? null;
        if (!\is_string($token) || !$this->isCsrfTokenValid(self::TOKEN, $token)) {
            $this->addFlash('error', PortalFlash::message('claims.flash.failed'));

            return $this->redirectToRoute('portal_entry_start', status: Response::HTTP_SEE_OTHER);
        }

        try {
            $id = $this->commandBus->dispatch(new StartEntry($identity->id()))->last(HandledStamp::class)?->getResult();
        } catch (HandlerFailedException $failure) {
            $previous = $failure->getPrevious();
            if (!$previous instanceof TooManyUnfinishedLocations) {
                throw $failure;
            }

            return $this->chapter(error: $this->tooMany($previous));
        }
        \assert(\is_string($id));

        return $this->toScreen($id, EntryScreen::Kind);
    }

    #[Route('/{draft}', name: 'portal_entry_draft', requirements: ['draft' => Requirement::UUID], methods: ['GET'])]
    public function draft(string $draft, #[CurrentUser] PortalIdentity $identity): Response
    {
        $view = $this->drafts->find($draft, $identity->id()) ?? throw $this->createNotFoundException();

        return $this->chapter($view);
    }

    #[Route('/{draft}/{screen}', name: 'portal_entry_draft_screen', requirements: ['draft' => Requirement::UUID, 'screen' => EntryScreen::DRAFT_REQUIREMENT], methods: ['GET', 'POST'])]
    public function screen(string $draft, EntryScreen $screen, Request $request, #[CurrentUser] PortalIdentity $identity): Response
    {
        $isPost = $request->isMethod(Request::METHOD_POST);
        $view = $this->drafts->find($draft, $identity->id());
        if (null === $view) {
            return $isPost ? $this->toOverview() : throw $this->createNotFoundException();
        }

        $form = $this->forms->forDraft($screen, $view);
        if (!$isPost) {
            return $this->page($screen, $view, $form, missing: $request->query->has('missing'));
        }

        try {
            return $this->save($screen, $view, $form, $request, $identity->id());
        } catch (HandlerFailedException $failure) {
            if ($failure->getPrevious() instanceof EntryDraftNotFound) {
                return $this->toOverview();
            }

            throw $failure;
        }
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function save(EntryScreen $screen, EntryDraftView $draft, FormInterface $form, Request $request, string $portalUserId): Response
    {
        $form->handleRequest($request);
        $leaves = $request->request->has('beenden');

        if (EntryScreen::Address === $screen && !$leaves && !$request->request->has('confirmed') && $form->isSubmitted() && $form->isValid()) {
            $matches = $this->matches($form);
            if ([] !== $matches) {
                return $this->page($screen, $draft, $form, matches: $matches);
            }
        }

        $isLast = EntryScreen::Guests === $screen;
        $next = $leaves || $isLast ? $screen : ($screen->next() ?? $screen);
        if (!$this->saver->intoDraft($form, $draft, $portalUserId, $next)) {
            return $this->page($screen, $draft, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($leaves) {
            $this->addFlash('success', PortalFlash::message('entry.flash.saved'));

            return $this->toOverview();
        }

        return $isLast ? $this->finish($draft->id, $form, $portalUserId) : $this->toScreen($draft->id, $next);
    }

    /**
     * The end of chapter 1. The answers are read again, because the screen just saved is among them.
     *
     * @param FormInterface<mixed> $form
     */
    private function finish(string $draftId, FormInterface $form, string $portalUserId): Response
    {
        $draft = $this->drafts->find($draftId, $portalUserId);
        if (null === $draft) {
            return $this->toOverview();
        }

        $answers = $draft->answers;
        if (null === $answers->name || null === $answers->town) {
            $this->commandBus->dispatch(new SaveEntryDraft($draftId, $portalUserId, [], EntryScreen::Address));

            return $this->toScreen($draftId, EntryScreen::Address, ['missing' => 1]);
        }
        if (null === $answers->capacityMax) {
            $form->get('capacityMax')->addError(new FormError($this->translator->trans('portal.entry.needed', [], 'validators')));

            return $this->page(EntryScreen::Guests, $draft, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $number = $this->commandBus->dispatch(new CreateOwnLocation(
                $portalUserId,
                $answers->name,
                $answers->capacityMax,
                $answers->town,
                $answers->canton?->value,
                draftId: $draftId,
                street: $answers->street,
                mainKind: $answers->kind,
                setting: $answers->setting,
                capacityMin: $answers->capacityMin,
                capacityIdealMin: $answers->capacityIdealMin,
                capacityIdealMax: $answers->capacityIdealMax,
                usage: $answers->usage,
            ))->last(HandledStamp::class)?->getResult();
        } catch (HandlerFailedException $failure) {
            $previous = $failure->getPrevious();
            if ($previous instanceof EntryDraftNotFound) {
                throw $failure;
            }
            $form->addError(new FormError($previous instanceof TooManyUnfinishedLocations ? $this->tooMany($previous) : $this->violation($failure)));

            return $this->page(EntryScreen::Guests, $draft, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        \assert(\is_int($number));

        return $this->redirectToRoute('portal_entry_chapter', ['number' => $number, 'chapter' => 2], Response::HTTP_SEE_OTHER);
    }

    /**
     * @param FormInterface<mixed> $form
     *
     * @return list<VenueListRow> the published locations of that name
     */
    private function matches(FormInterface $form): array
    {
        $name = $form->get('name')->getData();

        return \is_string($name) ? $this->venues->quickSearch($name, self::MATCH_LIMIT, VenueListFilter::STATUS_PUBLISHED) : [];
    }

    private function tooMany(TooManyUnfinishedLocations $refusal): string
    {
        return $this->translator->trans('onboarding.error.too_many', ['limit' => $refusal->limit], 'portal');
    }

    private function violation(HandlerFailedException $failure): string
    {
        $violation = VenueRuleViolation::unwrap($failure);

        return $this->translator->trans($violation->translationKey(), $violation->parameters, 'cms');
    }

    private function toOverview(): Response
    {
        return $this->redirectToRoute('portal_home', status: Response::HTTP_SEE_OTHER);
    }

    /**
     * @param array<string, int> $query
     */
    private function toScreen(string $draftId, EntryScreen $screen, array $query = []): Response
    {
        return $this->redirectToRoute('portal_entry_draft_screen', ['draft' => $draftId, 'screen' => $screen->value] + $query, Response::HTTP_SEE_OTHER);
    }

    /**
     * Without a draft the page starts one, so its «Weiter» is a form.
     */
    private function chapter(?EntryDraftView $draft = null, ?string $error = null): Response
    {
        return $this->render('portal/entry/chapter.html.twig', [
            'chapter' => 1,
            'percent' => 0,
            'starts' => null === $draft,
            'error' => $error,
            'back_href' => null,
            'next_href' => null === $draft ? null : $this->generateUrl('portal_entry_draft_screen', ['draft' => $draft->id, 'screen' => EntryScreen::Kind->value]),
        ], new Response(status: null === $error ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    /**
     * @param FormInterface<mixed> $form
     * @param list<VenueListRow>   $matches
     */
    private function page(EntryScreen $screen, EntryDraftView $draft, FormInterface $form, int $status = Response::HTTP_OK, array $matches = [], bool $missing = false): Response
    {
        $previous = $screen->previous();

        return $this->render('portal/entry/'.$screen->value.'.html.twig', [
            'chapter' => $screen->chapter(),
            'percent' => $screen->progress(),
            'form' => $form,
            'matches' => $matches,
            'missing' => $missing,
            'back_href' => null === $previous
                ? $this->generateUrl('portal_entry_draft', ['draft' => $draft->id])
                : $this->generateUrl('portal_entry_draft_screen', ['draft' => $draft->id, 'screen' => $previous->value]),
        ], new Response(status: $status));
    }
}
