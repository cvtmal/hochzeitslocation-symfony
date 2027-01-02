<?php

declare(strict_types=1);

namespace App\Crm;

use App\Crm\Command\CreateDeal;
use App\Crm\Entity\Deal;
use App\Crm\Repository\DealRepository;
use App\Shared\Uid\EntityId;
use App\Venues\ValueObject\Package;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * The open deal with the package and the price a venue chose, locked and written. A deal that sales started keeps its
 * «Zuständig»; a new one has none. The caller holds the company's lock (D11).
 */
final readonly class SignupDeal
{
    public function __construct(
        private DealRepository $deals,
        private DealName $names,
        private EntityManagerInterface $em,
        private MessageBusInterface $commandBus,
    ) {
    }

    public function write(?string $openDealId, string $companyId, Package $package, int $amountRappen): Deal
    {
        if (null === $openDealId) {
            $dealId = EntityId::generate();
            $this->commandBus->dispatch(new CreateDeal($dealId, $companyId, $package, $amountRappen, null));

            return $this->deals->lock($dealId);
        }

        $deal = $this->deals->lock($openDealId);
        $deal->changePackage($package);
        $deal->changeAmount($amountRappen);
        $this->names->follow($deal);
        // `WinDeal` locks the deal again, which re-reads the row and would drop a change not yet written.
        $this->em->flush();

        return $deal;
    }
}
