<?php

declare(strict_types=1);

namespace App\Factory;

use App\Crm\Entity\Renewal;
use App\Shared\Uid\EntityId;
use Symfony\Component\Clock\Clock;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * The row of a term that ends in 45 days, without a notice. The clock follows `mockTime()`.
 *
 * @extends PersistentObjectFactory<Renewal>
 */
final class RenewalFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Renewal::class;
    }

    public function noticed(int $nextAmountRappen = 120000, string $recipientName = 'Laura Meier', ?\DateTimeImmutable $at = null): self
    {
        return $this->afterInstantiate(static function (Renewal $renewal) use ($nextAmountRappen, $recipientName, $at): void {
            $renewal->recordNotice($at ?? Clock::get()->now(), AdminUserFactory::createOne(), $recipientName, 'laura@seeblick.example', $nextAmountRappen);
        });
    }

    public function cancelled(?\DateTimeImmutable $at = null): self
    {
        return $this->afterInstantiate(static function (Renewal $renewal) use ($at): void {
            $renewal->cancel($at ?? Clock::get()->now(), AdminUserFactory::createOne());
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
            'contractEndOn' => Clock::get()->now()->modify('+45 days')->setTime(0, 0),
        ];
    }
}
