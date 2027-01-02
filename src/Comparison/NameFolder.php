<?php

namespace Iliaal\NameParser\Comparison;

/**
 * @internal
 */
final class NameFolder
{
    private const int MAX_BYTES = 1024;
    private const int SHORT_LATIN_FOLD_BYTES = 20;
    private const string PLAIN_WORD_SEPARATOR = ' ';
    private const string PLAIN_WORDS_PATTERN = '/^[A-Za-z0-9]+(?:'
        . self::PLAIN_WORD_SEPARATOR . '[A-Za-z0-9]+)*\z/';

    /**
     * @var list<string>
     */
    private const array STRIPPED_PUNCTUATION = ["'", "\u{2019}", "\u{2018}", "\u{02BC}", '`', '.'];

    /**
     * @var array<string, string>
     */
    private const array UMLAUT_EXPANSIONS = [
        'ä' => 'ae',
        'ö' => 'oe',
        'ü' => 'ue',
        'ø' => 'oe',
        'å' => 'aa',
        "a\u{0308}" => 'ae',
        "o\u{0308}" => 'oe',
        "u\u{0308}" => 'ue',
        "a\u{030A}" => 'aa',
    ];

    /**
     * @var list<string>
     */
    private const array SCRIPTS = [
        'Latin', 'Cyrillic', 'Greek', 'Arabic', 'Hebrew', 'Han', 'Hiragana', 'Katakana', 'Hangul',
        'Devanagari', 'Bengali', 'Gurmukhi', 'Gujarati', 'Oriya', 'Tamil', 'Telugu', 'Kannada',
        'Malayalam', 'Sinhala', 'Thai', 'Lao', 'Tibetan', 'Myanmar', 'Georgian', 'Armenian',
        'Ethiopic', 'Khmer', 'Mongolian', 'Syriac', 'Thaana', 'Cherokee', 'Canadian_Aboriginal',
        'Coptic', 'Tifinagh', 'Adlam', 'Nko', 'Vai', 'Bamum', 'Yi', 'Bopomofo', 'Javanese',
        'Balinese', 'Sundanese', 'Tagalog', 'Buginese', 'Batak', 'Lisu', 'Miao', 'Ol_Chiki',
    ];

    public static function isReadableText(string $text): bool
    {
        return strlen($text) <= self::MAX_BYTES && mb_check_encoding($text, 'UTF-8');
    }

    public static function isReadable(NameParts $parts): bool
    {
        $fields = [$parts->given, $parts->surname, $parts->middle, $parts->suffix, $parts->nickname];
        foreach ($fields as $field) {
            if (! self::isReadableText($field)) {
                return false;
            }
        }

        return true;
    }

    public static function foldName(NameParts $parts): ?FoldedName
    {
        $given = self::foldWords($parts->given);
        $surname = self::foldWords($parts->surname);
        if ($given === [] || $surname === []) {
            return null;
        }

        $middle = self::foldWords($parts->middle);
        $allGiven = [...$given, ...$middle];
        $first = $allGiven[0];
        $suffixWords = self::foldWords($parts->suffix);

        if (count($surname) > 1 && SuffixComparer::isEmbedded($surname[array_key_last($surname)])) {
            $suffixWords[] = array_pop($surname);
        }

        // J.R. are two initials, JR is a suffix. Use the last field that
        // contributed words and ignore trailing separators discarded by foldWords().
        $lastGiven = $middle === [] ? $parts->given : $parts->middle;
        $endsInInitials = count($allGiven) > 1
            && str_contains($lastGiven, '.')
            && preg_match('/\p{L}\.\s*\p{L}\p{M}*+[^\p{L}\p{M}\p{Nd}]*\z/u', $lastGiven) === 1;
        if (count($allGiven) > 1 && ! $endsInInitials && SuffixComparer::isEmbedded($allGiven[array_key_last($allGiven)])) {
            $suffixWords[] = array_pop($allGiven);
        }

        $textWords = [];
        foreach ($allGiven as $word) {
            $textWords[] = $word->primary;
        }
        foreach ($surname as $word) {
            $textWords[] = $word->primary;
        }

        return new FoldedName(
            $first,
            array_slice($allGiven, 1),
            $allGiven,
            $surname,
            self::foldWords($parts->nickname),
            SuffixComparer::codes($suffixWords),
            implode(' ', $textWords),
        );
    }

