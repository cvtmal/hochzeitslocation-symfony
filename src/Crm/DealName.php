<?php

declare(strict_types=1);

namespace App\Crm;

use App\Crm\Entity\Deal;
use App\Crm\ValueObject\TaskDueDate;
use App\Shared\Translation\EnabledLocale;
use App\Venues\ValueObject\Package;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The generated name of a deal: «Premium 2027», «Deal 2027» while the package is open. The year is the one the deal was
 * started in. Whoever changes a deal's package calls `follow()`, which leaves a name typed by hand alone.
 */
final readonly class DealName
{
    public function __construct(
        private TranslatorInterface $translator,
        private EnabledLocale $locales,
    ) {
    }

    public function of(?Package $package, \DateTimeImmutable $startedAt): string
    {
        $locale = $this->locales->default();
        // The year goes in as text: as a number the catalogue's ICU would group it, 2'027.
        $year = substr(TaskDueDate::today($startedAt), 0, 4);

        return null === $package
            ? $this->translator->trans('deal.start.name_open', ['year' => $year], 'crm', $locale)
            : $this->translator->trans('deal.start.name', ['package' => $package->trans($this->translator, $locale), 'year' => $year], 'crm', $locale);
    }

    public function follow(Deal $deal): void
    {
        $deal->followName($this->of($deal->package(), $deal->createdAt()));
    }
}
