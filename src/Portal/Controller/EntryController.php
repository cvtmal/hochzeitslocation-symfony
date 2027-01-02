<?php

declare(strict_types=1);

namespace App\Portal\Controller;

use App\Cms\Form\HostsPhotoForms;
use App\Cms\Form\PhotoAltData;
use App\Cms\ReadModel\VenueEdit;
use App\Cms\ReadModel\VenueEditQuery;
use App\Cms\ReadModel\VenuePhotosQuery;
use App\Cms\ValueObject\VenueCardSaveOutcome;
use App\Cms\ValueObject\VenueNumber;
use App\Cms\VenueMediaApi;
use App\Cms\VenuePhotoUpload;
use App\Portal\Command\RememberEntryScreen;
use App\Portal\Form\EntryForms;
use App\Portal\Form\EntryPackageData;
use App\Portal\Form\EntrySaver;
use App\Portal\Form\PhotoUploadSaver;
use App\Portal\Form\PhotoUploadType;
use App\Portal\LocationSubmission;
use App\Portal\PackageWish;
use App\Portal\ReadModel\SubmissionQuery;
use App\Portal\ReadModel\SubmissionState;
use App\Portal\Security\PortalIdentity;
use App\Portal\Security\PortalVenueVoter;
use App\Portal\ValueObject\EntryScreen;
use App\Portal\ValueObject\EntrySummary;
use App\Portal\ValueObject\PackageOrder;
use App\Portal\ValueObject\PackageWishOutcome;
use App\Portal\ValueObject\PortalFlash;
use App\Portal\ValueObject\SubmissionStatus;
use App\Shared\Translation\EnabledLocale;
use App\Shared\Translation\LocalizedRoutes;
use App\Venues\Command\AddVenuePhoto;
use App\Venues\Command\RemoveVenueHostsPhoto;
use App\Venues\Exception\VenueRuleViolation;
use App\Venues\ReadModel\VenuePublishGaps;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The entry flow on a location that exists (#97): the bare URL goes on where the manager stopped. Without a stored
 * screen a draft goes to its first empty one and any other location to the Übersicht. A published location has left.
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
        private readonly VenuePhotosQuery $photos,
        private readonly EnabledLocale $locales,
        private readonly PhotoUploadSaver $uploads,
        private readonly HostsPhotoForms $hostsPhoto,
        private readonly RateLimiterFactoryInterface $portalUploadLimiter,
        private readonly MessageBusInterface $commandBus,
        private readonly PackageWish $wish,
        private readonly LocationSubmission $submission,
        private readonly VenuePublishGaps $gaps,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('', name: 'portal_entry', methods: ['GET'])]
    public function resume(int $number): Response
    {
        $edit = $this->venue($number);
        if ($edit->header->isPublished) {
            return $this->toLocation($number);
        }

        $state = $this->submissions->find($edit->header->id);
        $screen = $this->submissions->currentScreen($edit->header->id)
            ?? (SubmissionStatus::Draft === $state?->status ? $this->summary($edit, $state)->firstEmpty() : EntryScreen::Overview);

        return $this->redirect($this->screenUrl($number, $screen));
    }

    #[Route('/kapitel/{chapter}', name: 'portal_entry_chapter', requirements: ['chapter' => '2|3'], methods: ['GET'])]
    public function chapter(int $number, int $chapter): Response
    {
        if ($this->venue($number)->header->isPublished) {
            return $this->toLocation($number);
        }

        $last = EntryScreen::lastBefore($chapter);

        return $this->render('portal/entry/chapter.html.twig', [
            'chapter' => $chapter,
            'percent' => 0,
            'starts' => false,
            'error' => null,
            'back_href' => null === $last ? null : $this->screenUrl($number, $last),
            'next_href' => $this->screenUrl($number, EntryScreen::firstOf($chapter)),
        ]);
    }

    #[Route('/{screen}', name: 'portal_entry_screen', requirements: ['screen' => EntryScreen::REQUIREMENT], methods: ['GET', 'POST'])]
    public function screen(int $number, EntryScreen $screen, Request $request, #[CurrentUser] PortalIdentity $identity): Response
    {
        $edit = $this->venue($number);
        if ($edit->header->isPublished) {
            return $this->toLocation($number);
        }

        if (EntryScreen::Package === $screen) {
            return $this->package($request, $edit, $identity);
        }
        if (EntryScreen::Overview === $screen) {
            return $this->overview($request, $edit, $identity);
        }

        $form = $this->forms->forVenue($screen, $edit, $identity->email());
        if (!$request->isMethod(Request::METHOD_POST)) {
            return $this->page($screen, $edit, $form);
        }

        // Asked first: above `post_max_size` PHP drops the body, and Symfony puts that error on the first form asked.
        if (EntryScreen::Photos === $screen) {
            $upload = $this->createForm(PhotoUploadType::class);
            $upload->handleRequest($request);
            if ($upload->isSubmitted()) {
                return $this->uploads->save($upload, $number, $identity->id())
                    ? $this->redirect($this->screenUrl($number, $screen), Response::HTTP_SEE_OTHER)
                    : $this->page($screen, $edit, $form, Response::HTTP_UNPROCESSABLE_ENTITY, $upload);
            }
        }

        $form->handleRequest($request);
        if (EntryScreen::Contact === $screen) {
            return $this->contact($request, $edit, $form, $identity);
        }

        $leaves = $request->request->has('beenden');
        $outcome = $this->saver->intoVenue($form, $edit, $leaves ? $screen : $screen->next());
        if (VenueCardSaveOutcome::Saved !== $outcome) {
            return $this->refused($screen, $edit, $form, $outcome);
        }

        return $this->goOn($number, $screen, $leaves);
    }

    /**
     * The fields and the hosts' photo travel in one form. The fields are saved first, because saving the photo changes
     * the token they carry; until the photo is in, the entry resumes here.
     *
     * @param FormInterface<mixed> $form the handled form
     */
    private function contact(Request $request, VenueEdit $edit, FormInterface $form, PortalIdentity $identity): Response
    {
        $screen = EntryScreen::Contact;
        $number = $edit->number();
        $removes = $request->request->has('foto-entfernen');
        $stays = $removes || $request->request->has('foto-hochladen');
        $leaves = $request->request->has('beenden');
        $uploads = !$removes && null !== $form->get('file')->getData();

        if ($uploads && !$this->portalUploadLimiter->create($identity->id())->consume()->isAccepted()) {
            $this->hostsPhoto->refuse($form, 'portal.photo.rate_limited');

            return $this->page($screen, $edit, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $outcome = $this->saver->intoVenue($form, $edit, $uploads || $stays || $leaves ? $screen : $screen->next());
        if (VenueCardSaveOutcome::Saved !== $outcome) {
            return $this->refused($screen, $edit, $form, $outcome);
        }
        if ($uploads && !$this->hostsPhoto->save($form, $number)) {
            return $this->page($screen, $edit, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if ($removes) {
            $this->commandBus->dispatch(new RemoveVenueHostsPhoto($number));
        }
        if ($stays) {
            return $this->redirect($this->screenUrl($number, $screen), Response::HTTP_SEE_OTHER);
        }
        if ($uploads && !$leaves) {
            $this->commandBus->dispatch(new RememberEntryScreen($number, $screen->next()));
        }

        return $this->goOn($number, $screen, $leaves);
    }

    private function package(Request $request, VenueEdit $edit, PortalIdentity $identity): Response
    {
        $screen = EntryScreen::Package;
        $state = $this->submissions->find($edit->header->id);
        $form = $this->forms->package($edit, $this->wish->selected($edit, $state, $identity->id()));
        if (!$request->isMethod(Request::METHOD_POST)) {
            return $this->page($screen, $edit, $form);
        }

        $form->handleRequest($request);
        $data = $form->getData();
        if (!$form->isSubmitted() || !$form->isValid() || !$data instanceof EntryPackageData || null === $data->package) {
            return $this->page($screen, $edit, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $outcome = $this->wish->request($edit, $state, $data->package, $identity->id());
        $refusal = match ($outcome) {
            PackageWishOutcome::RateLimited => ['offer.form.error.rate_limited', Response::HTTP_TOO_MANY_REQUESTS],
            PackageWishOutcome::InReview => ['entry.screen.package.in_review', Response::HTTP_UNPROCESSABLE_ENTITY],
            default => null,
        };
        if (null !== $refusal) {
            $form->addError(new FormError($this->translator->trans($refusal[0], [], 'portal')));

            return $this->page($screen, $edit, $form, $refusal[1]);
        }

        $leaves = $request->request->has('beenden');
        $this->commandBus->dispatch(new RememberEntryScreen($edit->number(), $leaves ? $screen : $screen->next()));
        if (PackageWishOutcome::Sent === $outcome) {
            // Without a row nothing is remembered, so the Übersicht has no order and the team takes over.
            $this->addFlash('success', PortalFlash::message(null === $state ? 'entry.flash.package_requested' : 'entry.flash.package_noted'));
        }

        return $this->goOn($edit->number(), $screen, $leaves);
    }

    /**
     * The one screen that checks, and with a paid package the one that orders (#131). Opening it stores nothing, and a
     * location in review has nothing to send. An order counts only at the price the page showed.
     */
    private function overview(Request $request, VenueEdit $edit, PortalIdentity $identity): Response
    {
        $here = $this->screenUrl($edit->number(), EntryScreen::Overview);
        $state = $this->submissions->find($edit->header->id);
        if (SubmissionStatus::Submitted === $state?->status) {
            $order = PackageOrder::placed($state->requestedPackage, $state->firstSubmittedAt);

            return $request->isMethod(Request::METHOD_POST) ? $this->redirect($here, Response::HTTP_SEE_OTHER) : $this->renderOverview($edit, $state, $order, null);
        }

        $now = $this->clock->now();
        $order = PackageOrder::of($state?->requestedPackage, $state?->firstSubmittedAt, $now);
        $form = $this->forms->submission($edit, $order);
        $shown = $form->get('amount')->getData();
        if (!$request->isMethod(Request::METHOD_POST)) {
            return $this->renderOverview($edit, $state, $order, $form);
        }

        $form->handleRequest($request);
        if ($form->isSubmitted() && $shown !== $form->get('amount')->getData()) {
            $form = $this->forms->submission($edit, $order);
            $form->addError(new FormError($this->translator->trans('entry.order.changed', [], 'portal')));

            return $this->renderOverview($edit, $state, $order, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->renderOverview($edit, $state, $order, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Only the inquiry address is asked for here; the publish rule itself belongs to the command.
        $missing = $this->missing($edit, $state);
        if (!\in_array(EntrySummary::MISSING_INQUIRY_EMAIL, $missing, true)) {
            $outcome = null === $order->package ? VenueCardSaveOutcome::Saved : $this->saver->intoVenue($form, $edit, EntryScreen::Overview);
            if (VenueCardSaveOutcome::Saved !== $outcome) {
                return $this->renderOverview($edit, $state, $order, $form, self::refusal($outcome));
            }

            try {
                $this->submission->submit($edit, $identity, $now);

                return $this->redirect($here, Response::HTTP_SEE_OTHER);
            } catch (VenueRuleViolation $violation) {
                $missing = $violation->missing;
            }
        }

        $names = array_map(fn (string $code): string => EntrySummary::MISSING_INQUIRY_EMAIL === $code
            ? $this->translator->trans('onboarding.check.inquiry_email', [], 'portal')
            : $this->translator->trans('editor.checklist.item.'.$code, [], 'cms'), $missing);
        $form->addError(new FormError($this->translator->trans('onboarding.check.refused', ['missing' => implode(', ', $names)], 'portal')));

        return $this->renderOverview($edit, $state, $order, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * What a submission still needs. The inquiry address stops a draft only: a location that has been through the
     * review, or was claimed, gets a hint.
     *
     * @return list<string> gap codes
     */
    private function missing(VenueEdit $edit, ?SubmissionState $state): array
    {
        $missing = $this->gaps->missing($edit->header->id);
        if (SubmissionStatus::Draft === $state?->status && null === $edit->inquiryEmail) {
            $missing[] = EntrySummary::MISSING_INQUIRY_EMAIL;
        }

        return $missing;
    }

    private function summary(VenueEdit $edit, ?SubmissionState $state): EntrySummary
    {
        return EntrySummary::of($edit, $this->locales->default(), $state?->requestedPackage);
    }

    /**
     * @param FormInterface<mixed>|null $form null while the location is in review
     */
    private function renderOverview(VenueEdit $edit, ?SubmissionState $state, PackageOrder $order, ?FormInterface $form, int $status = Response::HTTP_OK): Response
    {
        $screen = EntryScreen::Overview;

        return $this->render('portal/entry/uebersicht.html.twig', [
            'chapter' => $screen->chapter(),
            'percent' => $screen->progress(),
            'back_href' => $this->urlBefore($edit->number(), $screen),
            'number' => $edit->number(),
            'state' => $state,
            'order' => $order,
            'rows' => $this->summary($edit, $state)->rows(),
            'missing' => $this->missing($edit, $state),
            'hint_inquiry' => SubmissionStatus::Draft !== $state?->status && null === $edit->inquiryEmail,
        ] + (null === $form ? ['next_href' => $this->generateUrl('portal_home')] : ['form' => $form]), new Response(status: $status));
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function refused(EntryScreen $screen, VenueEdit $edit, FormInterface $form, VenueCardSaveOutcome $outcome): Response
    {
        return $this->page($screen, $edit, $form, self::refusal($outcome));
    }

    private static function refusal(VenueCardSaveOutcome $outcome): int
    {
        return VenueCardSaveOutcome::Stale === $outcome ? Response::HTTP_CONFLICT : Response::HTTP_UNPROCESSABLE_ENTITY;
    }

    private function goOn(int $number, EntryScreen $screen, bool $leaves): RedirectResponse
    {
        if ($leaves) {
            $this->addFlash('success', PortalFlash::message('entry.flash.saved'));

            return $this->redirectToRoute('portal_home', status: Response::HTTP_SEE_OTHER);
        }

        return $this->redirect($this->urlAfter($number, $screen), Response::HTTP_SEE_OTHER);
    }

    /**
     * A chapter ends on the page of the next one.
     */
    private function urlAfter(int $number, EntryScreen $screen): string
    {
        $next = $screen->next() ?? $screen;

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
     * @param FormInterface<mixed>      $form
     * @param FormInterface<mixed>|null $upload
     */
    private function page(EntryScreen $screen, VenueEdit $edit, FormInterface $form, int $status = Response::HTTP_OK, ?FormInterface $upload = null): Response
    {
        $context = match ($screen) {
            EntryScreen::Photos => $this->photoContext($edit, $upload ?? $this->createForm(PhotoUploadType::class)),
            EntryScreen::Contact => ['hosts_photo' => $edit->hostsPhoto, 'venue' => $edit->header],
            EntryScreen::Package => $this->packageContext($edit),
            default => [],
        };

        return $this->render('portal/entry/'.$screen->value.'.html.twig', [
            'chapter' => $screen->chapter(),
            'percent' => $screen->progress(),
            'form' => $form,
            'back_href' => $this->urlBefore($edit->number(), $screen),
        ] + $context, new Response(status: $status));
    }

    /**
     * @return array<string, mixed>
     */
    private function packageContext(VenueEdit $edit): array
    {
        $state = $this->submissions->find($edit->header->id);

        return [
            'requested' => $state?->requestedPackage,
            'price_day' => $state?->firstSubmittedAt,
            'in_review' => SubmissionStatus::Submitted === $state?->status,
        ];
    }

    /**
     * What `_photo_manager.html.twig` lists, without rooms, and the form for a browser without JavaScript.
     *
     * @param FormInterface<mixed> $upload
     *
     * @return array<string, mixed>
     */
    private function photoContext(VenueEdit $edit, FormInterface $upload): array
    {
        $view = $this->photos->forVenue($edit->number(), $this->locales->default()) ?? throw $this->createNotFoundException();

        return [
            'upload_form' => $upload,
            'venue' => $edit->header,
            'photos' => $view->photosArray(),
            'rooms' => [],
            'locale_codes' => $this->locales->all(),
            'default_locale' => $this->locales->default(),
            'id_placeholder' => VenueMediaApi::ID_PLACEHOLDER,
            'max_bytes' => VenuePhotoUpload::MAX_BYTES,
            'accept' => implode(',', array_keys(AddVenuePhoto::EXTENSIONS)),
            'alt_max' => PhotoAltData::ALT_MAX,
        ];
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
}
