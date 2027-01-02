<?php

declare(strict_types=1);

namespace App\Crm\CommandHandler;

use App\Crm\Command\RecordSelfSignup;
use App\Crm\NotifyEverybody;
use App\Crm\ReadModel\SignupDealQuery;
use App\Crm\Repository\CompanyRepository;
use App\Crm\Repository\DealRepository;
use App\Crm\SignupDeal;
use App\Crm\SignupTimeline;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Shared\Translation\EnabledLocale;
use App\Shared\ValueObject\Chf;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Puts the choice on the venue's open deal, or on a new one without «Zuständig», under the locks company then deal
 * (D11). A deal that is already won keeps package and price: sales sold it, and an order only leaves its entry there.
 */
final class RecordSelfSignupHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly DealRepository $deals,
        private readonly SignupDealQuery $signups,
        private readonly SignupDeal $signupDeal,
        private readonly SignupTimeline $timeline,
        private readonly NotifyEverybody $notifyEverybody,
        private readonly UrlGeneratorInterface $urls,
        private readonly TranslatorInterface $translator,
        private readonly EnabledLocale $locales,
    ) {
    }

    public function __invoke(RecordSelfSignup $command): void
    {
        $company = $this->companies->lock($command->companyId);
        $openDealId = $this->signups->openDealId($command->venueId);
        $won = null === $openDealId ? $this->signups->wonDeal($command->venueId) : null;

        if (!$command->ordered) {
            if (null !== $won) {
                return;
            }
            $open = null === $openDealId ? null : $this->deals->lock($openDealId);
            if (null !== $open && $open->package() === $command->package && $open->amountRappen() === $command->amountRappen) {
                return;
            }
        }

        $deal = null === $won
            ? $this->signupDeal->write($openDealId, $company->id(), $command->package, $command->amountRappen)
            : $this->deals->lock($won['id']);

        $locale = $this->locales->default();
        $package = $command->package->trans($this->translator, $locale);
        $this->timeline->add(
            $deal,
            $this->translator->trans('activity.signup.title', ['package' => $package, 'ordered' => $command->ordered ? 'yes' : 'no'], 'crm', $locale),
            $this->translator->trans('activity.signup.price', ['price' => Chf::display($command->amountRappen)], 'crm', $locale),
        );

        if ($command->ordered) {
            ($this->notifyEverybody)(
                $this->translator->trans('signup.notification.ordered', ['company' => $company->name(), 'package' => $package], 'crm', $locale),
                $this->urls->generate('admin_crm_deals_show', ['id' => $deal->id()]),
            );
        }
    }
}
