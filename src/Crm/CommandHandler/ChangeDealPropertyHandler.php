<?php

declare(strict_types=1);

namespace App\Crm\CommandHandler;

use App\Crm\Command\ChangeDealProperty;
use App\Crm\DealName;
use App\Crm\Entity\Deal;
use App\Crm\Exception\InvalidPropertyValue;
use App\Crm\Exception\PackageNotForSale;
use App\Crm\Exception\StaleProperty;
use App\Crm\OwnerResolver;
use App\Crm\Repository\CompanyRepository;
use App\Crm\Repository\DealRepository;
use App\Crm\ValueObject\DealProperty;
use App\Crm\ValueObject\PropertyValue;
use App\Crm\ValueObject\TaskDueDate;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\ValueObject\Package;

/**
 * One inline edit under the row locks, company then deal (D11), the shape of ChangeCompanyPropertyHandler: the same
 * value is a no-op, an `expected` that differs from the stored one is StaleProperty, else the entity applies it.
 * Returns the stored value, the next `expected` of the island.
 */
final class ChangeDealPropertyHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly DealRepository $deals,
        private readonly OwnerResolver $owners,
        private readonly DealName $names,
    ) {
    }

    public function __invoke(ChangeDealProperty $command): ?string
    {
        $companyId = $this->deals->companyIdOf($command->dealId);
        $this->companies->lock($companyId);
        $deal = $this->deals->lock($command->dealId);
        $property = $command->property;
        $value = $property->canonical($command->value);
        $current = self::current($deal, $property);

        if ($value === $current) {
            return $current;
        }
        if (PropertyValue::canonical($command->expected) !== $current) {
            throw StaleProperty::forField($property->value);
        }
        if (null === $value && !$property->isNullable()) {
            throw InvalidPropertyValue::required($property->value);
        }

        match ($property) {
            DealProperty::Name => $deal->rename((string) $value),
            DealProperty::Venue => $deal->changeVenue(null === $value ? null : $this->companies->venueOf($companyId, $value)),
            DealProperty::Package => $deal->changePackage(null === $value ? null : self::package($value)),
            DealProperty::Amount => $deal->changeAmount(null === $value ? null : (int) $value),
            DealProperty::ExpectedClose => $deal->changeExpectedClose(null === $value ? null : TaskDueDate::parse($value)),
            DealProperty::Owner => $deal->assignOwner($this->owners->resolve($value)),
        };
        if (DealProperty::Package === $property) {
            $this->names->follow($deal);
        }

        return self::current($deal, $property);
    }

    /**
     * A known package that a deal can sell: Gratis is refused (D6).
     */
    private static function package(string $value): Package
    {
        $package = Package::tryFrom($value) ?? throw InvalidPropertyValue::unknown(DealProperty::Package->value);
        if (!$package->isPaid()) {
            throw PackageNotForSale::forPackage($package);
        }

        return $package;
    }

    /**
     * The stored value as the island shows and sends it: ids for references, codes for enums, Rappen, `Y-m-d`.
     */
    private static function current(Deal $deal, DealProperty $property): ?string
    {
        $amount = $deal->amountRappen();

        return match ($property) {
            DealProperty::Name => $deal->name(),
            DealProperty::Venue => $deal->venue()?->id(),
            DealProperty::Package => $deal->package()?->value,
            DealProperty::Amount => null === $amount ? null : (string) $amount,
            DealProperty::ExpectedClose => $deal->expectedCloseOn()?->format('Y-m-d'),
            DealProperty::Owner => $deal->owner()?->id(),
        };
    }
}
