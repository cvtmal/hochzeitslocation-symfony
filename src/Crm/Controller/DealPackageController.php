<?php

declare(strict_types=1);

namespace App\Crm\Controller;

use App\Crm\Command\ApplyDealPackage;
use App\Crm\Exception\DealNotFound;
use App\Crm\Exception\DealPackageNotApplicable;
use App\Crm\Exception\StaleProperty;
use App\Crm\Form\ReturnPath;
use App\Crm\ReadModel\DealPackageOfferQuery;
use App\Crm\ValueObject\CrmFlash;
use App\Shared\Translation\LocalizedRoutes;
use App\Venues\Event\VenueEvents;
use App\Venues\ValueObject\Package;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * "Paket auf Eintrag anwenden" (CRM-8, D20), one plain form with PRG: the record's menu posts it, and so does the
 * board's won prompt. `expected` is the venue's package the prompt showed, `return_to` goes through `ReturnPath` (P11).
 * A refused command rolled back, so it leaves no audit row.
 *
 * The venue gets the deal's package (#65, D6, G15): when the handler answers true, `PaidPackageSet` goes out here,
 * after the bus's commit, because a handler cannot run code after its own. The offer is read before the dispatch for
 * the venue's id.
 */
#[IsGranted('ROLE_EDITOR')]
final class DealPackageController extends AbstractController
{
    /** The token id of the form, a plain one because the board builds it from the stage answer. */
    public const string TOKEN = 'submit';

    #[Route('/admin/crm/deals/{id}/paket', name: 'admin_crm_deals_apply_package', requirements: ['id' => Requirement::UUID], methods: ['POST'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function __invoke(string $id, Request $request, MessageBusInterface $commandBus, DealPackageOfferQuery $offers, VenueEvents $events): Response
    {
        $input = $request->request->all();
        $back = ReturnPath::safe($input['return_to'] ?? null, $this->generateUrl('admin_crm_deals_show', ['id' => $id]));
        $token = $input['_token'] ?? null;
        $expected = \is_string($input['expected'] ?? null) ? Package::tryFrom($input['expected']) : null;

        if (!\is_string($token) || !$this->isCsrfTokenValid(self::TOKEN, $token) || null === $expected) {
            $this->addFlash('error', CrmFlash::message('flash.action_failed'));

            return $this->redirect($back, Response::HTTP_SEE_OTHER);
        }

        $offer = $offers->forDeal($id);

        try {
            $invoiceDue = $commandBus->dispatch(new ApplyDealPackage($id, $expected))->last(HandledStamp::class)?->getResult();
            $this->addFlash('success', CrmFlash::message('deal.package.flash.applied'));
        } catch (HandlerFailedException $failure) {
            $this->addFlash('error', CrmFlash::message(match (true) {
                [] !== $failure->getWrappedExceptions(StaleProperty::class) => 'deal.package.flash.stale',
                [] !== $failure->getWrappedExceptions(DealPackageNotApplicable::class) => 'deal.package.flash.gone',
                [] !== $failure->getWrappedExceptions(DealNotFound::class) => throw $this->createNotFoundException(),
                default => throw $failure,
            }));

            return $this->redirect($back, Response::HTTP_SEE_OTHER);
        }

        if (true === $invoiceDue && null !== $offer) {
            $events->paidPackageSet($offer->venueId, $offer->offered);
        }

        return $this->redirect($back, Response::HTTP_SEE_OTHER);
    }
}
