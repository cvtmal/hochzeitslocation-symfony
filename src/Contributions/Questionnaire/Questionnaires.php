<?php

declare(strict_types=1);

namespace App\Contributions\Questionnaire;

use App\Contributions\ValueObject\InvitationKind;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class Questionnaires
{
    /**
     * @param iterable<Questionnaire> $questionnaires
     */
    public function __construct(
        #[AutowireIterator(Questionnaire::class)]
        private iterable $questionnaires,
    ) {
    }

    public function for(InvitationKind $kind): Questionnaire
    {
        foreach ($this->questionnaires as $questionnaire) {
            if ($questionnaire->kind() === $kind) {
                return $questionnaire;
            }
        }

        throw new \LogicException("No questionnaire for {$kind->value}.");
    }
}
