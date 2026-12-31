<?php

declare(strict_types=1);

namespace App\Contributions\Form;

use App\Contributions\ValueObject\Profession;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * "Einladung erstellen" (R-99): only the name is required. `venue` is the id the combobox submits.
 */
final class InvitationData
{
    public const int MAX_NOTE_LENGTH = 2000;

    #[Assert\NotBlank(message: 'contributions.name.required', normalizer: 'trim')]
    #[Assert\Length(max: 120, maxMessage: 'contributions.too_long')]
    public ?string $name = null;

    #[Assert\Email(message: 'contributions.email.invalid', normalizer: 'mb_scrub')]
    #[Assert\Length(max: 180, maxMessage: 'contributions.too_long')]
    public ?string $email = null;

    public ?Profession $profession = null;

    #[Assert\Uuid(message: 'contributions.venue.unknown', normalizer: 'mb_scrub')]
    public ?string $venue = null;

    #[Assert\Length(max: self::MAX_NOTE_LENGTH, maxMessage: 'contributions.too_long')]
    public ?string $note = null;
}
