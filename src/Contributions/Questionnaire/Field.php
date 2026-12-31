<?php

declare(strict_types=1);

namespace App\Contributions\Questionnaire;

use App\Contributions\ValueObject\Profession;
use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class Field
{
    /**
     * @param string          $code        the key of the answer; never rename one that is in use
     * @param string|null     $required    null when optional, else the message key in the `validators` domain
     * @param string|null     $placeholder a key in the `contributions` domain
     * @param Profession|null $profession  the only profession that is asked, null for everybody
     */
    public function __construct(
        public string $code,
        public FieldType $type,
        public TranslatableInterface $label,
        public ?string $required = null,
        public ?TranslatableInterface $help = null,
        public ?string $placeholder = null,
        public ?Profession $profession = null,
        public ?string $autocomplete = null,
    ) {
    }

    /**
     * @param array<string, mixed> $answers
     */
    public function isAsked(array $answers): bool
    {
        return null === $this->profession || $this->profession->value === ($answers['profession'] ?? null);
    }

    /**
     * Reads the stored form and what a form holds before it is stored, where a venue is its text.
     *
     * @param array<string, mixed> $answers
     */
    public function isEmpty(array $answers): bool
    {
        $value = $answers[$this->code] ?? null;
        if (\is_array($value)) {
            $texts = FieldType::Venue === $this->type ? [$value['text'] ?? null] : $value;

            return !array_any($texts, static fn (mixed $text): bool => \is_string($text) && '' !== trim($text));
        }

        return null === $value || false === $value || (\is_string($value) && '' === trim($value));
    }
}
