<?php

namespace Iliaal\NameParser\Comparison;

/**
 * @internal
 */
final class SurnameComparer
{
    /**
     * @param  list<FoldedWord>  $a
     * @param  list<FoldedWord>  $b
     */
    public static function compare(array $a, array $b): Comparison
    {
        if (FoldedWord::sequencesEqual($a, $b, true)) {
            return new Comparison(Agreement::Same);
        }

        if (self::sameWordMultiset($a, $b)) {
            return new Comparison(Agreement::Same, [Reason::SurnameOrder]);
        }

        if (self::allWordsPresent($a, $b) || self::allWordsPresent($b, $a)) {
            return new Comparison(Agreement::Possible, [Reason::SurnamePart]);
        }

        if (EditDistance::areNear(FoldedWord::join($a), FoldedWord::join($b))) {
            return new Comparison(Agreement::Possible, [Reason::Spelling]);
        }

        return new Comparison(Agreement::Different, [Reason::Surname]);
    }

    /**
     * @param  list<FoldedWord>  $a
     * @param  list<FoldedWord>  $b
     */
    public static function sameWordMultiset(array $a, array $b): bool
    {
        if (count($a) !== count($b)) {
            return false;
        }

        if (! self::allWordsPresent($a, $b) || ! self::allWordsPresent($b, $a)) {
            return false;
        }

        if (! self::hasAnyAlternate($a) && ! self::hasAnyAlternate($b)) {
            return self::samePrimaryMultiset($a, $b);
        }

        return self::hasPerfectMatching($a, $b);
    }

    /**
     * @param  list<FoldedWord>  $subset
     * @param  list<FoldedWord>  $superset
     */
    private static function allWordsPresent(array $subset, array $superset): bool
    {
        $forms = [];
        foreach ($superset as $word) {
            $forms[$word->primary] = true;
            $forms[$word->alternate] = true;
        }

        foreach ($subset as $word) {
            if (! isset($forms[$word->primary]) && ! isset($forms[$word->alternate])) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<FoldedWord>  $words
     */
    private static function hasAnyAlternate(array $words): bool
    {
        foreach ($words as $word) {
            if ($word->hasAlternate()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<FoldedWord>  $a
     * @param  list<FoldedWord>  $b
     */
    private static function samePrimaryMultiset(array $a, array $b): bool
    {
        $counts = [];
        foreach ($a as $word) {
            $counts[$word->primary] = ($counts[$word->primary] ?? 0) + 1;
        }

        foreach ($b as $word) {
            $key = $word->primary;
            if (! isset($counts[$key])) {
                return false;
            }

            if (--$counts[$key] === 0) {
                unset($counts[$key]);
            }
        }

        return $counts === [];
    }

    /**
     * @param  list<FoldedWord>  $left
     * @param  list<FoldedWord>  $right
     */
    private static function hasPerfectMatching(array $left, array $right): bool
    {
        $rightByForm = [];
        foreach ($right as $rightIndex => $word) {
            foreach ($word->forms() as $form) {
                $rightByForm[$form][] = $rightIndex;
            }
        }

        $freeByForm = $rightByForm;
        $matchedLeftByRight = [];

        foreach (self::singleFormFirstOrder($left) as $leftIndex) {
            $claimed = self::claimFreeRight($left[$leftIndex], $freeByForm, $matchedLeftByRight);
            if ($claimed !== null) {
                $matchedLeftByRight[$claimed] = $leftIndex;
                continue;
            }

            $visitedRight = [];
            $visitedForms = [];
            if (! self::augment($leftIndex, $left, $rightByForm, $matchedLeftByRight, $visitedRight, $visitedForms)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<FoldedWord>  $words
     * @return list<int>
     */
    private static function singleFormFirstOrder(array $words): array
    {
        $single = [];
        $dual = [];
        foreach ($words as $index => $word) {
            if ($word->hasAlternate()) {
                $dual[] = $index;
            } else {
                $single[] = $index;
            }
        }

        return [...$single, ...$dual];
    }

    /**
     * @param  array<string, list<int>>  $freeByForm
     * @param  array<int, int>  $matchedLeftByRight
     */
    private static function claimFreeRight(
        FoldedWord $word,
        array &$freeByForm,
        array $matchedLeftByRight,
    ): ?int {
        foreach ($word->forms() as $form) {
            while (isset($freeByForm[$form]) && $freeByForm[$form] !== []) {
                $rightIndex = array_pop($freeByForm[$form]);
                if (! isset($matchedLeftByRight[$rightIndex])) {
                    return $rightIndex;
                }
            }
        }

        return null;
    }

    /**
     * @param  list<FoldedWord>  $left
     * @param  array<string, list<int>>  $rightByForm
     * @param  array<int, int>  $matchedLeftByRight
     * @param  array<int, true>  $visitedRight
     * @param  array<string, true>  $visitedForms
     */
    private static function augment(
        int $leftIndex,
        array $left,
        array $rightByForm,
        array &$matchedLeftByRight,
        array &$visitedRight,
        array &$visitedForms,
    ): bool {
        foreach ($left[$leftIndex]->forms() as $form) {
            if (isset($visitedForms[$form])) {
                continue;
            }
            $visitedForms[$form] = true;

            foreach ($rightByForm[$form] ?? [] as $rightIndex) {
                if (isset($visitedRight[$rightIndex])) {
                    continue;
                }
                $visitedRight[$rightIndex] = true;

                if (
                    ! isset($matchedLeftByRight[$rightIndex])
                    || self::augment(
                        $matchedLeftByRight[$rightIndex],
                        $left,
                        $rightByForm,
                        $matchedLeftByRight,
                        $visitedRight,
                        $visitedForms,
                    )
                ) {
                    $matchedLeftByRight[$rightIndex] = $leftIndex;

                    return true;
                }
            }
        }

        return false;
    }
}
