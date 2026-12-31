<?php

declare(strict_types=1);

namespace App\Cms\Controller;

use App\Admin\ReadModel\AuditLogQuery;
use App\Cms\Form\HostsPhotoForms;
use App\Cms\Form\VenueCardSaver;
use App\Cms\Form\VenueEditorForms;
use App\Cms\ReadModel\VenueEdit;
use App\Cms\ReadModel\VenueEditQuery;
use App\Cms\ValueObject\CmsFlash;
use App\Cms\ValueObject\FormAreas;
use App\Cms\ValueObject\VenueCard;
use App\Cms\ValueObject\VenueCardSaveOutcome;
use App\Cms\ValueObject\VenueNumber;
use App\Shared\Security\ContentSecurityPolicy;
use App\Shared\Translation\EnabledLocale;
use App\Shared\Translation\LocalizedRoutes;
use App\Venues\ValueObject\GooglePlaceId;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The venue editor (CMS-2): one page of cards, each with its own form, POST route and `Venues` command
 * (D9, D24). A save redirects to `…/{number}#<anchor>`; a failed one re-renders the page with that card
 * bound (422, or 409 for a stale save) and the others fresh. Input equal to what was loaded dispatches
 * nothing, so an idle click leaves no audit row and no `cms_edited_at` (D11).
 *
 * Every route carries the CSP `pinmap` (#85): the page and every failed card save render the address card's
 * swisstopo pin map.
 */
#[IsGranted('ROLE_EDITOR')]
#[Route('/admin/locations/{number}', requirements: ['number' => VenueNumber::REQUIREMENT], defaults: [ContentSecurityPolicy::ROUTE_ATTRIBUTE => ContentSecurityPolicy::PIN_MAP], options: [LocalizedRoutes::UNLOCALIZED => true])]
final class VenueEditController extends AbstractController
{
    private const int HISTORY_LIMIT = 3;

    public function __construct(
        private readonly VenueEditQuery $edits,
        private readonly VenueEditorForms $forms,
        private readonly AuditLogQuery $auditLog,
        private readonly VenueCardSaver $saver,
        private readonly HostsPhotoForms $hostsPhoto,
        private readonly TranslatorInterface $translator,
        private readonly EnabledLocale $locales,
    ) {
    }

    #[Route('', name: 'admin_locations_edit', methods: ['GET'])]
    public function edit(int $number): Response
    {
        return $this->renderEditor($this->venue($number));
    }

    #[Route('/stammdaten', name: 'admin_locations_basics', methods: ['POST'])]
    public function basics(int $number, Request $request): Response
    {
        return $this->save(VenueCard::Basics, $number, $request);
    }

    #[Route('/texte', name: 'admin_locations_texts', methods: ['POST'])]
    public function texts(int $number, Request $request): Response
    {
        return $this->save(VenueCard::Texts, $number, $request);
    }

    #[Route('/adresse', name: 'admin_locations_address', methods: ['POST'])]
    public function address(int $number, Request $request): Response
    {
        return $this->save(VenueCard::Address, $number, $request);
    }

    #[Route('/merkmale', name: 'admin_locations_terms', methods: ['POST'])]
    public function terms(int $number, Request $request): Response
    {
        return $this->save(VenueCard::Terms, $number, $request);
    }

    #[Route('/hochzeit', name: 'admin_locations_wedding', methods: ['POST'])]
    public function wedding(int $number, Request $request): Response
    {
        return $this->save(VenueCard::Wedding, $number, $request);
    }

    #[Route('/preise', name: 'admin_locations_prices', methods: ['POST'])]
    public function prices(int $number, Request $request): Response
    {
        return $this->save(VenueCard::Prices, $number, $request);
    }

    #[Route('/hochzeitspakete', name: 'admin_locations_wedding_packages', methods: ['POST'])]
    public function weddingPackages(int $number, Request $request): Response
    {
        return $this->save(VenueCard::WeddingPackages, $number, $request);
    }

    #[Route('/fragen-video', name: 'admin_locations_story', methods: ['POST'])]
    public function story(int $number, Request $request): Response
    {
        return $this->save(VenueCard::Story, $number, $request);
    }

    #[Route('/partner', name: 'admin_locations_partners', methods: ['POST'])]
    public function partners(int $number, Request $request): Response
    {
        return $this->save(VenueCard::Partners, $number, $request);
    }

    #[Route('/kontakt', name: 'admin_locations_contact', methods: ['POST'])]
    public function contact(int $number, Request $request): Response
    {
        return $this->save(VenueCard::Contact, $number, $request);
    }

    #[Route('/haeufige-fragen', name: 'admin_locations_faq', methods: ['POST'])]
    public function faq(int $number, Request $request): Response
    {
        return $this->save(VenueCard::Faq, $number, $request);
    }

    #[Route('/rechnung', name: 'admin_locations_billing', methods: ['POST'])]
    public function billing(int $number, Request $request): Response
    {
        return $this->save(VenueCard::Billing, $number, $request);
    }

    #[Route('/angebot', name: 'admin_locations_offer', methods: ['POST'])]
    public function offer(int $number, Request $request): Response
    {
        return $this->save(VenueCard::Offer, $number, $request);
    }

    #[Route('/google-bewertung', name: 'admin_locations_google', methods: ['POST'])]
    public function google(int $number, Request $request): Response
    {
        return $this->save(VenueCard::Google, $number, $request);
    }

    #[Route('/regionen', name: 'admin_locations_regions', methods: ['POST'])]
    public function regions(int $number, Request $request): Response
    {
        return $this->save(VenueCard::Regions, $number, $request);
    }

    #[Route('/paket', name: 'admin_locations_package', methods: ['POST'])]
    public function package(int $number, Request $request): Response
    {
        return $this->save(VenueCard::Package, $number, $request);
    }

    #[Route('/gastgeber-foto', name: 'admin_locations_hosts_photo', methods: ['POST'])]
    public function hostsPhoto(int $number, Request $request): Response
    {
        $edit = $this->venue($number);
        $form = $this->hostsPhoto->upload();
        $form->handleRequest($request);
        if (!$this->hostsPhoto->save($form, $number)) {
            return $this->renderEditor($edit, status: Response::HTTP_UNPROCESSABLE_ENTITY, hostsPhoto: $form);
        }
        $this->addFlash('success', CmsFlash::message('hosts_photo.flash.saved'));

        return $this->toHostsPhoto($number);
    }

    #[Route('/gastgeber-foto/entfernen', name: 'admin_locations_hosts_photo_remove', methods: ['POST'])]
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
        return $this->redirect($this->generateUrl('admin_locations_edit', ['number' => $number]).'#'.HostsPhotoForms::ANCHOR, Response::HTTP_SEE_OTHER);
    }

    private function save(VenueCard $card, int $number, Request $request): Response
    {
        $edit = $this->venue($number);
        $form = $this->forms->form($card, $edit);
        $form->handleRequest($request);

        return match ($this->saver->save($form, $number, $edit)) {
            VenueCardSaveOutcome::Invalid => $this->renderEditor($edit, $card, $form, Response::HTTP_UNPROCESSABLE_ENTITY),
            VenueCardSaveOutcome::Stale => $this->renderEditor($edit, $card, $form, Response::HTTP_CONFLICT, stale: true),
            VenueCardSaveOutcome::Unchanged => $this->savedTo($card, $number, 'editor.unchanged'),
            VenueCardSaveOutcome::Saved => $this->savedTo($card, $number, 'editor.saved'),
        };
    }

    /**
     * Verlauf: German labels per command (`history.command.<CommandName>`), because the audit log names the
     * PHP class. A command without a label (#25's, before it adds its own) reads as the fallback.
     *
     * @return list<array{actor: string, action: string, at: \DateTimeImmutable}>
     */
    private function history(int $number): array
    {
        $catalogue = $this->translator instanceof TranslatorBagInterface ? $this->translator->getCatalogue() : null;
        $entries = [];
        foreach ($this->auditLog->forSubject('venue', (string) $number, self::HISTORY_LIMIT) as $row) {
            $key = 'history.command.'.$row->commandName();
            $entries[] = [
                'actor' => $row->actorName ?? $this->translator->trans('history.actor.'.$row->actorType->value, [], 'cms'),
                'action' => $this->translator->trans(true === $catalogue?->has($key, 'cms') ? $key : 'history.command.fallback', [], 'cms'),
                'at' => $row->createdAt,
            ];
        }

        return $entries;
    }

    private function venue(int $number): VenueEdit
    {
        return $this->edits->find($number) ?? throw $this->createNotFoundException();
    }

    private function savedTo(VenueCard $card, int $number, string $flash): RedirectResponse
    {
        $this->addFlash('success', CmsFlash::message($flash, ['card' => CmsFlash::message('editor.card.'.$card->value)]));

        return $this->redirect($this->generateUrl('admin_locations_edit', ['number' => $number]).'#'.$card->anchor());
    }

    /**
     * @param FormInterface<mixed>|null $boundForm
     * @param FormInterface<mixed>|null $hostsPhoto the refused upload of the hosts' photo
     */
    private function renderEditor(VenueEdit $edit, ?VenueCard $bound = null, ?FormInterface $boundForm = null, int $status = Response::HTTP_OK, bool $stale = false, ?FormInterface $hostsPhoto = null): Response
    {
        $locales = [];
        foreach ($this->locales->all() as $locale) {
            $locales[] = ['code' => $locale, 'label' => $this->translator->trans('editor.locale.'.$locale, [], 'cms')];
        }

        return $this->render('admin/cms/venue/edit.html.twig', [
            'venue' => $edit->header,
            'edit' => $edit,
            'forms' => $this->forms->views($edit, $bound, $boundForm),
            'bound_card' => $bound?->value,
            'hosts_photo_form' => ($hostsPhoto ?? $this->hostsPhoto->upload())->createView(),
            'hosts_photo_remove_form' => $this->hostsPhoto->removal()->createView(),
            'stale' => $stale,
            'locales' => $locales,
            'missing' => $edit->missingForPublish($this->locales->default()),
            'history' => $this->history($edit->number()),
            'cards' => VenueCard::cases(),
            'google_check_url' => null === $edit->googlePlaceId ? null : GooglePlaceId::mapsUrl($edit->header->name, $edit->googlePlaceId),
            'areas' => FormAreas::index(fn (string $target): string => str_starts_with($target, FormAreas::PAGE)
                ? $this->generateUrl(substr($target, \strlen(FormAreas::PAGE)), ['number' => $edit->number()])
                : '#'.VenueCard::from($target)->anchor()),
        ], new Response(status: $status));
    }
}
