<?php

declare(strict_types=1);

namespace App\Crm\CommandHandler;

use App\Crm\Command\NoteSignupWithdrawn;
use App\Crm\ReadModel\SignupDealQuery;
use App\Crm\Repository\CompanyRepository;
use App\Crm\Repository\DealRepository;
use App\Crm\SignupTimeline;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Shared\Translation\EnabledLocale;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The deal stays open with its package: a person decides whether to call or to close it.
 */
final class NoteSignupWithdrawnHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly DealRepository $deals,
        private readonly SignupDealQuery $signups,
        private readonly SignupTimeline $timeline,
        private readonly TranslatorInterface $translator,
        private readonly EnabledLocale $locales,
    ) {
    }

    public function __invoke(NoteSignupWithdrawn $command): void
    {
        $dealId = $this->signups->openDealId($command->venueId);
        if (null === $dealId) {
            return;
        }

        $this->companies->lock($this->deals->companyIdOf($dealId));
        $this->timeline->add($this->deals->lock($dealId), $this->translator->trans('activity.signup.withdrawn', [], 'crm', $this->locales->default()));
    }
}
