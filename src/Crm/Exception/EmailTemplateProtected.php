<?php

declare(strict_types=1);

namespace App\Crm\Exception;

use App\Shared\Exception\DomainException;

/**
 * A template with a code belongs to a flow of the back office, which cannot do without it (S38).
 */
final class EmailTemplateProtected extends DomainException
{
    private function __construct(string $message)
    {
        parent::__construct($message);
    }

    public static function forCode(string $code): self
    {
        return new self(\sprintf('The e-mail template "%s" cannot be deleted.', $code));
    }
}
