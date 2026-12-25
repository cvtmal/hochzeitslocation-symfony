<?php

declare(strict_types=1);

namespace App\Crm\ValueObject;

/**
 * What `EventlokaleVenueMatcher` compares of one crawled venue: the name folded by `geo_fold_de()`, the
 * ZIP, the inquiry e-mail in lower case, the website host (`SheetText::host()`), the coordinates and the
 * cantons its ZIP lies in.
 */
final readonly class EventlokaleSubject
{
    /**
     * @param list<string> $cantonCodes lower case; empty when the ZIP is unknown
     */
    public function __construct(
        public int $id,
        public string $nameKey,
        public ?string $zip,
        public ?string $email,
        public ?string $host,
        public ?float $lat,
        public ?float $lng,
        public array $cantonCodes,
    ) {
    }
}
