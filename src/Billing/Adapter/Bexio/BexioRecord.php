<?php

declare(strict_types=1);

namespace App\Billing\Adapter\Bexio;

use App\Billing\Exception\BillingUnavailable;

/**
 * One decoded record of an answer: every field is checked when it is read.
 */
final readonly class BexioRecord
{
    /**
     * @param array<array-key, mixed> $fields
     */
    public function __construct(private array $fields)
    {
    }

    public function id(): string
    {
        return (string) $this->int('id');
    }

    public function int(string $key): int
    {
        $value = $this->fields[$key] ?? null;

        return \is_int($value) ? $value : throw self::unusable($key);
    }

    public function text(string $key): string
    {
        $value = $this->fields[$key] ?? null;

        return \is_string($value) ? $value : throw self::unusable($key);
    }

    public function textOrNull(string $key): ?string
    {
        $value = $this->fields[$key] ?? null;

        return null === $value || '' === $value ? null : $this->text($key);
    }

    public function isTrue(string $key): bool
    {
        return true === ($this->fields[$key] ?? null);
    }

    public function rappen(string $key): int
    {
        $value = $this->fields[$key] ?? null;

        return is_numeric($value) ? (int) round((float) $value * 100) : throw self::unusable($key);
    }

    public function day(string $key): \DateTimeImmutable
    {
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $this->text($key));

        return false !== $day ? $day : throw self::unusable($key);
    }

    private static function unusable(string $key): BillingUnavailable
    {
        return BillingUnavailable::because(\sprintf('The answer has no usable "%s".', $key));
    }
}
