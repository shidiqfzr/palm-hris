<?php

namespace App\Support;

/**
 * Golongan in the standard format [Gol]/[Berkala] with a two-digit step (DOMAIN.md §2.2), the pattern the employee
 * import validates. One place for every writer of history rows (manual correction and the Bezetting rebuild).
 */
final class Golongan
{
    /** "ivb / 3" → "IVB/03", "IVD" → "IVD"; anything that is not a golongan → null. */
    public static function standard(?string $text): ?string
    {
        $compact = mb_strtoupper((string) preg_replace('/\s+/u', '', (string) $text));
        if (preg_match('/^(I|II|III|IV)([A-D])(?:\/(\d{1,2}))?$/', $compact, $m) !== 1) {
            return null;
        }

        return $m[1].$m[2].(isset($m[3]) ? '/'.str_pad($m[3], 2, '0', STR_PAD_LEFT) : '');
    }

    /**
     * Numeric rank for sorting golongan descending (e.g. IVD/05 > IVB/02 > IIID/01 > IA/00).
     * Returns 0 when null or invalid.
     */
    public static function rank(?string $text): int
    {
        $normalized = self::standard($text);
        if ($normalized === null) {
            return 0;
        }

        if (preg_match('/^(I|II|III|IV)([A-D])(?:\/(\d{2}))?$/', $normalized, $m) !== 1) {
            return 0;
        }

        $tier = match ($m[1]) {
            'I' => 1,
            'II' => 2,
            'III' => 3,
            'IV' => 4,
            default => 0,
        };

        $sub = ord($m[2]) - ord('A') + 1;
        $step = isset($m[3]) ? (int) $m[3] : 0;

        return (($tier * 10) + $sub) * 100 + $step;
    }
}
