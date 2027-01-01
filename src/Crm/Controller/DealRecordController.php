<?php

declare(strict_types=1);

namespace App\Crm\Controller;

use App\Admin\Form\ConfirmActionType;
use App\Admin\Security\AdminIdentity;
use App\Crm\Command\DeleteDeal;
use App\Crm\Command\WinDeal;
use App\Crm\Exception\DealNotFound;
use App\Crm\Exception\StaleProperty;
use App\Crm\Form\DealStageData;
use App\Crm\Form\DealStageType;
use App\Crm\Form\DealWinData;
use App\Crm\Form\DealWinType;
use App\Crm\ReadModel\DealPackageOfferQuery;
use App\Crm\ReadModel\DealRecord;
use App\Crm\ReadModel\DealRecordQuery;
use App\Crm\ReadModel\DealStageQuery;
use App\Crm\ReadModel\DealStageView;
use App\Crm\ReadModel\OwnerOptionsQuery;
use App\Crm\ReadModel\TaskListQuery;
use App\Crm\TimelineProps;
use App\Crm\ValueObject\CrmFlash;
use App\Crm\ValueObject\RecordKind;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * A deal record (D27): the page, and the forms its cards post. They are PRG with a flash for a refusal, as a company's.
 * The page itself takes the POST of the dialog «Gewonnen» (S36), which comes back open when a field is refused.
 * The Kontakte card lists the Location's contact rows, read-only (#55, Q4).
 */
#[IsGranted('ROLE_EDITOR')]
#[Route('/admin/crm/deals/{id}', requirements: ['id' => Requirement::UUID], options: [LocalizedRoutes::UNLOCALIZED => true])]
final class DealRecordController extends AbstractController
{
    public const string DELETE_FORM = 'delete_deal';

    public function __construct(
        private readonly DealRecordQuery $deals,
        private readonly FormFactoryInterface $forms,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    #[Route('', name: 'admin_crm_deals_show', methods: ['GET', 'POST'])]
    public function show(string $id, Request $request, OwnerOptionsQuery $owners, DealStageQuery $stages, DealPackageOfferQuery $offers, TimelineProps $timeline, TaskListQuery $tasks, #[CurrentUser] AdminIdentity $user): Response
    {
        $deal = $this->deals->find($id) ?? throw $this->createNotFoundException();
        $phases = $stages->all();

        $win = new DealWinData();
        $winForm = $this->winForm($deal, $win);
        if ($request->isMethod('POST')) {
            $flash = $this->isWon($deal, $phases) ? self::saved() : $this->win($request, $winForm, $win, $id, $user->id());
            if (null !== $flash) {
                $this->addFlash(...$flash);

                return $this->redirectToRoute('admin_crm_deals_show', ['id' => $id], status: Response::HTTP_SEE_OTHER);
            }
        }

        $staff = $owners->all();

        $stageData = new DealStageData();
        $stageData->stage = $deal->stage;
        $stageData->expected = $deal->stage;

        return $this->render('admin/crm/deal/show.html.twig', [
            'deal' => $deal,
            'phases' => $phases,
            'owners' => OwnerOptionsQuery::selectable($staff, $deal->ownerId),
            'timeline' => $timeline->of(RecordKind::Deal, $id, $user->id(), OwnerOptionsQuery::selectable($staff), location: $deal->companyName),
            'tasks' => $tasks->openOf(RecordKind::Deal, $id),
            'stage_form' => $this->forms->createNamed(DealStageType::NAME, DealStageType::class, $stageData, [
                'action' => $this->generateUrl('admin_crm_deals_stage', ['id' => $id]),
                'stages' => array_column($phases, 'code'),
            ])->createView(),
            'win_form' => $winForm->createView(),
            'delete_form' => $this->deleteForm($id)->createView(),
            'package_offer' => $offers->forDeal($id),
        ], new Response(status: $winForm->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/loeschen', name: 'admin_crm_deals_delete', methods: ['POST'])]
    public function delete(string $id, Request $request): Response
    {
        $form = $this->deleteForm($id);
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            $this->addFlash('error', CrmFlash::message('flash.action_failed'));

            return $this->redirectToRoute('admin_crm_deals_show', ['id' => $id], status: Response::HTTP_SEE_OTHER);
        }

        $deal = $this->deals->find($id) ?? throw $this->createNotFoundException();
        try {
            $this->commandBus->dispatch(new DeleteDeal($id));
        } catch (HandlerFailedException $failure) {
            throw [] !== $failure->getWrappedExceptions(DealNotFound::class) ? $this->createNotFoundException() : $failure;
        }
        $this->addFlash('success', CrmFlash::message('deal.record.delete.flash', ['name' => $deal->name]));

        return $this->redirectToRoute('admin_crm_deals', status: Response::HTTP_SEE_OTHER);
    }

    /**
     * @param list<DealStageView> $phases
     */
    private function isWon(DealRecord $deal, array $phases): bool
    {
        return array_any($phases, static fn (DealStageView $phase): bool => $phase->isWon && $phase->code === $deal->stage);
    }

    /**
     * @return FormInterface<mixed>
     */
    private function winForm(DealRecord $deal, DealWinData $data): FormInterface
    {
        $data->package = $deal->package;
        $data->amount = $deal->amountRappen;
        $data->expected = $deal->stage;

        return $this->forms->createNamed(DealWinType::NAME, DealWinType::class, $data, [
            'action' => $this->generateUrl('admin_crm_deals_show', ['id' => $deal->id]),
        ]);
    }

    /**
     * @param FormInterface<mixed> $form
     *
     * @return ?array{string, mixed} a flash's type and message, null for a form the page shows again
     */
    private function win(Request $request, FormInterface $form, DealWinData $data, string $id, string $userId): ?array
    {
        $form->handleRequest($request);
        if (!$form->isSubmitted()) {
            return ['error', CrmFlash::message('flash.action_failed')];
        }
        if (!$form->isValid() || null === $data->package || null === $data->amount) {
            return null;
        }

        try {
            $this->commandBus->dispatch(new WinDeal($id, $data->package, $data->amount, (string) $data->expected, $userId));

            return self::saved();
        } catch (HandlerFailedException $failure) {
            return match (true) {
                [] !== $failure->getWrappedExceptions(StaleProperty::class) => ['error', CrmFlash::message('deal.record.stage_flash.stale')],
                [] !== $failure->getWrappedExceptions(DealNotFound::class) => throw $this->createNotFoundException(),
                default => throw $failure,
            };
        }
    }

    /**
     * @return array{string, mixed}
     */
    private static function saved(): array
    {
        return ['success', CrmFlash::message('deal.record.stage_flash.moved')];
    }

    /**
     * @return FormInterface<mixed>
     */
    private function deleteForm(string $id): FormInterface
    {
        return $this->forms->createNamed(self::DELETE_FORM, ConfirmActionType::class, null, [
            'action' => $this->generateUrl('admin_crm_deals_delete', ['id' => $id]),
        ]);
    }
}
