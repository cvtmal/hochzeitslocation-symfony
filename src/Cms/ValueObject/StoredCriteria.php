<?php

declare(strict_types=1);

namespace App\Cms\ValueObject;

use App\Cms\Exception\InvalidGuide;

/**
 * The venue list of a guide (#80, P4): a query of `/locations` as staff paste it, stored as
 * parameter → text or list of texts. Whether the parameters mean something is not Cms's
 * question (Cms may not use Search): unknown filters are stored and ignored by the listing,
 * as `/locations` ignores them. Only the shape is checked here, with the rule of
 * SaveLandingPageHandler::criteria().
 */
final readonly class StoredCriteria
{
    /**
     * A pasted address (`https://…/locations?ceremony[]=free_ceremony`), a bare query
     * (`ceremony[]=free_ceremony`) or nothing. The page is dropped, and so is a parameter or a
     * list item without a value (a filter left empty).
     *
     * @return array<string, string|list<string>>
     *
     * @throws InvalidGuide when a parameter nests deeper than one list or is no valid UTF-8
     */
    public static function fromInput(string $input): array
    {
        $input = trim($input);
        $fragment = strpos($input, '#');
        if (false !== $fragment) {
            $input = substr($input, 0, $fragment);
        }
        $question = strpos($input, '?');
        if (false !== $question) {
            $input = substr($input, $question + 1);
        } elseif (str_contains($input, '/') && !str_contains($input, '=')) {
            // An address without a query: the whole listing.
            return [];
        }
        if ('' === $input) {
            return [];
        }

        parse_str($input, $parsed);
        unset($parsed['page']);

        $criteria = [];
        foreach ($parsed as $parameter => $value) {
            if (\is_array($value) && array_is_list($value)) {
                $value = array_values(array_filter($value, static fn (mixed $item): bool => '' !== $item));
                if ([] === $value) {
                    continue;
                }
            } elseif ('' === $value) {
                continue;
            }
            $criteria[$parameter] = $value;
        }

        return self::checked($criteria);
    }

    /**
     * The criteria when their shape is right: string keys, each a non-empty text or a
     * non-empty list of non-empty texts, all valid UTF-8 without a NUL.
     *
     * @param array<mixed> $criteria
     *
     * @return array<string, string|list<string>>
     *
     * @throws InvalidGuide
     */
    public static function checked(array $criteria): array
    {
        $checked = [];
        foreach ($criteria as $parameter => $value) {
            if (!\is_string($parameter) || !self::isText($parameter)) {
                throw InvalidGuide::criteriaShape();
            }
            if (\is_string($value) && self::isText($value)) {
                $checked[$parameter] = $value;

                continue;
            }
            if (!\is_array($value) || [] === $value || !array_is_list($value)) {
                throw InvalidGuide::criteriaShape();
            }
            $values = [];
            foreach ($value as $item) {
                if (!\is_string($item) || !self::isText($item)) {
                    throw InvalidGuide::criteriaShape();
                }
                $values[] = $item;
            }
            $checked[$parameter] = $values;
        }

        return $checked;
    }

    /**
     * The stored criteria as the query the edit form shows: `key=value`, `key[]=v1&key[]=v2`.
     *
     * @param array<string, string|list<string>> $criteria
     */
    public static function toQueryString(array $criteria): string
    {
        $pairs = [];
        foreach ($criteria as $parameter => $value) {
            if (\is_string($value)) {
                $pairs[] = rawurlencode($parameter).'='.rawurlencode($value);

                continue;
            }
            foreach ($value as $item) {
                $pairs[] = rawurlencode($parameter).'[]='.rawurlencode($item);
            }
        }

        return implode('&', $pairs);
    }

    private static function isText(string $value): bool
    {
        return '' !== $value && mb_check_encoding($value, 'UTF-8') && !str_contains($value, "\0");
    }
}
