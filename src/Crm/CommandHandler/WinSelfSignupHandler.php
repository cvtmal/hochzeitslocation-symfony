<?php

declare(strict_types=1);

namespace App\Crm\CommandHandler;

use App\Crm\Command\WinDeal;
use App\Crm\Command\WinSelfSignup;
use App\Crm\ReadModel\SignupDealQuery;
use App\Crm\Repository\CompanyRepository;
use App\Crm\SignupDeal;
use App\Shared\Messenger\CommandHandlerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Wins the venue's open deal with the ordered package and price. Without an open one it makes the deal first, because
 * the order stands even if its deal was lost or never written. A deal won before stays as it is, and so does its invoice.
 */
final class WinSelfSignupHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly SignupDealQuery $signups,
        private readonly SignupDeal $signupDeal,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(WinSelfSignup $command): ?string
    {
        $company = $this->companies->lock($command->companyId);
        $openDealId = $this->signups->openDealId($command->venueId);
        if (null === $openDealId && null !== $this->signups->wonDeal($command->venueId)) {
            return null;
        }

        $deal = $this->signupDeal->write($openDealId, $company->id(), $command->package, $command->amountRappen);
        $this->commandBus->dispatch(new WinDeal($deal->id(), $command->package, $command->amountRappen, $deal->stage()->code(), null));

        return $deal->id();
    }
}
