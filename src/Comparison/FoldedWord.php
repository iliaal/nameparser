<?php

namespace Iliaal\NameParser\Comparison;

/**
 * Dual forms hold the stripped ("muller") and expanded ("mueller") umlaut/Nordic
 * variants so accented input matches either spelling without equating the plain forms.
 *
 * @internal
 */
final readonly class FoldedWord
{
    private const int MAX_JOIN_WORDS = 8;

    private const int MAX_SPLIT_WORDS = 32;

    public function __construct(
        public string $primary,
        public string $alternate,
    ) {}

    public function hasAlternate(): bool
    {
        return $this->alternate !== $this->primary;
    }

    /**
     * @return list<string>
     */
    public function forms(): array
    {
        return $this->alternate === $this->primary
            ? [$this->primary]
            : [$this->primary, $this->alternate];
    }

    public function equals(self $other): bool
    {
        return $this->primary === $other->primary
            || $this->primary === $other->alternate
            || $this->alternate === $other->primary
            || $this->alternate === $other->alternate;
    }

    /**
     * @param  list<self>  $words
     */
    public static function join(array $words): self
    {
        $primary = '';
        $alternate = '';
        foreach ($words as $word) {
            $primary .= $word->primary;
            $alternate .= $word->alternate;
        }

        return new self($primary, $alternate);
    }

    /**
     * @param  list<self>  $words
     */
    public static function canJoinAsWord(array $words, bool $allowLeadingSingle = false): bool
    {
        $count = count($words);
        if ($count === 0 || $count > self::MAX_JOIN_WORDS) {
            return false;
        }
        if ($count === 1) {
            return true;
        }

        $first = self::wordClass($words[0]->primary);
        $tail = self::wordClass($words[1]->primary);
        if ($first === 0 || ($first !== $tail && ! ($allowLeadingSingle && $first === 1 && $tail === 2))) {
            return false;
        }
        for ($i = 2; $i < $count; ++$i) {
            if (self::wordClass($words[$i]->primary) !== $tail) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<self>  $a
     * @param  list<self>  $b
     */
    public static function sequencesEqual(array $a, array $b, bool $allowLeadingSingle = false): bool
    {
        $n = count($a);
        $m = count($b);
        if ($n === 0 || $m === 0) {
            return $n === $m;
        }
        if ($n === $m) {
            // Each matching pair is already a valid one-word transition.
            foreach ($a as $i => $word) {
                if (! $word->equals($b[$i])) {
                    break;
                }
                if ($i === $n - 1) {
                    return true;
                }
            }
            if ($n === 1) {
                return false;
            }
        }
        if ($n > self::MAX_SPLIT_WORDS || $m > self::MAX_SPLIT_WORDS) {
            return false;
        }

        $joinsB = [];
        for ($j = 0; $j < $m; ++$j) {
            $joinsB[] = self::joinsFrom($b, $j, $allowLeadingSingle);
        }

        // $reached[$i][$j]: the first $i words of $a and the first $j words of $b are the same letters.
        $reached = [0 => [0 => true]];
        for ($i = 0; $i < $n; ++$i) {
            $joinsA = self::joinsFrom($a, $i, $allowLeadingSingle);
            foreach (array_keys($reached[$i] ?? []) as $j) {
                if ($j === $m) {
                    continue;
                }
                foreach ($joinsA as $words => $joined) {
                    if ($joined->equals($b[$j])) {
                        $reached[$i + $words][$j + 1] = true;
                    }
                }
                foreach ($joinsB[$j] as $words => $joined) {
                    if ($joined->equals($a[$i])) {
                        $reached[$i + 1][$j + $words] = true;
                    }
                }
            }
        }

        return isset($reached[$n][$m]);
    }

    /**
     * @param  list<self>  $words
     * @return array<int, self> the word at $start alone and joined with the words after it, by number of words
     */
    private static function joinsFrom(array $words, int $start, bool $allowLeadingSingle): array
    {
        $joins = [1 => $words[$start]];
        for ($length = 2; $start + $length <= count($words); ++$length) {
            $slice = array_slice($words, $start, $length);
            if (! self::canJoinAsWord($slice, $allowLeadingSingle)) {
                break;
            }
            $joins[$length] = self::join($slice);
        }

        return $joins;
    }

    private static function wordClass(string $word): int
    {
        if (strspn($word, 'abcdefghijklmnopqrstuvwxyz') === strlen($word)) {
            return min(strlen($word), 2);
        }
        if (preg_match('/\A(\p{L}\p{M}*+)(\p{L}\p{M}*+)*+\z/u', $word, $match) !== 1) {
            return 0;
        }

        return isset($match[2]) ? 2 : 1;
    }

    public static function matchesAsInitial(self $a, self $b): bool
    {
        return self::isInitialPrefix($a->primary, $b->primary)
            || self::isInitialPrefix($b->primary, $a->primary);
    }

    private static function isInitialPrefix(string $short, string $long): bool
    {
        if (strlen($short) === 1) {
            return $short >= 'a'
                && $short <= 'z'
                && strlen($long) > 1
                && $long[0] === $short;
        }

        if ($long === $short) {
            return false;
        }

        if (preg_match('/\A\p{L}\p{M}*\z/u', $short) !== 1) {
            return false;
        }

        return preg_match('/\A\p{L}\p{M}*/u', $long, $match) === 1 && $match[0] === $short;
    }
}
