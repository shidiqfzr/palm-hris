<?php

namespace App\Support;

/**
 * Shared multi-word search parser and matcher across Livewire tables and services.
 *
 * Splits queries on whitespace and requires every token to match within at least one
 * searchable field, handling extra spaces, skipped words, and reordered terms without
 * causing false positives across unrelated columns (such as matching a digit in NIK).
 */
final class SearchTerms
{
    /**
     * Split a search query into trimmed, non-empty whitespace-delimited tokens.
     *
     * @return list<string>
     */
    public static function tokens(?string $search): array
    {
        $trimmed = trim((string) $search);

        if ($trimmed === '') {
            return [];
        }

        return preg_split('/\s+/u', $trimmed, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * Determine whether at least one field contains every token in `$search` (case-insensitively).
     *
     * @param  iterable<int, mixed>  $fields
     */
    public static function matchesAll(?string $search, iterable $fields): bool
    {
        $tokens = self::tokens($search);

        if ($tokens === []) {
            return true;
        }

        $needles = array_map(static fn (string $token): string => mb_strtolower($token), $tokens);

        foreach ($fields as $field) {
            if ($field === null) {
                continue;
            }

            $haystack = mb_strtolower((string) $field);

            if ($haystack === '') {
                continue;
            }

            $allMatched = true;

            foreach ($needles as $needle) {
                if (! str_contains($haystack, $needle)) {
                    $allMatched = false;
                    break;
                }
            }

            if ($allMatched) {
                return true;
            }
        }

        return false;
    }
}
