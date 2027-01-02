<?php

namespace Iliaal\NameParser;

use Iliaal\NameParser\Mapper\NicknameMapper;

/**
 * Shared normalization keeps parser and confidence case signals consistent.
 *
 * @internal
 */
final class Text
{
    public const int MAX_INPUT_BYTES = 1024 * 1024;

    public const int MAX_INPUT_TOKENS = 65536;

    /**
     * Printable ASCII with only single interior spaces needs no normalization.
     */
    public const string NORMALIZED_ASCII_NAME_PATTERN = '/\A[\x21-\x7e]++(?: [\x21-\x7e]++)*+\z/';

    /**
     * A pair of curly double quotes (U+201C to U+201F) in the positions where a
     * straight pair can wrap a nickname; quotes inside a word do not match.
     */
    private const string CURLY_QUOTED_PATTERN = '/(?<=\A|[ ,(\[{<\'])[\x{201C}-\x{201F}]([^"\x{201C}-\x{201F}]*+)[\x{201C}-\x{201F}](?=[ ,)\]}>\']|\z)/u';

    private const int MAX_NICKNAME_DELIMITER_BYTES = 64;

    /**
     * Words that are particles only before "'t", as in "in 't Veld".
     */
    private const array PREPOSITIONS_BEFORE_ARTICLE = [
        'aan' => true,
        'in' => true,
        'op' => true,
        'uit' => true,
    ];

    private const int MAX_NICKNAME_DELIMITER_PAIRS = 32;

    private const int MAX_KEY_CACHE_ENTRIES = 4096;

    private const int KEY_CACHE_EVICT_BATCH = 1024;

    /**
     * Bound retained bytes as well as entry count; larger tokens bypass caching.
     */
    private const int MAX_LONG_KEY_BYTES = 4096;

    private const int MAX_LONG_KEY_CACHE_ENTRIES = 256;

    private const int LONG_KEY_CACHE_EVICT_BATCH = 64;

    private const array CREDENTIAL_TAIL_NOISE_KEYS = [
        'unknown' => true,
    ];

    /**
     * @var array<string, string>
     */
    private static array $cache = [];

    /**
     * @var array<string, string>
     */
    private static array $longCache = [];

    /**
     * Last sanitizeNicknameDelimiters() input and result.
     *
     * @var array{array<array-key, string>, array<string, string>}|null
     */
    private static ?array $sanitizedDelimiters = null;

    public static function assertInputByteBudget(string $input): void
    {
        if (strlen($input) > self::MAX_INPUT_BYTES) {
            throw new \LengthException(
                'Name input exceeds the ' . self::MAX_INPUT_BYTES . '-byte limit.',
            );
        }
    }

    public static function assertValidWhitespace(string $whitespace): void
    {
        if (! mb_check_encoding($whitespace, 'UTF-8')) {
            throw new \InvalidArgumentException('Whitespace characters must be valid UTF-8.');
        }
    }

    /**
     * U+2028/U+2029 separate words like a line break, so they become spaces
     * rather than being stripped and gluing the neighbouring tokens together.
     */
    public static function replaceLineSeparators(string $text): string
    {
        return str_replace(["\u{2028}", "\u{2029}"], ' ', $text);
    }

    /**
     * Removes Cc controls and every Cf format character (bidi controls,
     * zero-width characters, soft hyphen, tag characters): none is visible
     * name content, and each can reorder, hide, or smuggle text. Invalid
     * UTF-8 is scrubbed first so the /u pass cannot fail and hand back the
     * unstripped string.
     */
    public static function stripControlChars(string $text, bool $preserveTab = false): string
    {
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_scrub($text, 'UTF-8');
        }

        $pattern = $preserveTab ? '/(?!\t)[\p{Cc}\p{Cf}]/u' : '/[\p{Cc}\p{Cf}]/u';
        $stripped = preg_replace($pattern, '', $text);

        if ($stripped === null) {
            throw new \UnexpectedValueException(
                'Control-character stripping failed: ' . preg_last_error_msg(),
            );
        }

