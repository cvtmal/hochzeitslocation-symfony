<?php

declare(strict_types=1);

namespace App\Factory;

use App\Contributions\Entity\Invitation;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\InvitationToken;
use App\Shared\Uid\EntityId;
use Symfony\Component\Clock\Clock;
use Zenstruck\Foundry\Object\Instantiator;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * An open invitation to an expert report, without venue, e-mail or profession. The clock follows `mockTime()`.
 *
 * @extends PersistentObjectFactory<Invitation>
 */
final class InvitationFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Invitation::class;
    }

    public function opened(): self
    {
        return $this->afterInstantiate(static function (Invitation $invitation): void {
            $invitation->open(Clock::get()->now());
        });
    }

    public function started(): self
    {
        return $this->afterInstantiate(static function (Invitation $invitation): void {
            $invitation->start(Clock::get()->now());
        });
    }

    public function submitted(): self
    {
        return $this->afterInstantiate(static function (Invitation $invitation): void {
            $invitation->submit(Clock::get()->now());
        });
    }

    public function locked(): self
    {
        return $this->afterInstantiate(static function (Invitation $invitation): void {
            $invitation->lock(Clock::get()->now());
        });
    }

    public function expired(): self
    {
        return $this->with(['at' => Clock::get()->now()->modify(\sprintf('-%d days', Invitation::VALID_DAYS + 1))]);
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(Instantiator::namedConstructor('create'));
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'id' => EntityId::generate(),
            'kind' => InvitationKind::ExpertReport,
            'token' => InvitationToken::generate(),
            'name' => 'Anna Muster',
            'email' => null,
            'profession' => null,
            'venue' => null,
            'topic' => null,
            'note' => null,
            'at' => Clock::get()->now(),
        ];
    }
}
