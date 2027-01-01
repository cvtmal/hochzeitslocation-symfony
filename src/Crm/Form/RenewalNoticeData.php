<?php

declare(strict_types=1);

namespace App\Crm\Form;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * «Hinweis senden» (S41). `price` is that of the next term in Rappen, `expectedEnd` the end the text was filled with:
 * the handler refuses the mail when the term has changed.
 */
final class RenewalNoticeData
{
    public ?string $contact = null;

    #[Assert\NotNull(message: 'crm.property.required')]
    public ?int $price = null;

    public ?string $subject = null;

    public ?string $body = null;

    public ?string $expectedEnd = null;
}
