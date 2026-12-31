<?php

declare(strict_types=1);

namespace App\Contributions\Form;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * "Als Entwurf übernehmen" (#106). No author means: create one from the answers. `venue` is the id the combobox submits.
 */
final class TakeOverData
{
    public ?string $author = null;

    #[Assert\Uuid(message: 'contributions.venue.unknown', normalizer: 'mb_scrub')]
    public ?string $venue = null;
}
