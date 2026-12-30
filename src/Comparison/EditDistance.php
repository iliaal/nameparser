<?php

namespace Iliaal\NameParser\Comparison;

/**
 * Words under 5 characters collide too easily on unrelated names, so they only match through
 * areNearGiven(). The length caps keep banded edit distance fast on long input.
 *
 * @internal
 */
final class EditDistance
{
    private const int MAX_BYTES = 256;
    private const int MAX_CHARS = 64;
    private const int MIN_CHARS = 5;
    private const int TWO_EDIT_MIN_CHARS = 9;
    private const int SHORT_MIN_CHARS = 3;
    private const array SHORT_SWAPS = ['ck', 'iy', 'sz'];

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

    /**
     * Also accepts short given names that differ by one added letter (Jon, John) or by a letter
     * commonly written for the other (Eric, Erik). Short surnames such as Chan and Chang are
     * separate names, so this rule is not for them. An added final "a" or "e" often makes another
     * name (Paul, Paula; Jan, Jane) and does not count.
     */
    public static function areNearGiven(FoldedWord $a, FoldedWord $b): bool
    {
        if (self::areNear($a, $b)) {
            return true;
        }

        foreach ($a->forms() as $formA) {
            foreach ($b->forms() as $formB) {
                if (self::isShortVariant($formA, $formB)) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function isShortVariant(string $a, string $b): bool
    {
        if (strlen($a) > self::MAX_BYTES || strlen($b) > self::MAX_BYTES) {
            return false;
        }

        $short = mb_str_split($a, 1, 'UTF-8');
        $long = mb_str_split($b, 1, 'UTF-8');
        if (count($short) > count($long)) {
            [$short, $long] = [$long, $short];
        }

        $length = count($short);
        if ($length < self::SHORT_MIN_CHARS || $length >= self::MIN_CHARS || count($long) > $length + 1) {
            return false;
        }

        $at = 0;
        while ($at < $length && $short[$at] === $long[$at]) {
            ++$at;
        }

        if (count($long) > $length) {
            return preg_match('/^\p{L}$/u', $long[$at]) === 1
                && array_slice($short, $at) === array_slice($long, $at + 1)
                && ($at < $length || ! in_array($long[$at], ['a', 'e'], true));
        }

        if ($at === $length || array_slice($short, $at + 1) !== array_slice($long, $at + 1)) {
            return false;
        }

        $pair = [$short[$at], $long[$at]];
        sort($pair);

        return in_array(implode('', $pair), self::SHORT_SWAPS, true);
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
