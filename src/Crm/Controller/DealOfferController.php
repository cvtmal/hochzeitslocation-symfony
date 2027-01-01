<?php

declare(strict_types=1);

namespace App\Crm\Controller;

use App\Admin\Security\AdminIdentity;
use App\Crm\Command\SendDealOffer;
use App\Crm\DealOfferForm;
use App\Crm\Exception\ContactNotFound;
use App\Crm\Exception\ContactOfAnotherCompany;
use App\Crm\Exception\DealNotFound;
use App\Crm\Exception\DealOfferIncomplete;
use App\Crm\Exception\NoEmailAddress;
use App\Crm\Exception\OfferForLostDeal;
use App\Crm\Exception\OfferLinkMissing;
use App\Crm\Exception\StaleProperty;
use App\Crm\Extension\DealOfferPanel;
use App\Crm\Form\DealOfferData;
use App\Crm\ReadModel\DealOfferDraftQuery;
use App\Crm\ValueObject\CrmFlash;
use App\Crm\ValueObject\EmailStatus;
use App\Shared\Translation\LocalizedRoutes;
use App\Shared\Uid\EntityId;
use App\Venues\ValueObject\Package;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * «Angebot senden» (S38). What staff can put right in the dialog reopens it with their text: a field, the missing link,
 * a mail that did not go. Where the deal itself moved on, the dialog's text is out of date, so they get a flash and the
 * fresh page (D5).
 */
#[IsGranted('ROLE_EDITOR')]
final class DealOfferController extends AbstractController
{
    public function __construct(
        private readonly DealOfferDraftQuery $drafts,
        private readonly DealOfferForm $offers,
        private readonly MessageBusInterface $commandBus,
        private readonly TranslatorInterface $translator,
        private readonly HttpKernelInterface $kernel,
    ) {
    }

    #[Route('/admin/crm/deals/{id}/angebot', name: 'admin_crm_deals_offer', requirements: ['id' => Requirement::UUID], methods: ['POST'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function __invoke(string $id, Request $request, #[CurrentUser] AdminIdentity $user): Response
    {
        $draft = $this->drafts->forDeal($id) ?? throw $this->createNotFoundException();
        if (!$draft->isSendable()) {
            return $this->back($id, 'error', $draft->lost ? 'offer.flash.lost' : 'offer.flash.incomplete');
        }

        $form = $this->offers->form($draft);
        $form->handleRequest($request);
        if (!$form->isSubmitted()) {
            return $this->back($id, 'error', 'flash.action_failed');
        }
        if (!$form->isValid()) {
            return $this->refused($request, $id, $form);
        }

        $data = $form->getData();
        \assert($data instanceof DealOfferData);
        try {
            $status = $this->commandBus->dispatch($this->command($id, $data, $user->id()))->last(HandledStamp::class)?->getResult();
        } catch (HandlerFailedException $failure) {
            if ([] !== $failure->getWrappedExceptions(OfferLinkMissing::class)) {
                $form->get('body')->addError(new FormError($this->translator->trans('offer.error.link_missing', [], 'crm')));

                return $this->refused($request, $id, $form);
            }

            return $this->back($id, 'error', match (true) {
                [] !== $failure->getWrappedExceptions(StaleProperty::class) => 'offer.flash.stale',
                [] !== $failure->getWrappedExceptions(OfferForLostDeal::class) => 'offer.flash.lost',
                [] !== $failure->getWrappedExceptions(DealOfferIncomplete::class) => 'offer.flash.incomplete',
                [] !== $failure->getWrappedExceptions(ContactOfAnotherCompany::class),
                [] !== $failure->getWrappedExceptions(ContactNotFound::class),
                [] !== $failure->getWrappedExceptions(NoEmailAddress::class) => 'offer.flash.contact_gone',
                [] !== $failure->getWrappedExceptions(DealNotFound::class) => throw $this->createNotFoundException(),
                default => throw $failure,
            });
        }
        if (EmailStatus::Sent !== $status) {
            $form->addError(new FormError($this->translator->trans('offer.error.not_sent', [], 'crm')));

            return $this->refused($request, $id, $form);
        }

        return $this->back($id, 'success', 'offer.flash.sent');
    }

    private function command(string $dealId, DealOfferData $data, string $userId): SendDealOffer
    {
        $amount = (string) $data->expectedAmount;

        return new SendDealOffer(
            EntityId::generate(),
            $dealId,
            (string) $data->contact,
            (string) $data->subject,
            (string) $data->body,
            Package::tryFrom((string) $data->expectedPackage),
            ctype_digit($amount) ? (int) $amount : null,
            $userId,
        );
    }

    private function back(string $id, string $type, string $message): Response
    {
        $this->addFlash($type, CrmFlash::message($message));

        return $this->redirectToRoute('admin_crm_deals_show', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    /**
     * The deal's page with the dialog open (S36), because only `DealRecordController::show()` builds the page. The
     * sub-request is a GET without the posted fields: `show()` takes every POST as its own form «Gewonnen».
     *
     * @param FormInterface<mixed> $form
     */
    private function refused(Request $request, string $id, FormInterface $form): Response
    {
        $page = $request->duplicate([], [], [
            '_controller' => DealRecordController::class.'::show',
            'id' => $id,
            '_route' => 'admin_crm_deals_show',
            DealOfferPanel::FORM_ATTRIBUTE => $form,
        ], files: []);
        $page->setMethod(Request::METHOD_GET);

        return $this->kernel->handle($page, HttpKernelInterface::SUB_REQUEST)->setStatusCode(Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
