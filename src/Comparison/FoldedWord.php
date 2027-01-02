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

        return self::joinablePrefixLength($words, 0, $allowLeadingSingle) === $count;
    }

    /**
     * @param  list<self>  $words
     */
    private static function joinablePrefixLength(array $words, int $start, bool $allowLeadingSingle): int
    {
        $limit = min(count($words) - $start, self::MAX_JOIN_WORDS);
        if ($limit < 2) {
            return $limit;
        }

        $first = self::wordClass($words[$start]->primary);
        $tail = self::wordClass($words[$start + 1]->primary);
        if ($first === 0 || ($first !== $tail && ! ($allowLeadingSingle && $first === 1 && $tail === 2))) {
            return 1;
        }

        for ($length = 2; $length < $limit; ++$length) {
            if (self::wordClass($words[$start + $length]->primary) !== $tail) {
                return $length;
            }
        }

        return $limit;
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

        // Build joins only for states reached by an equal prefix. Most
        // unrelated compound names fail at the first few words; building
        // all their remaining joins does not affect the answer.
        $joinsB = [];

        // $reached[$i][$j]: the first $i words of $a and the first $j words of $b are the same letters.
        $reached = [0 => [0 => true]];
        for ($i = 0; $i < $n; ++$i) {
            $joinsA = null;
            foreach (array_keys($reached[$i] ?? []) as $j) {
                if ($j === $m) {
                    continue;
                }
                $joinsA ??= self::joinsFrom($a, $i, $allowLeadingSingle);
                $joinsB[$j] ??= self::joinsFrom($b, $j, $allowLeadingSingle);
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
        $first = $words[$start];
        $joins = [1 => $first];
        $limit = self::joinablePrefixLength($words, $start, $allowLeadingSingle);
        $primary = $first->primary;
        $alternate = $first->alternate;
        for ($length = 2; $length <= $limit; ++$length) {
            $word = $words[$start + $length - 1];
            $primary .= $word->primary;
            $alternate .= $word->alternate;
            $joins[$length] = new self($primary, $alternate);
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
