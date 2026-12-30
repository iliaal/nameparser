<?php

namespace Iliaal\NameParser\Comparison;

/**
 * @internal
 */
final class GivenNameComparer
{
    private const int MASK_NICKNAME = 1;
    private const int MASK_INITIAL = 2;
    private const int MASK_SPELLING = 4;

    /**
     * @var array<string, array<string, true>>
     */
    private array $nicknames = [];

    /**
     * @param  iterable<array{string, string}>  $nicknames
     */
    public function __construct(iterable $nicknames = [])
    {
        foreach ($nicknames as [$left, $right]) {
            if (! NameFolder::isReadableText($left) || ! NameFolder::isReadableText($right)) {
                continue;
            }

            $leftWords = NameFolder::foldWords($left);
            $rightWords = NameFolder::foldWords($right);
            if (! FoldedWord::canJoinAsWord($leftWords) || ! FoldedWord::canJoinAsWord($rightWords)) {
                continue;
            }

            $this->registerNicknamePair(FoldedWord::join($leftWords), FoldedWord::join($rightWords));
        }
    }

    public function compare(FoldedName $a, FoldedName $b): Comparison
    {
        if (FoldedWord::sequencesEqual($a->given, $b->given)) {
            return new Comparison(Agreement::Same);
        }

        $firstAgreement = Agreement::Same;
        $firstReasons = [];
        $middleA = $a->middle;
        $middleB = $b->middle;

        if (! $a->first->equals($b->first)) {
            if ($this->matchesFirstByNickname($a, $b)) {
                $firstReasons = [Reason::Nickname];
            } elseif (FoldedWord::matchesAsInitial($a->first, $b->first)) {
                $firstAgreement = Agreement::Possible;
                $firstReasons = [Reason::FirstInitial];
            } else {
                $matchInA = self::findMatchingIndex($middleA, $b->first);
                $matchInB = self::findMatchingIndex($middleB, $a->first);

                if ($matchInA !== null || $matchInB !== null) {
                    $firstAgreement = Agreement::Possible;
                    $firstReasons = [Reason::KnownByMiddleName];
                    if ($matchInA !== null) {
                        array_splice($middleA, $matchInA, 1);
                    }
                    if ($matchInB !== null) {
                        array_splice($middleB, $matchInB, 1);
                    }
                } elseif (EditDistance::areNearGiven($a->first, $b->first)) {
                    $firstAgreement = Agreement::Possible;
                    $firstReasons = [Reason::Spelling];
                } else {
                    return new Comparison(Agreement::Different, [Reason::FirstName]);
                }
            }
        }

        return $this->compareMiddles($middleA, $middleB, $firstAgreement, $firstReasons);
    }

    /**
     * @param  list<FoldedWord>  $middleA
     * @param  list<FoldedWord>  $middleB
     * @param  list<Reason>  $firstReasons
     */
    private function compareMiddles(
        array $middleA,
        array $middleB,
        Agreement $firstAgreement,
        array $firstReasons,
    ): Comparison {
        if ($middleA === [] && $middleB === []) {
            return new Comparison($firstAgreement, $firstReasons);
        }

        if ($middleA === [] || $middleB === []) {
            return new Comparison($firstAgreement, [...$firstReasons, Reason::MiddleMissing]);
        }

        if (count($middleA) <= count($middleB)) {
            $short = $middleA;
            $long = $middleB;
        } else {
            $short = $middleB;
            $long = $middleA;
        }

        $mask = $this->findBestMiddleMask($short, $long);
        if ($mask === null) {
            return new Comparison(Agreement::Different, [Reason::MiddleName]);
        }

        $reasons = $firstReasons;
        if (($mask & self::MASK_NICKNAME) !== 0) {
            $reasons[] = Reason::Nickname;
        }
        if (($mask & self::MASK_INITIAL) !== 0) {
            $reasons[] = Reason::MiddleInitial;
        }
        if (count($long) > count($short)) {
            $reasons[] = Reason::MiddleMissing;
        }
        if (($mask & self::MASK_SPELLING) !== 0) {
            $reasons[] = Reason::Spelling;
        }

        $agreement = $firstAgreement === Agreement::Possible || ($mask & self::MASK_SPELLING) !== 0
            ? Agreement::Possible
            : Agreement::Same;

        return new Comparison($agreement, $reasons);
    }

