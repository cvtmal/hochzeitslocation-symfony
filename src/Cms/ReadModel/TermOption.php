<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

/**
 * One chip of a term group in the editor. The label is `term.<group>.<code>` in the `venues` catalogue.
 */
final readonly class TermOption
{
    public function __construct(
        public string $code,
    ) {
    }
}
