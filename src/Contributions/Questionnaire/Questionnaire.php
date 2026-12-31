<?php

declare(strict_types=1);

namespace App\Contributions\Questionnaire;

use App\Contributions\ReadModel\UsableInvitation;
use App\Contributions\ValueObject\InvitationKind;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * What an invited person is asked, per kind of invitation (S30). A class that implements it is found by
 * `Questionnaires`. A definition names fields only; the form, the required check and the back office read them.
 */
#[AutoconfigureTag]
interface Questionnaire
{
    public function kind(): InvitationKind;

    /**
     * @param array<string, mixed> $answers the stored answers; a heading or a field may depend on them
     *
     * @return non-empty-list<Step>
     */
    public function steps(array $answers): array;

    /**
     * What the invitation already says, in the stored form. It goes below the answers of the first save.
     *
     * @return array<string, mixed> by field code
     */
    public function prefill(UsableInvitation $invitation): array;
}
