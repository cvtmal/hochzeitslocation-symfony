<?php

declare(strict_types=1);

namespace App\Crm\Controller;

use App\Admin\Security\AdminIdentity;
use App\Crm\Command\RecordContractCancellation;
use App\Crm\Exception\DealNotFound;
use App\Crm\Exception\DealNotRenewable;
use App\Crm\Exception\NoTaskAssignee;
use App\Crm\Exception\StaleProperty;
use App\Crm\ValueObject\CrmFlash;
use App\Crm\ValueObject\TaskDueDate;
use App\Shared\Translation\LocalizedRoutes;
use App\Shared\Uid\EntityId;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * «Kündigung erfassen» (S41), from the dialog of «Verlängerungen» and back to that list. The form has nothing to fill
 * in, so a refusal is a flash and never a page with errors. `end` is the end the person saw.
 */
#[IsGranted('ROLE_EDITOR')]
final class ContractCancellationController extends AbstractController
{
    /** The token id of the form, a plain one as the other small forms of the CRM. */
    public const string TOKEN = 'submit';

    #[Route('/admin/crm/deals/{id}/kuendigung', name: 'admin_crm_deals_cancel', requirements: ['id' => Requirement::UUID], methods: ['POST'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function __invoke(string $id, Request $request, MessageBusInterface $commandBus, #[CurrentUser] AdminIdentity $user): Response
    {
        $fields = $request->request->all();
        $token = $fields['_token'] ?? null;
        $end = TaskDueDate::parse($fields['end'] ?? null);

        [$type, $message] = null === $end || !\is_string($token) || !$this->isCsrfTokenValid(self::TOKEN, $token)
            ? ['error', 'flash.action_failed']
            : self::record($commandBus, new RecordContractCancellation(EntityId::generate(), $id, $end, $user->id()));
        $this->addFlash($type, CrmFlash::message($message));

        return $this->redirectToRoute('admin_crm_deals_renewals', status: Response::HTTP_SEE_OTHER);
    }

    /**
     * @return array{string, string} the flash's type and key
     */
    private static function record(MessageBusInterface $commandBus, RecordContractCancellation $command): array
    {
        try {
            $commandBus->dispatch($command);
        } catch (HandlerFailedException $failure) {
            foreach ([StaleProperty::class, DealNotRenewable::class, DealNotFound::class] as $refusal) {
                if ([] !== $failure->getWrappedExceptions($refusal)) {
                    return ['error', 'renewal.flash.cancel_refused'];
                }
            }
            if ([] !== $failure->getWrappedExceptions(NoTaskAssignee::class)) {
                return ['error', 'flash.action_failed'];
            }

            throw $failure;
        }

        return ['success', 'renewal.flash.cancelled'];
    }
}
