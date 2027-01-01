<?php

declare(strict_types=1);

namespace App\Crm\Controller\Api;

use App\Admin\Security\AdminIdentity;
use App\Crm\Command\WinDeal;
use App\Crm\CrmApi;
use App\Crm\ReadModel\DealStageQuery;
use App\Crm\ReadModel\DealStageState;
use App\Crm\ReadModel\DealStageView;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The board's dialog «Gewonnen» (S39): `{"package", "amount", "expected"}` in, `{"stage", "closedOn", "package",
 * "amountRappen"}` out, read after the write. A deal already won answers what it was sold for, without a dispatch and
 * whatever was sent; the handler repeats the check under its locks.
 */
#[IsGranted('ROLE_EDITOR')]
#[IsCsrfTokenValid('admin_api', tokenKey: 'X-CSRF-Token', methods: ['POST'], tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
final class DealWinController extends AbstractController
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/admin/api/crm/deals/{id}/win', name: 'admin_api_crm_deal_win', requirements: ['id' => Requirement::UUID], methods: ['POST'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function __invoke(
        string $id,
        Request $request,
        #[CurrentUser] AdminIdentity $user,
        CrmApi $api,
        DealStageQuery $stages,
        MessageBusInterface $commandBus,
    ): JsonResponse {
        $phases = $stages->all();
        $win = $api->win($request, array_map(static fn (DealStageView $phase): string => $phase->code, $phases));
        if ($win instanceof JsonResponse) {
            return $win;
        }

        $state = $stages->stateOf($id);
        if (null === $state) {
            return $api->notFound();
        }
        if (array_any($phases, static fn (DealStageView $phase): bool => $phase->isWon && $phase->code === $state->stage)) {
            return $this->answer($state);
        }

        try {
            $commandBus->dispatch(new WinDeal($id, $win->package, $win->amountRappen, $win->expected, $user->id()));
        } catch (HandlerFailedException $failure) {
            return $api->failure($failure);
        }

        $won = $stages->stateOf($id);

        return null === $won ? $api->notFound() : $this->answer($won);
    }

    private function answer(DealStageState $state): JsonResponse
    {
        return new JsonResponse([
            'stage' => $state->stage,
            'closedOn' => $state->closedOn,
            'package' => null === $state->package ? null : ['code' => $state->package->value, 'label' => $state->package->trans($this->translator)],
            'amountRappen' => $state->amountRappen,
        ]);
    }
}