    /**
     * @return list<FoldedWord>
     */
    public static function foldWords(string $text): array
    {
        // Plain ASCII words separated by single spaces need only ASCII lowercasing.
        if ($text === '') {
            return [];
        }
        if (preg_match(self::PLAIN_WORDS_PATTERN, $text) === 1) {
            $words = [];
            foreach (explode(self::PLAIN_WORD_SEPARATOR, strtolower($text)) as $token) {
                $words[] = new FoldedWord($token, $token);
            }
            return $words;
        }
        $lower = mb_strtolower($text, 'UTF-8');
        $cleaned = str_replace(self::STRIPPED_PUNCTUATION, '', $lower);
        $tokens = preg_split('/[^\p{L}\p{M}\p{Nd}]+/u', $cleaned, -1, PREG_SPLIT_NO_EMPTY);
        if ($tokens === false) {
            return [];
        }

        $words = [];
        foreach ($tokens as $token) {
            $word = self::foldToken($token);
            if ($word !== null) {
                $words[] = $word;
            }
        }

        return $words;
    }

    public static function hasDifferentScripts(FoldedName $a, FoldedName $b): bool
    {
        if (preg_match('/\p{Latin}/u', $a->text) === 1 && preg_match('/\p{Latin}/u', $b->text) === 1) {
            return false;
        }

        if (preg_match('/\p{L}/u', $a->text) !== 1 || preg_match('/\p{L}/u', $b->text) !== 1) {
            return false;
        }

        $anyDetected = false;
        foreach (self::SCRIPTS as $script) {
            $pattern = '/\p{' . $script . '}/u';
            $inA = preg_match($pattern, $a->text) === 1;
            $inB = preg_match($pattern, $b->text) === 1;
            if ($inA && $inB) {
                return false;
            }
            if ($inA || $inB) {
                $anyDetected = true;
            }
        }

        return $anyDetected;
    }

    private static function foldToken(string $token): ?FoldedWord
    {
        if (preg_match('/[\x80-\xFF]/', $token) !== 1) {
            return new FoldedWord($token, $token);
        }

        $primary = self::stripLatinMarks(self::foldLatin($token)) ?? $token;
        if ($primary === '') {
            return null;
        }

        if ($primary === $token) {
            return new FoldedWord($primary, $primary);
        }

        $expanded = strtr($token, self::UMLAUT_EXPANSIONS);
        if ($expanded === $token) {
            return new FoldedWord($primary, $primary);
        }

        $alternate = self::stripLatinMarks(self::foldLatin($expanded)) ?? $primary;

        return new FoldedWord($primary, $alternate);
    }

    // Every LatinFold::MAP key is one complete UTF-8 character. Looking up
    // only the non-ASCII characters of a short word avoids scanning it with
    // the whole translation table.
    private static function foldLatin(string $token): string
    {
        $length = strlen($token);
        if ($length > self::SHORT_LATIN_FOLD_BYTES) {
            return strtr($token, LatinFold::MAP);
        }

        $folded = '';
        $start = 0;
        $offset = 0;
        while ($offset < $length) {
            $byte = $token[$offset];
            if ($byte < "\x80") {
                ++$offset;
                continue;
            }

            $size = $byte < "\xE0" ? 2 : ($byte < "\xF0" ? 3 : 4);
            $char = substr($token, $offset, $size);
            $replacement = LatinFold::MAP[$char] ?? null;
            if ($replacement !== null) {
                $folded .= substr($token, $start, $offset - $start) . $replacement;
                $start = $offset + $size;
            }
            $offset += $size;
        }

        return $start === 0 ? $token : $folded . substr($token, $start);
    }

    private static function stripLatinMarks(string $text): ?string
    {
        return preg_replace('/(?<=\p{Latin})\p{M}+/u', '', $text);
    }
}
