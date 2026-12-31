<?php

declare(strict_types=1);

namespace App\Portal\Controller;

use App\Cms\Form\HostsPhotoForms;
use App\Cms\ReadModel\VenueEdit;
use App\Cms\ReadModel\VenueEditQuery;
use App\Cms\ValueObject\CmsFlash;
use App\Cms\ValueObject\FormAreas;
use App\Cms\ValueObject\VenueNumber;
use App\Portal\Form\LocationForms;
use App\Portal\Form\LocationFormSaver;
use App\Portal\ReadModel\SubmissionQuery;
use App\Portal\Security\PortalIdentity;
use App\Portal\Security\PortalVenueVoter;
use App\Portal\ValueObject\LocationCard;
use App\Portal\ValueObject\LocationSaveResult;
use App\Portal\ValueObject\PortalFlash;
use App\Portal\ValueObject\ProfileCompleteness;
use App\Shared\Security\ContentSecurityPolicy;
use App\Shared\Translation\EnabledLocale;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The manager's editor (POR-8): one page of cards in one form (#86, R-44), each card with its own `Venues` command,
 * saved by `LocationFormSaver` over staff's `VenueCardSaver`. The voter decides access. A save redirects to the page
 * with one toast; a failed one re-renders the page with the cards that were not saved bound (422, or 409 for a
 * stale save).
 *
 * Every route carries the CSP `pinmap` (#85): the page and a failed save render the address card's swisstopo pin map.
 */
#[IsGranted(PortalVenueVoter::EDIT, subject: 'number')]
#[Route('/konto/locations/{number}', requirements: ['number' => VenueNumber::REQUIREMENT], defaults: [ContentSecurityPolicy::ROUTE_ATTRIBUTE => ContentSecurityPolicy::PIN_MAP], options: [LocalizedRoutes::UNLOCALIZED => true])]
final class LocationEditController extends AbstractController
{
    public function __construct(
        private readonly VenueEditQuery $edits,
        private readonly LocationForms $forms,
        private readonly LocationFormSaver $saver,
        private readonly TranslatorInterface $translator,
        private readonly EnabledLocale $locales,
        private readonly SubmissionQuery $submissions,
        private readonly HostsPhotoForms $hostsPhoto,
        private readonly RateLimiterFactoryInterface $portalUploadLimiter,
    ) {
    }

    #[Route('', name: 'portal_location', methods: ['GET'])]
    public function show(int $number): Response
    {
        return $this->renderEditor($this->venue($number));
    }

    /**
     * The page's one form (#86): every touched card saves through its own command, in page order. All saved, or
     * nothing touched: a toast and back to the page. Otherwise the page again, the cards that were not saved with
     * their input, 422, or 409 when the save stopped at a stale card.
     */
    #[Route('', name: 'portal_location_save', methods: ['POST'])]
    public function save(int $number, Request $request): Response
    {
        $edit = $this->venue($number);
        $forms = $this->forms->bindAll($edit, $request);
        $result = $this->saver->save($forms, $number, $edit);

        if ($result->isComplete()) {
            $this->addFlash('success', [] === $result->saved
                ? PortalFlash::message('location.unchanged')
                : PortalFlash::message('location.saved', ['cards' => $this->titles($result->saved)]));

            return $this->redirectToRoute('portal_location', ['number' => $number]);
        }

        $bound = [];
        foreach ($result->notSaved() as $card) {
            $bound[$card->value] = $forms[$card->value];
        }
        // The other cards show what is stored now. The bound ones take the new token only after a saved card of
        // this request moved it, so a real conflict stays one.
        $shown = $this->venue($number);

        return $this->renderEditor(
            $shown,
            $bound,
            $result->stale ? Response::HTTP_CONFLICT : Response::HTTP_UNPROCESSABLE_ENTITY,
            $result,
            [] === $result->saved ? null : $shown->loadedAt,
        );
    }

    /**
     * The hosts' photo (#96) has forms of its own below the page's one form. The limiter comes first, so every attempt
     * counts, as in the photo API.
     */
    #[Route('/gastgeber-foto', name: 'portal_location_hosts_photo', methods: ['POST'])]
    public function hostsPhoto(int $number, Request $request, #[CurrentUser] PortalIdentity $identity): Response
    {
        $edit = $this->venue($number);
        $form = $this->hostsPhoto->upload();
        $form->handleRequest($request);
        $saved = $this->portalUploadLimiter->create($identity->id())->consume(1)->isAccepted()
            ? $this->hostsPhoto->save($form, $number)
            : $this->hostsPhoto->refuse($form, 'portal.photo.rate_limited');
        if (!$saved) {
            return $this->renderEditor($edit, status: Response::HTTP_UNPROCESSABLE_ENTITY, hostsPhoto: $form);
        }
        $this->addFlash('success', CmsFlash::message('hosts_photo.flash.saved'));

        return $this->toHostsPhoto($number);
    }

    #[Route('/gastgeber-foto/entfernen', name: 'portal_location_hosts_photo_remove', methods: ['POST'])]
    public function removeHostsPhoto(int $number, Request $request): Response
    {
        $this->venue($number);
        $form = $this->hostsPhoto->removal();
        $form->handleRequest($request);
        if ($this->hostsPhoto->remove($form, $number)) {
            $this->addFlash('success', CmsFlash::message('hosts_photo.flash.removed'));
        } else {
            $this->addFlash('error', CmsFlash::message('hosts_photo.flash.failed'));
        }

        return $this->toHostsPhoto($number);
    }

    private function toHostsPhoto(int $number): RedirectResponse
    {
        return $this->redirect($this->generateUrl('portal_location', ['number' => $number]).'#'.HostsPhotoForms::ANCHOR, Response::HTTP_SEE_OTHER);
    }

    private function venue(int $number): VenueEdit
    {
        return $this->edits->find($number) ?? throw $this->createNotFoundException();
    }

    /**
     * The cards' titles as the page shows them, joined for a toast.
     *
     * @param list<LocationCard> $cards
     */
    private function titles(array $cards): string
    {
        return implode(', ', array_map(fn (LocationCard $card): string => $this->translator->trans('editor.card.'.$card->value, [], 'cms'), $cards));
    }

    /**
     * @param array<string, FormInterface<mixed>> $bound      the cards re-rendered with their input, keyed by value
     * @param FormInterface<mixed>|null           $hostsPhoto the refused upload of the hosts' photo
     */
    private function renderEditor(VenueEdit $edit, array $bound = [], int $status = Response::HTTP_OK, ?LocationSaveResult $result = null, ?string $loadedAt = null, ?FormInterface $hostsPhoto = null): Response
    {
        $locales = [];
        foreach ($this->locales->all() as $locale) {
            $locales[] = ['code' => $locale, 'label' => $this->translator->trans('editor.locale.'.$locale, [], 'cms')];
        }
        $notice = null;
        if (null !== $result && [] !== $result->saved) {
            $notice = $this->translator->trans('location.partly_saved', [
                'saved' => $this->titles($result->saved),
                'failed' => $this->titles($result->notSaved()),
            ], 'portal');
        }

        return $this->render('portal/location/edit.html.twig', [
            'venue' => $edit->header,
            'submission' => $this->submissions->find($edit->header->id),
            'edit' => $edit,
            'forms' => $this->forms->views($edit, $bound),
            'hosts_photo_form' => ($hostsPhoto ?? $this->hostsPhoto->upload())->createView(),
            'hosts_photo_remove_form' => $this->hostsPhoto->removal()->createView(),
            'offline_form' => $this->forms->offlineForm($edit->number())->createView(),
            'stale' => null !== $result && $result->stale,
            'failed' => array_map(static fn (LocationCard $card): string => $card->value, $result->failed ?? []),
            'loaded_at' => $loadedAt,
            'notice' => $notice,
            'dirty' => null !== $result,
            'cards' => LocationCard::cases(),
            'locales' => $locales,
            'areas' => $this->areas($edit->number()),
            'completeness' => ProfileCompleteness::of($edit, $this->locales->default()),
        ], new Response(status: $status));
    }

    /**
     * The editor's index "Felder nach Bereich": a field links to its card when /konto has that card, the photos
     * page to /konto's own; the staff-only cards and pages are plain text.
     *
     * @return list<array{name: string, fields: list<array{name: string, href: ?string}>}>
     */
    private function areas(int $number): array
    {
        return FormAreas::index(function (string $target) use ($number): ?string {
            if (FormAreas::PAGE.'admin_locations_photos' === $target) {
                return $this->generateUrl('portal_location_photos', ['number' => $number]);
            }
            $card = LocationCard::tryFrom($target);

            return null === $card ? null : '#'.$card->anchor();
        });
    }
}
