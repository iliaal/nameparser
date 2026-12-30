<?php

namespace Iliaal\NameParser\Comparison;

/**
 * Words under 5 characters collide too easily on unrelated names, and the length caps
 * keep banded edit distance fast on long input.
 *
 * @internal
 */
final class EditDistance
{
    private const int MAX_BYTES = 256;
    private const int MAX_CHARS = 64;
    private const int MIN_CHARS = 5;
    private const int TWO_EDIT_MIN_CHARS = 9;

    public static function areNear(FoldedWord $a, FoldedWord $b): bool
    {
        foreach ($a->forms() as $formA) {
            foreach ($b->forms() as $formB) {
                if (self::isWithinLimit($formA, $formB)) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function isWithinLimit(string $a, string $b): bool
    {
        if (strlen($a) > self::MAX_BYTES || strlen($b) > self::MAX_BYTES) {
            return false;
        }

        $charsA = mb_str_split($a, 1, 'UTF-8');
        $charsB = mb_str_split($b, 1, 'UTF-8');
        $lenA = count($charsA);
        $lenB = count($charsB);

        if ($lenA > self::MAX_CHARS || $lenB > self::MAX_CHARS) {
            return false;
        }

        $shorter = min($lenA, $lenB);
        if ($shorter < self::MIN_CHARS) {
            return false;
        }

        $limit = $shorter >= self::TWO_EDIT_MIN_CHARS ? 2 : 1;
        if (abs($lenA - $lenB) > $limit) {
            return false;
        }

        $inf = $limit + 1;
        $prev2 = [];
        $prev = range(0, $limit);

        for ($i = 1; $i <= $lenA; ++$i) {
            $curr = [0 => $i];
            $rowMin = $i;
            $lo = max(1, $i - $limit);
            $hi = min($lenB, $i + $limit);

            for ($j = $lo; $j <= $hi; ++$j) {
                $subCost = $charsA[$i - 1] === $charsB[$j - 1] ? 0 : 1;
                $cost = min(
                    ($prev[$j] ?? $inf) + 1,
                    ($curr[$j - 1] ?? $inf) + 1,
                    ($prev[$j - 1] ?? $inf) + $subCost,
                );

                if (
                    $i > 1
                    && $j > 1
                    && $charsA[$i - 1] === $charsB[$j - 2]
                    && $charsA[$i - 2] === $charsB[$j - 1]
                ) {
                    $cost = min($cost, ($prev2[$j - 2] ?? $inf) + 1);
                }

                $curr[$j] = $cost;
                if ($cost < $rowMin) {
                    $rowMin = $cost;
                }
            }

            if ($rowMin > $limit) {
                return false;
            }

            $prev2 = $prev;
            $prev = $curr;
        }

        return ($prev[$lenB] ?? $inf) <= $limit;
    }
}
