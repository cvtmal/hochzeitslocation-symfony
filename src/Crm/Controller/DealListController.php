<?php

declare(strict_types=1);

namespace App\Crm\Controller;

use App\Admin\Security\AdminIdentity;
use App\Crm\DealBoardProps;
use App\Crm\DealStart;
use App\Crm\Form\DealFilterData;
use App\Crm\Form\DealFilterType;
use App\Crm\Form\ListQueryString;
use App\Crm\ReadModel\DealBoardQuery;
use App\Crm\ReadModel\DealFilter;
use App\Crm\ReadModel\DealListQuery;
use App\Crm\ReadModel\DealSort;
use App\Crm\ReadModel\DealStageQuery;
use App\Crm\ReadModel\DealStageView;
use App\Crm\ReadModel\OwnerOptionsQuery;
use App\Crm\ReadModel\SortDirection;
use App\Crm\ValueObject\CrmFlash;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The deals (D12): the board, or with `?ansicht=liste` #24's server list. Filters are GET parameters reloading the page,
 * so a saved view is a bookmark; invalid ones give the unfiltered page at 422 with a notice. Both views share the form's
 * three statements (owners, stages, months); the list adds COUNT and the rows, the board its cards and totals
 * (sums for admins only, S33). A POST is the dialog "Deal starten"; a refusal shows the view with its default filter, on
 * the board the viewer's deals, and the dialog open.
 */
#[IsGranted('ROLE_EDITOR')]
final class DealListController extends AbstractController
{
    private const string LIST_VIEW = 'liste';

    #[Route('/admin/crm/deals', name: 'admin_crm_deals', methods: ['GET', 'POST'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function __invoke(
        Request $request,
        DealListQuery $deals,
        DealBoardQuery $boards,
        DealBoardProps $props,
        DealStageQuery $stages,
        OwnerOptionsQuery $owners,
        FormFactoryInterface $forms,
        DealStart $start,
        #[CurrentUser] AdminIdentity $user,
    ): Response {
        $isList = self::LIST_VIEW === ListQueryString::value($request, 'ansicht');
        $startForm = $start->form($this->generateUrl('admin_crm_deals', $isList ? ['ansicht' => self::LIST_VIEW] : []));
        $dealId = $start->handle($startForm, $request, $user->id());
        if (null !== $dealId) {
            $this->addFlash('success', CrmFlash::message('deal.start.flash'));

            return $this->redirectToRoute('admin_crm_deals_show', ['id' => $dealId], status: Response::HTTP_SEE_OTHER);
        }

        $columns = $stages->all();
        $data = new DealFilterData();
        // An empty name keeps the parameters flat: ?owner=…&abschluss=…
        $form = $forms->createNamed('', DealFilterType::class, $data, [
            'owners' => $owners->all(),
            'stages' => array_map(static fn (DealStageView $stage): string => $stage->code, $columns),
            'months' => DealFilterType::monthsFor($deals->months(), $request),
            'viewer' => $isList ? null : $user->id(),
        ]);
        // Without an owner in the address the board shows the viewer's deals and those without one, `owner=` shows all (S42). The default goes
        // into the input, because a submit clears a field that is missing.
        $form->submit($request->query->all() + ($isList ? [] : ['owner' => $user->id()]));
        $valid = $form->isValid();
        $response = new Response(status: $request->isMethod('POST') || !$valid ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
        $filters = $valid ? $data : new DealFilterData();

        $startView = $start->view($startForm);

        if ($isList) {
            return $this->renderList($request, $deals, $form, $filters->toFilter(), $startView, $response);
        }

        $filter = $filters->toBoardFilter($user->id());
        $board = $boards->board($columns, $filter);
        $withSums = $this->isGranted('ROLE_ADMIN');

        return $this->render('admin/crm/deal/board.html.twig', [
            'form' => $form,
            'start_form' => $startView,
            'board' => $board,
            'props' => $props->of($board, $filter, $withSums),
            'open_figure' => $props->openFigure($withSums ? $board->openSumRappen : null, $board->openCount),
            'query' => self::viewQuery($filter),
        ], $response);
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function renderList(Request $request, DealListQuery $deals, FormInterface $form, DealFilter $filter, FormView $startView, Response $response): Response
    {
        $sort = DealSort::tryFrom(ListQueryString::value($request, 'sort')) ?? DealSort::DEFAULT;
        $direction = SortDirection::tryFrom(ListQueryString::value($request, 'dir')) ?? SortDirection::Asc;

        return $this->render('admin/crm/deal/list.html.twig', [
            'form' => $form,
            'start_form' => $startView,
            'filter' => $filter,
            'list' => $deals->search($filter, $sort, $direction, ListQueryString::page($request)),
            'sort' => $sort->value,
            'dir' => $direction->value,
            'query' => self::viewQuery($filter),
        ], $response);
    }

    /**
     * What a switch between board and list keeps. An empty owner is sent, or "all" on the list would be "mine" on the board.
     *
     * @return array<string, string>
     */
    private static function viewQuery(DealFilter $filter): array
    {
        return ['owner' => $filter->owner ?? ''] + (null === $filter->month ? [] : ['abschluss' => $filter->month]);
    }
}
