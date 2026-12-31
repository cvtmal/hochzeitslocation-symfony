<?php

declare(strict_types=1);

namespace App\Portal\Controller;

use App\Cms\ReadModel\VenueEdit;
use App\Cms\ReadModel\VenueEditQuery;
use App\Cms\ValueObject\VenueCardSaveOutcome;
use App\Cms\ValueObject\VenueNumber;
use App\Portal\Form\EntryForms;
use App\Portal\Form\EntrySaver;
use App\Portal\ReadModel\SubmissionQuery;
use App\Portal\Security\PortalVenueVoter;
use App\Portal\ValueObject\EntryScreen;
use App\Portal\ValueObject\PortalFlash;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The entry flow on a location that exists (#97): the bare URL goes on where the manager stopped. A screen that is not
 * built yet, and no stored screen, lead to the old wizard, which derives its own step. A published location has left.
 */
#[IsGranted(PortalVenueVoter::EDIT, subject: 'number')]
#[Route('/konto/locations/{number}/eintragen', requirements: ['number' => VenueNumber::REQUIREMENT], options: [LocalizedRoutes::UNLOCALIZED => true])]
final class EntryController extends AbstractController
{
    public function __construct(
        private readonly VenueEditQuery $edits,
        private readonly SubmissionQuery $submissions,
        private readonly EntryForms $forms,
        private readonly EntrySaver $saver,
    ) {
    }

    #[Route('', name: 'portal_entry', methods: ['GET'])]
    public function resume(int $number): Response
    {
        $edit = $this->venue($number);
        if ($edit->header->isPublished) {
            return $this->toLocation($number);
        }

        $screen = $this->submissions->currentScreen($edit->header->id);

        return $this->redirect(true === $screen?->isBuilt() ? $this->screenUrl($number, $screen) : $this->wizardUrl($number));
    }

    #[Route('/kapitel/{chapter}', name: 'portal_entry_chapter', requirements: ['chapter' => '2|3'], methods: ['GET'])]
    public function chapter(int $number, int $chapter): Response
    {
        if ($this->venue($number)->header->isPublished) {
            return $this->toLocation($number);
        }

        $first = EntryScreen::firstBuiltOf($chapter);
        $last = EntryScreen::lastBuiltBefore($chapter);

        return $this->render('portal/entry/chapter.html.twig', [
            'chapter' => $chapter,
            'percent' => 0,
            'starts' => false,
            'error' => null,
            'back_href' => null === $last ? null : $this->screenUrl($number, $last),
            'next_href' => null === $first ? $this->wizardUrl($number) : $this->screenUrl($number, $first),
        ]);
    }

    #[Route('/{screen}', name: 'portal_entry_screen', requirements: ['screen' => EntryScreen::REQUIREMENT], methods: ['GET', 'POST'])]
    public function screen(int $number, EntryScreen $screen, Request $request): Response
    {
        $edit = $this->venue($number);
        if ($edit->header->isPublished) {
            return $this->toLocation($number);
        }
        if (!$screen->isBuilt()) {
            return $this->redirect($this->wizardUrl($number));
        }

        $form = $this->forms->forVenue($screen, $edit);
        if (!$request->isMethod(Request::METHOD_POST)) {
            return $this->page($screen, $number, $form);
        }

        $form->handleRequest($request);
        $leaves = $request->request->has('beenden');
        $outcome = $this->saver->intoVenue($form, $edit, $leaves ? $screen : $screen->next());
        if (VenueCardSaveOutcome::Saved !== $outcome) {
            return $this->page($screen, $number, $form, VenueCardSaveOutcome::Stale === $outcome ? Response::HTTP_CONFLICT : Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($leaves) {
            $this->addFlash('success', PortalFlash::message('entry.flash.saved'));

            return $this->redirectToRoute('portal_home', status: Response::HTTP_SEE_OTHER);
        }

        return $this->redirect($this->urlAfter($number, $screen), Response::HTTP_SEE_OTHER);
    }

    /**
     * A chapter ends on the page of the next one, chapter 1 also while nothing of chapter 2 is built.
     */
    private function urlAfter(int $number, EntryScreen $screen): string
    {
        $next = $screen->next();
        if (null === $next) {
            return 1 === $screen->chapter() ? $this->chapterUrl($number, 2) : $this->wizardUrl($number);
        }

        return $next->chapter() === $screen->chapter() ? $this->screenUrl($number, $next) : $this->chapterUrl($number, $next->chapter());
    }

    /**
     * The page of chapter 1 has no address with a number, so `art` goes back to the overview.
     */
    private function urlBefore(int $number, EntryScreen $screen): string
    {
        $previous = $screen->previous();
        if ($previous?->chapter() === $screen->chapter()) {
            return $this->screenUrl($number, $previous);
        }

        return 1 === $screen->chapter() ? $this->generateUrl('portal_home') : $this->chapterUrl($number, $screen->chapter());
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function page(EntryScreen $screen, int $number, FormInterface $form, int $status = Response::HTTP_OK): Response
    {
        return $this->render('portal/entry/'.$screen->value.'.html.twig', [
            'chapter' => $screen->chapter(),
            'percent' => $screen->progress(),
            'form' => $form,
            'back_href' => $this->urlBefore($number, $screen),
        ], new Response(status: $status));
    }

    private function venue(int $number): VenueEdit
    {
        return $this->edits->find($number) ?? throw $this->createNotFoundException();
    }

    private function toLocation(int $number): RedirectResponse
    {
        return $this->redirectToRoute('portal_location', ['number' => $number]);
    }

    private function screenUrl(int $number, EntryScreen $screen): string
    {
        return $this->generateUrl('portal_entry_screen', ['number' => $number, 'screen' => $screen->value]);
    }

    private function chapterUrl(int $number, int $chapter): string
    {
        return $this->generateUrl('portal_entry_chapter', ['number' => $number, 'chapter' => $chapter]);
    }

    private function wizardUrl(int $number): string
    {
        return $this->generateUrl('portal_location_setup', ['number' => $number]);
    }
}
