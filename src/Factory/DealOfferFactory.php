<?php

declare(strict_types=1);

namespace App\Factory;

use App\Crm\Entity\DealOffer;
use App\Crm\ValueObject\OfferToken;
use App\Shared\Uid\EntityId;
use App\Venues\ValueObject\Package;
use Symfony\Component\Clock\Clock;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * An open offer, sent now. The clock follows `mockTime()`.
 *
 * @extends PersistentObjectFactory<DealOffer>
 */
final class DealOfferFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return DealOffer::class;
    }

    public function replaced(): self
    {
        return $this->afterInstantiate(static function (DealOffer $offer): void {
            $offer->replace(Clock::get()->now());
        });
    }

    public function expired(): self
    {
        return $this->with(['sentAt' => Clock::get()->now()->modify(\sprintf('-%d days', DealOffer::VALID_DAYS + 1))]);
    }

    /**
     * @param array<string, string> $answers
     */
    public function confirmed(array $answers = []): self
    {
        return $this->afterInstantiate(static function (DealOffer $offer) use ($answers): void {
            $offer->confirm($answers, Clock::get()->now());
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'id' => EntityId::generate(),
            'deal' => DealFactory::new(),
            'token' => OfferToken::generate(),
            'package' => Package::Premium,
            'amountRappen' => 120000,
            'recipientName' => 'Laura Meier',
            'recipientEmail' => 'laura@seeblick.example',
            'sentAt' => Clock::get()->now(),
            'sentBy' => AdminUserFactory::new(),
        ];
    }
}
