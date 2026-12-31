<?php

declare(strict_types=1);

namespace App\Factory;

use App\Contributions\Entity\Submission;
use App\Shared\Uid\EntityId;
use Symfony\Component\Clock\Clock;
use Zenstruck\Foundry\Object\Instantiator;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * The answers to an invitation's questionnaire, without any answer, on a begun invitation. The clock follows
 * `mockTime()`.
 *
 * @extends PersistentObjectFactory<Submission>
 */
final class QuestionnaireSubmissionFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Submission::class;
    }

    /**
     * @param array<string, mixed> $answers     by field code, in the stored form
     * @param int                  $currentStep the step to resume at, from 1
     */
    public function answers(array $answers, int $currentStep): self
    {
        return $this->afterInstantiate(static function (Submission $submission) use ($answers, $currentStep): void {
            $submission->save($answers, $currentStep, Clock::get()->now());
        });
    }

    /**
     * Call it after `answers()`: a sent submission takes no more. An `invitation` given to `create()` needs its own
     * `submitted()`.
     */
    public function submitted(): self
    {
        return $this
            ->with(['invitation' => InvitationFactory::new()->submitted()])
            ->afterInstantiate(static function (Submission $submission): void {
                $submission->submit(Clock::get()->now());
            });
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
            'invitation' => InvitationFactory::new()->started(),
            'at' => Clock::get()->now(),
        ];
    }
}
