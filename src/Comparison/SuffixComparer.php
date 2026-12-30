<?php

namespace Iliaal\NameParser\Comparison;

/**
 * Generation codes: 'jr', 'sr', or the number as a string ('2' for II, 2nd and 2).
 *
 * @internal
 */
final class SuffixComparer
{
    /**
     * Only what cannot be a name word: V, VI, IX and X stay part of the name.
     *
     * @var list<string>
     */
    private const array EMBEDDED_WORDS = ['jr', 'jnr', 'sr', 'snr', 'ii', 'iii', 'iv', 'vii', 'viii'];

    /**
     * @var array<string, string>
     */
    private const array WORDS = [
        'jr' => 'jr',
        'jnr' => 'jr',
        'junior' => 'jr',
        'sr' => 'sr',
        'snr' => 'sr',
        'senior' => 'sr',
    ];

    /**
     * @param  list<FoldedWord>  $words
     * @return list<string>
     */
    public static function codes(array $words): array
    {
        $codes = [];
        foreach ($words as $word) {
            $code = self::code($word->primary);
            if ($code !== null && ! in_array($code, $codes, true)) {
                $codes[] = $code;
            }
        }
        sort($codes, SORT_STRING);

        return $codes;
    }

    public static function isEmbedded(FoldedWord $word): bool
    {
        return in_array($word->primary, self::EMBEDDED_WORDS, true);
    }

    /**
     * @param  list<string>  $a
     * @param  list<string>  $b
     */
    public static function compare(array $a, array $b): Comparison
    {
        if ($a === $b) {
            return new Comparison(Agreement::Same);
        }

        if ($a === [] || $b === []) {
            return new Comparison(Agreement::Same, [Reason::SuffixMissing]);
        }

        $juniorIsSecond = (in_array('jr', $a, true) && in_array('2', $b, true))
            || (in_array('2', $a, true) && in_array('jr', $b, true));

        return new Comparison(
            $juniorIsSecond || array_intersect($a, $b) !== [] ? Agreement::Possible : Agreement::Different,
            [Reason::Suffix],
        );
    }

    private static function code(string $word): ?string
    {
        if (isset(self::WORDS[$word])) {
            return self::WORDS[$word];
        }

        if (preg_match('/\A([1-9]\d?)(?:st|nd|rd|th)?\z/', $word, $match) === 1) {
            return $match[1];
        }

        if ($word === '' || preg_match('/\A(x{0,3})(ix|iv|v?i{0,3})\z/', $word, $match) !== 1) {
            return null;
        }

        $ones = ['' => 0, 'i' => 1, 'ii' => 2, 'iii' => 3, 'iv' => 4, 'v' => 5, 'vi' => 6, 'vii' => 7, 'viii' => 8, 'ix' => 9];

        return (string) (10 * strlen($match[1]) + $ones[$match[2]]);
    }
}