    /**
     * Tries allowed match-kind masks in priority order instead of taking the first loose hit
     * so a later exact match (e.g. "Alan" in "A. Alan") beats an earlier initial or typo.
     *
     * @param  list<FoldedWord>  $short
     * @param  list<FoldedWord>  $long
     */
    private function findBestMiddleMask(array $short, array $long): ?int
    {
        for ($mask = 0; $mask <= 3; ++$mask) {
            if ($this->fitsInOrder($short, $long, $mask)) {
                return $mask;
            }
        }

        if (! $this->fitsInOrder($short, $long, 7)) {
            return null;
        }

        for ($mask = 4; $mask <= 6; ++$mask) {
            if ($this->fitsInOrder($short, $long, $mask)) {
                return $mask;
            }
        }

        return 7;
    }

    /**
     * @param  list<FoldedWord>  $short
     * @param  list<FoldedWord>  $long
     */
    private function fitsInOrder(array $short, array $long, int $mask): bool
    {
        $shortCount = count($short);
        $longCount = count($long);
        $longIndex = 0;

        for ($i = 0; $i < $shortCount; ++$i) {
            $maxLongIndex = $longCount - ($shortCount - $i);
            while ($longIndex <= $maxLongIndex && ! $this->wordAllowedByMask($short[$i], $long[$longIndex], $mask)) {
                ++$longIndex;
            }

            if ($longIndex > $maxLongIndex) {
                return false;
            }

            ++$longIndex;
        }

        return true;
    }

    private function wordAllowedByMask(FoldedWord $a, FoldedWord $b, int $mask): bool
    {
        if ($a->equals($b)) {
            return true;
        }

        if ($mask === 0) {
            return false;
        }

        if ($this->areNicknames($a, $b)) {
            return ($mask & self::MASK_NICKNAME) !== 0;
        }

        if (FoldedWord::matchesAsInitial($a, $b)) {
            return ($mask & self::MASK_INITIAL) !== 0;
        }

        if (($mask & self::MASK_SPELLING) !== 0) {
            return EditDistance::areNearGiven($a, $b);
        }

        return false;
    }

    private function matchesFirstByNickname(FoldedName $a, FoldedName $b): bool
    {
        if ($this->areNicknames($a->first, $b->first)) {
            return true;
        }

        if ($a->nickname !== [] && FoldedWord::sequencesEqual($a->nickname, [$b->first])) {
            return true;
        }

        return $b->nickname !== [] && FoldedWord::sequencesEqual($b->nickname, [$a->first]);
    }

    private function registerNicknamePair(FoldedWord $left, FoldedWord $right): void
    {
        foreach ($left->forms() as $leftForm) {
            foreach ($right->forms() as $rightForm) {
                $this->nicknames[$leftForm][$rightForm] = true;
                $this->nicknames[$rightForm][$leftForm] = true;
            }
        }
    }

    private function areNicknames(FoldedWord $a, FoldedWord $b): bool
    {
        foreach ($a->forms() as $formA) {
            if (! isset($this->nicknames[$formA])) {
                continue;
            }

            foreach ($b->forms() as $formB) {
                if (isset($this->nicknames[$formA][$formB])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  list<FoldedWord>  $words
     */
    private static function findMatchingIndex(array $words, FoldedWord $target): ?int
    {
        foreach ($words as $index => $word) {
            if ($word->equals($target)) {
                return $index;
            }
        }

        return null;
    }
}