        return $stripped;
    }

    /**
     * Rewrites “Bob” to "Bob", so a curly pair is read like the configured
     * straight pair. A curly pair in the default table would instead stop
     * StructuralCommaSplitter from shielding nickname commas in long input.
     * Tables without the straight pair, or with a curly delimiter of their own,
     * leave the text unchanged.
     *
     * @param  array<string, string>  $nicknameDelimiters
     */
    public static function straightenCurlyQuotes(string $text, array $nicknameDelimiters): string
    {
        // U+201C to U+201F start with these two bytes.
        if (! str_contains($text, "\xE2\x80")) {
            return $text;
        }

        $delimiters = self::sanitizeNicknameDelimiters($nicknameDelimiters);
        if (($delimiters['"'] ?? null) !== '"') {
            return $text;
        }

        foreach ($delimiters as $open => $close) {
            if (preg_match('/[\x{201C}-\x{201F}]/u', $open . $close) === 1) {
                return $text;
            }
        }

        $text = preg_replace(self::CURLY_QUOTED_PATTERN, '"$1"', $text) ?? $text;
        if ($delimiters === NicknameMapper::DEFAULT_DELIMITERS) {
            return $text;
        }

        // Custom wrappers can have multibyte or multi-character endpoints.
        // Only normalize a directly enclosed quote pair at real token boundaries.
        foreach ($delimiters as $open => $close) {
            if ((NicknameMapper::DEFAULT_DELIMITERS[$open] ?? null) === $close
                || ! str_contains($text, (string) $open . "\xE2\x80")) {
                continue;
            }
            $pattern = '/(?<=\A|[ ,])(' . preg_quote((string) $open, '/') . ')'
                . '[\x{201C}-\x{201F}]([^"\x{201C}-\x{201F}]*+)[\x{201C}-\x{201F}]'
                . '(' . preg_quote($close, '/') . ')(?=[ ,]|[.;:]+(?:[ ,]|\z)|\z)/u';
            $text = preg_replace($pattern, '$1"$2"$3', $text) ?? $text;
        }

        return $text;
    }

    public static function assertInputTokenCount(int $count): void
    {
        if ($count > self::MAX_INPUT_TOKENS) {
            throw new \LengthException(
                'Name input exceeds the ' . self::MAX_INPUT_TOKENS . '-token limit.',
            );
        }
    }

    /**
     * registry lookup key for the given word
     */
    public static function key(string $word): string
    {
        $length = strlen($word);

        if ($length > self::MAX_LONG_KEY_BYTES) {
            return self::transform($word);
        }

        if ($length > 64) {
            if (isset(self::$longCache[$word])) {
                return self::$longCache[$word];
            }

            if (count(self::$longCache) >= self::MAX_LONG_KEY_CACHE_ENTRIES) {
                self::$longCache = array_slice(
                    self::$longCache,
                    self::LONG_KEY_CACHE_EVICT_BATCH,
                    null,
                    true,
                );
            }

            return self::$longCache[$word] = self::transform($word);
        }

        if (isset(self::$cache[$word])) {
            return self::$cache[$word];
        }

        // Evict the oldest quarter to avoid a wholesale cache-miss cliff.
        if (count(self::$cache) >= self::MAX_KEY_CACHE_ENTRIES) {
            self::$cache = array_slice(
                self::$cache,
                self::KEY_CACHE_EVICT_BATCH,
                null,
                true,
            );
        }

        return self::$cache[$word] = self::transform($word);
    }

    /**
     * release cached key transforms (long-running importers)
     */
    public static function clearCache(): void
    {
        self::$cache = [];
        self::$longCache = [];
        self::$sanitizedDelimiters = null;
    }

    private static function transform(string $word): string
    {
        $key = str_replace('.', '', $word);
        $key = trim($key, " \r\n\t\"'()[]{}<>");
        $key = rtrim($key, ',;:)');

        return mb_strtolower($key, 'UTF-8');
    }

    /**
     * The dictionary key of a surname particle, or null for any other word.
     * key() trims the apostrophe of the Dutch "'t", so that form is looked up
     * with it, and a curly one counts as straight.
     *
     * @param  array<int|string, string>  $particles
     * @param  string|null  $key  a mapper's own key for the word, if it has one
     */
    public static function particleKey(string $word, array $particles, ?string $key = null): ?string
    {
        $key ??= self::key($word);
        if (array_key_exists($key, $particles)) {
            return $key;
        }

        if (preg_match('/\A(van)?[\'\x{2018}\x{2019}]t\z/iu', $word, $matches) !== 1) {
            return null;
        }

        $key = strtolower($matches[1] ?? '') . "'t";

        return array_key_exists($key, $particles) ? $key : null;
    }

    /**
     * Whether a word that "'t" follows is a particle, as in "in 't Veld".
     * "I.N. 't Veld" and "AAN 't Goor" have initials; "AAN 'T GOOR" has none.
     *
     * @param  string|null  $surname  the word after "'t", if there is one
     * @param  string|null  $key  a mapper's own key for the word, if it has one
     */
    public static function isPrepositionBeforeArticle(string $word, ?string $surname, ?string $key = null): bool
    {
        return isset(self::PREPOSITIONS_BEFORE_ARTICLE[$key ?? self::key($word)])
            && ! str_contains($word, '.')
            && ($surname === null || ! self::isUpperCase($word) || self::isUpperCase($surname));
    }

    public static function letters(string $word): string
    {
        return preg_replace('/[^\p{L}\p{M}]/u', '', $word) ?? '';
    }

    /**
     * @return list<string>
     */
    public static function graphemes(string $word): array
    {
        if ($word === '') {
            return [];
        }

        $matches = [];

        if (preg_match_all('/\X/u', $word, $matches) === false) {
            return str_split($word);
        }

        return $matches[0];
    }

    public static function graphemeLengthUpTo(string $word, int $limit): int
    {
        if ($word === '' || $limit < 1) {
            return 0;
        }

        $length = 0;
        $offset = 0;
        $bytes = strlen($word);

        while ($offset < $bytes && $length < $limit) {
            $match = [];
            $matched = preg_match('/\G\X/u', $word, $match, 0, $offset);

            if ($matched !== 1) {
                return min($limit, $bytes);
            }

            $offset += strlen($match[0]);
            ++$length;
        }

        return $length;
    }

    /**
     * @param  array<string, string>  $delimiters
     * @return array<string, string>
     */
    public static function sanitizeNicknameDelimiters(array $delimiters): array
    {
        // Every mapper and segment parser re-sanitizes the same table; reuse the last small table's result.
        if (self::$sanitizedDelimiters !== null && $delimiters === self::$sanitizedDelimiters[0]) {
            return self::$sanitizedDelimiters[1];
        }

        $isValid = static fn(string $close, string $open): bool => $open !== ''
            && $close !== ''
            && strlen($open) <= self::MAX_NICKNAME_DELIMITER_BYTES
            && strlen($close) <= self::MAX_NICKNAME_DELIMITER_BYTES
            && mb_check_encoding($open, 'UTF-8')
            && mb_check_encoding($close, 'UTF-8')
            && ! self::containsStructuralChar($open)
            && ! self::containsStructuralChar($close);
        $sanitized = [];
        // Snapshot by value so a reference inside the caller's table cannot change a cached entry.
        $snapshot = [];
        $cacheable = count($delimiters) <= self::MAX_NICKNAME_DELIMITER_PAIRS;

        foreach ($delimiters as $open => $close) {
            // Validate before caching so malformed values retain their TypeError behavior.
            $valid = $isValid($close, (string) $open);
            if ($cacheable && (strlen((string) $open) > self::MAX_NICKNAME_DELIMITER_BYTES
                || strlen($close) > self::MAX_NICKNAME_DELIMITER_BYTES)) {
                // Rejected entries can still be huge; bound retained bytes, not just pair count.
                $cacheable = false;
                $snapshot = [];
            }
            if ($cacheable) {
                $snapshot[$open] = $close;
            }
            // Retain only the bounded result.
            if ($valid
                && count($sanitized) < self::MAX_NICKNAME_DELIMITER_PAIRS) {
                $sanitized[$open] = $close;
            }
        }

        self::$sanitizedDelimiters = $cacheable ? [$snapshot, $sanitized] : null;

        return $sanitized;
    }

    /**
     * Commas, NUL placeholders, and whitespace/control characters would corrupt splitting.
     */
    private static function containsStructuralChar(string $delimiter): bool
    {
        return str_contains($delimiter, ',')
            || str_contains($delimiter, "\x00")
            || preg_match('/[\s\p{Cc}\p{Cf}]/u', $delimiter) === 1;
    }

    public static function isCredentialTailNoise(string $token): bool
    {
        if (isset(self::CREDENTIAL_TAIL_NOISE_KEYS[self::key($token)])) {
            return true;
        }

        return preg_match('/[\p{L}\p{N}]/u', $token) !== 1;
    }

    /**
     * A word of nothing but dashes, such as the one in "John Smith, MD - Chief".
     */
    public static function isDash(string $token): bool
    {
        $first = $token[0] ?? '';

        // Ordinary ASCII words avoid the regex.
        return ($first === '-' || $first >= "\x80")
            && preg_match('/\A[\p{Pd}\x{2212}]++\z/u', $token) === 1;
    }

    /**
     * Unlike punctuation noise, placeholders drop wherever a credential anchor exists.
     */
    public static function isCredentialPlaceholder(string $token): bool
    {
        return isset(self::CREDENTIAL_TAIL_NOISE_KEYS[self::key($token)]);
    }

    /**
     * Extract letters once for all case predicates; uncased scripts set neither upper nor lower.
     *
     * @return array{letters: string, upper: bool, lower: bool, cased: bool}
     */
    public static function analyzeToken(string $word): array
    {
        if (preg_match('/\A[A-Za-z]+\z/', $word) === 1) {
            return [
                'letters' => $word,
                'upper' => $word === strtoupper($word),
                'lower' => $word === strtolower($word),
                'cased' => true,
            ];
        }

        $letters = self::letters($word);

        if ($letters === '') {
            return ['letters' => '', 'upper' => false, 'lower' => false, 'cased' => false];
        }

        $upper = mb_strtoupper($letters, 'UTF-8');
        $lower = mb_strtolower($letters, 'UTF-8');
        $cased = $upper !== $lower;

        return [
            'letters' => $letters,
            'upper' => $cased && $letters === $upper,
            'lower' => $cased && $letters === $lower,
            'cased' => $cased,
        ];
    }

    /**
     * true when every cased token is uppercase and at least one cased token
     * exists (letters via letters(), caseless scripts via isCased semantics)
     *
     * @param  list<string>  $tokens
     */
    public static function isUniformUpperTokens(array $tokens): bool
    {
        $hasCased = false;

        foreach ($tokens as $token) {
            $analysis = self::analyzeToken((string) $token);

            if (! $analysis['cased']) {
                continue;
            }

            $hasCased = true;

            if (! $analysis['upper']) {
                return false;
            }
        }

        return $hasCased;
    }

    /**
     * a token that carries no lowercase letter, so it cannot be a title-case
     * name part: the spaced remainder of a credential ("D" in "PHARM D"), a
     * registration number ("2838"), or stray punctuation. Too weak to mark a
     * tail as credentials on its own; callers require a real candidate beside
     * it.
     */
    public static function isCredentialTailRider(string $token): bool
    {
        $letters = self::letters($token);

        return $letters === mb_strtoupper($letters, 'UTF-8');
    }

    /**
     * true when the word's letters are all uppercase and carry a case signal
     * (letters exist and are not caseless)
     */
    public static function isUpperCase(string $word): bool
    {
        if (preg_match('/\A[A-Za-z]+\z/', $word) === 1) {
            return strspn($word, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ') === strlen($word);
        }

        $letters = self::letters($word);

        return $letters !== ''
            && $letters === mb_strtoupper($letters, 'UTF-8')
            && $letters !== mb_strtolower($letters, 'UTF-8');
    }

    /**
     * true when the word's letters are all lowercase and carry a case signal
     */
    public static function isLowerCase(string $word): bool
    {
        if (preg_match('/\A[A-Za-z]+\z/', $word) === 1) {
            return strspn($word, 'abcdefghijklmnopqrstuvwxyz') === strlen($word);
        }

        $letters = self::letters($word);

        return $letters !== ''
            && $letters === mb_strtolower($letters, 'UTF-8')
            && $letters !== mb_strtoupper($letters, 'UTF-8');
    }

    /**
     * true when the word's letters have a distinct upper/lower form (Latin,
     * Greek, Cyrillic) rather than a caseless script (Han, Hebrew, Arabic)
     */
    public static function isCased(string $word): bool
    {
        if (preg_match('/\A[A-Za-z]+\z/', $word) === 1) {
            return true;
        }

        $letters = self::letters($word);

        return $letters !== ''
            && mb_strtoupper($letters, 'UTF-8') !== mb_strtolower($letters, 'UTF-8');
    }

    /**
     * ambiguous credentials normally require all-caps input, but a dictionary
     * may intentionally render a mixed-case credential such as "LAc"
     */
    public static function matchesCredentialCase(string $token, string $rendered): bool
    {
        return self::isUpperCase($token)
            || self::letters($token) === self::letters($rendered);
    }

    /**
     * true when the token is one self-contained nickname span: it starts with
     * an opener and ends with that opener's closer ("(Bob)", "'Doc'")
     *
     * @param  array<string, string>  $delimiters  sanitized opener => closer map
     */
    public static function isSpanWrappedToken(string $token, array $delimiters): bool
    {
        foreach ($delimiters as $open => $close) {
            if (strlen($token) > strlen((string) $open) + strlen($close)
                && str_starts_with($token, (string) $open)
                && str_ends_with($token, $close)) {
                return true;
            }
        }

        return false;
    }

    /**
     * an all-caps unknown token that reads as a credential candidate ("FACS"):
     * at least two letters, not bracket/quote-wrapped. Callers still gate on
     * dictionary membership and uniform-uppercase input.
     */
    public static function isUnknownCredentialCandidate(string $token): bool
    {
        if (preg_match('/[()\[\]{}<>"\']/', $token) === 1) {
            return false;
        }

        $analysis = self::analyzeToken($token);

        if (! $analysis['upper']) {
            return false;
        }

        return self::graphemeLengthUpTo($analysis['letters'], 2) >= 2;
    }
}
