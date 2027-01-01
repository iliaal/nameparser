<?php

namespace Iliaal\NameParser;

/**
 * Puts back the space after a leading title: "Dr.John Smith" becomes
 * "Dr. John Smith", so the parser and the confidence pass read both alike.
 *
 * @internal
 */
final class GluedTitles
{
    private const string GLUED_PATTERN = '/\p{L}\.\p{L}/u';

    /**
     * Only titles that lead the text, or lead the part after its first
     * structural comma ("Smith, Dr.John"), are separated.
     *
     * @param  array<int|string, string>  $salutations
     * @param  array<int|string, string>  $suffixes
     * @param  array<string, string>  $connectors
     * @param  array<string, string>  $nicknameDelimiters
     */
    public static function separate(
        string $text,
        array $salutations,
        array $suffixes,
        array $connectors,
        array $nicknameDelimiters,
    ): string {
        // Each split adds a byte and a word. N + 1 words need at least 2N + 1 bytes,
        // so a result of up to 2N bytes stays inside the N-word limit.
        $room = (Text::MAX_INPUT_TOKENS * 2) - strlen($text);
        if ($room < 1 || preg_match(self::GLUED_PATTERN, $text) !== 1) {
            return $text;
        }

        $segments = explode(',', StructuralCommaSplitter::mask($text, $nicknameDelimiters));
        $titleWords = null;

        foreach (array_slice($segments, 0, 2) as $i => $segment) {
            if (preg_match(self::GLUED_PATTERN, $segment) !== 1) {
                continue;
            }

            $words = explode(' ', $segment);

            foreach ($words as $j => $word) {
                if ($word === '') {
                    continue;
                }

                if (preg_match(self::GLUED_PATTERN, $word) === 1) {
                    // After a comma, "DR.NAT" in mixed-case text may be a credential.
                    if ($i > 0 && Text::isUpperCase($word) && ! Text::isUpperCase($text)) {
                        break;
                    }

                    $titles = self::countTitles($word, $salutations, $suffixes);
                    if ($titles > $room) {
                        break;
                    }

                    $room -= $titles;
                    $pieces = explode('.', $word, $titles + 1);
                    $words[$j] = implode('. ', $pieces);
                    $word = $pieces[count($pieces) - 1];
                }

                if (preg_match('/\A(?:\p{L}+\.?|[^\p{L}]+)\z/u', $word) !== 1) {
                    break;
                }

                $titleWords ??= self::titleWords($salutations) + $connectors;
                if (! isset($titleWords[Text::key($word)])) {
                    break;
                }
            }

            $segments[$i] = implode(' ', $words);
        }

        return str_replace(StructuralCommaSplitter::COMMA_PLACEHOLDER, ',', implode(',', $segments));
    }

    /**
     * How many titles, each with its period, stand before the first letter of
     * the rest of the word.
     *
     * @param  array<int|string, string>  $salutations
     * @param  array<int|string, string>  $suffixes
     */
    private static function countTitles(string $word, array $salutations, array $suffixes): int
    {
        // "Dr.PH" and "Dr.PH/MPH" are credentials. strcspn() matches single bytes, so
        // the en dash is replaced first: its first byte also starts the "’" in "Ms.N’Diaye".
        $joined = str_replace("\u{2013}", '-', $word);
        if (isset($suffixes[Text::key($word)])
            || isset($suffixes[Text::key(substr($joined, 0, strcspn($joined, '/-')))])) {
            return 0;
        }

        $pieces = explode('.', $word);
        $titles = 0;

        for ($last = count($pieces) - 1; $titles < $last; $titles++) {
            if (! isset($salutations[Text::key($pieces[$titles])])
                || preg_match('/\A\p{L}+\z/u', $pieces[$titles]) !== 1
                || preg_match('/\A\p{L}/u', $pieces[$titles + 1]) !== 1) {
                break;
            }
        }

        return $titles;
    }

    /**
     * Words that may stand before another title, as in "The Rt Hon Dr.John Smith".
     *
     * @param  array<int|string, string>  $salutations
     * @return array<array-key, true>
     */
    private static function titleWords(array $salutations): array
    {
        $words = ['the' => true];
        foreach (array_keys($salutations) as $key) {
            foreach (explode(' ', (string) $key) as $word) {
                $words[$word] = true;
            }
        }

        return $words;
    }

    private function __construct() {}
}
