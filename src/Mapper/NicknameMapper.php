<?php

namespace Iliaal\NameParser\Mapper;

use Iliaal\NameParser\Part\AbstractPart;
use Iliaal\NameParser\Part\Nickname;
use Iliaal\NameParser\Text;

/**
 * @phpstan-import-type PartArray from AbstractMapper
 */
class NicknameMapper extends AbstractMapper
{
    private const int MAX_NESTING_DEPTH = 64;

    /**
     * Shared with structural-comma masking.
     *
     * @var array<string, string>
     */
    public const array DEFAULT_DELIMITERS = [
        '[' => ']',
        '{' => '}',
        '(' => ')',
        '<' => '>',
        '"' => '"',
        '\'' => '\'',
    ];

    /**
     * @var array<string, string>
     */
    protected array $delimiters = self::DEFAULT_DELIMITERS;

    protected string $regexp;

    /**
     * Last sanitized delimiter table of a built-in mapper and its compiled opener pattern.
     *
     * @var array{array<string, string>, string}|null
     */
    private static ?array $regexpCache = null;

    /**
     * per-map() memo: last part index whose token ends with the given symmetric
     * closer, or null when none does
     *
     * @var array<string, int|null>
     */
    private array $lastCloserIndex = [];

    private string $quoteTrimCharacters = '';

    /**
     * @param  array<string, string>  $delimiters
     */
    public function __construct(array $delimiters = [])
    {
        if ($delimiters !== []) {
            $this->delimiters = $delimiters;
        }

        // Reject delimiter keys that would make the Unicode regex invalid or match every token.
        $this->delimiters = Text::sanitizeNicknameDelimiters($this->delimiters);
        $this->quoteTrimCharacters = (($this->delimiters['"'] ?? null) === '"' ? '"' : '')
            . (($this->delimiters["'"] ?? null) === "'" ? "'" : '');

        // Subclasses can override buildRegexp(), so only the built-in mapper reuses a compiled pattern.
        if (static::class === self::class
            && self::$regexpCache !== null
            && $this->delimiters === self::$regexpCache[0]
        ) {
            $this->regexp = self::$regexpCache[1];
        } else {
            $this->regexp = $this->buildRegexp();

            if (static::class === self::class) {
                self::$regexpCache = [$this->delimiters, $this->regexp];
            }
        }
    }

    /**
     * @param  PartArray  $parts
     * @return PartArray
     */
    #[\Override]
    public function map(array $parts): array
    {
        return array_values($this->mapKeepingTokenIndexes($parts));
    }

    /**
     * Run the same nickname scan without compacting indexes after dropping tokens.
     * Callers comparing results by position must supply a list.
     *
     * @internal For SuffixMapper's shared span check.
     *
     * @param  PartArray  $parts
     * @return PartArray
     */
    public function mapKeepingTokenIndexes(array $parts): array
    {
        return $this->mapParts($parts);
    }

    /**
     * @internal For SalutationMapper's distinction between standalone and nested wrapped titles.
     *
     * @param  PartArray  $parts
     * @return array{parts: PartArray, multiToken: array<int, true>}
     */
    public function mapWithSpanCoverage(array $parts): array
    {
        $multiTokenParts = [];
        $mapped = $this->mapParts($parts, $multiTokenParts, true);

        return ['parts' => $mapped, 'multiToken' => $multiTokenParts];
    }

    /**
     * Return the bounds of each matched multi-token outer span, without treating
     * a nested opener or an adjacent span as part of its boundary.
     *
     * @internal For SuffixMapper's credential normalization.
     *
     * @param  PartArray  $parts
     * @return array{parts: PartArray, bounds: list<array{int, int}>}
     */
    public function mapWithSpanBounds(array $parts): array
    {
        $bounds = [];
        $mapped = $this->mapParts($parts, bounds: $bounds, trackBounds: true);

        return ['parts' => $mapped, 'bounds' => $bounds];
    }

    /**
     * @param  PartArray  $parts
     * @param  array<int, true>  $multiTokenParts
     * @param  list<array{int, int}>  $bounds
     * @return PartArray
     */
    private function mapParts(array $parts, array &$multiTokenParts = [], bool $trackMultiTokenParts = false, array &$bounds = [], bool $trackBounds = false): array
    {
        $parts = $this->normalizeParts($parts);

        if ($this->regexp === '') {
            return $parts;
        }

        $this->lastCloserIndex = [];

        $openingDelimiter = '';

        /** @var list<array{open: string, close: string, symmetric: bool}> $delimiterStack */
        $delimiterStack = [];

        /** @var array<string, true> $openSymmetric */
        $openSymmetric = [];

        /** @var PartArray $pending parts mapped under the current still-open delimiter */
        $pending = [];

        /** @var array<int, true> $emptyKeys keys whose cleaned nickname value was empty */
        $emptyKeys = [];

        /** @var list<int> $strayDrops lone symmetric-quote tokens to remove */
        $strayDrops = [];

        /** @var array<string, string> $standaloneNicknames */
        $standaloneNicknames = [];

        $openerBytes = $this->openerBytes();

        foreach ($parts as $k => $part) {
            if ($part instanceof AbstractPart) {
                continue;
            }

            if ($delimiterStack === [] && isset($standaloneNicknames[$part])) {
                $parts[$k] = new Nickname($standaloneNicknames[$part]);

                continue;
            }

            $originalPart = $part;
            $singleTokenSpan = false;
            $isEncapsulated = $delimiterStack !== [];

            if (! $isEncapsulated && $openerBytes !== '' && strpbrk($part, $openerBytes) === false) {
                continue;
            }

            if (preg_match($this->regexp, $part, $matches)) {
                $opener = $matches[1];
                $closer = $this->delimiters[$opener] ?? '';
                $stripped = self::stripOpener($part, $opener);
                $isSymmetric = $opener === $closer;

                // An unmatched leading quote may be an elided particle ("'t Hooft").
                $shouldOpen = ! $isSymmetric
                    || (! isset($openSymmetric[$opener])
                        && $this->symmetricCloserAppears($parts, $k, $stripped, $closer));

                if ($shouldOpen && count($delimiterStack) < self::MAX_NESTING_DEPTH) {
                    $delimiterStack[] = [
                        'open' => $opener,
                        'close' => $closer,
                        'symmetric' => $isSymmetric,
                    ];

                    if ($isSymmetric) {
                        $openSymmetric[$opener] = true;
                    }

                    if (! $isEncapsulated) {
                        $part = $stripped;
                        $openingDelimiter = $opener;
                        $pending = [];
                    }
                } elseif (! $isEncapsulated) {
                    if ($stripped === '') {
                        $strayDrops[] = $k;
                    }

                    continue;
                }
            }

            if ($delimiterStack === []) {
                continue;
            }

            $pending[$k] = $parts[$k];

            $closeCount = $this->matchingCloserCount($part, $delimiterStack);
            if ($closeCount > 0) {
                $closed = array_splice($delimiterStack, -$closeCount);

                foreach ($closed as $delimiter) {
                    if ($delimiter['symmetric']) {
                        unset($openSymmetric[$delimiter['open']]);
                    }
                }

                if ($delimiterStack === []) {
                    // Drop punctuation glued to the closer, as in "(Bob);".
                    if (! str_ends_with($part, $closed[0]['close'])) {
                        $part = rtrim($part, '.,;:');
                    }

                    $outerCloserLength = mb_strlen($closed[0]['close'], 'UTF-8');
                    $part = mb_substr($part, 0, -$outerCloserLength, 'UTF-8');
                    $singleTokenSpan = count($pending) === 1;
                    if ($trackMultiTokenParts && count($pending) > 1) {
                        foreach ($pending as $index => $_) {
                            $multiTokenParts[$index] = true;
                        }
                    }
                    if ($trackBounds && count($pending) > 1) {
                        $bounds[] = [array_key_first($pending), $k];
                    }
                    $pending = [];
                }
            }

            $value = $this->quoteTrimCharacters === '' ? $part : trim($part, $this->quoteTrimCharacters);

            // Empty nickname parts would add spaces to getNickname().
            if ($value === '') {
                $emptyKeys[$k] = true;

                continue;
            }

            if ($singleTokenSpan && count($standaloneNicknames) < 1024) {
                $standaloneNicknames[$originalPart] = $value;
            }

            $parts[$k] = new Nickname($value);
        }

        // Restore unclosed spans so "John (Bob Smith" keeps its surname.
        if ($delimiterStack !== []) {
            foreach ($pending as $k => $original) {
                $parts[$k] = $original;

                // Restored raw tokens must not also be dropped as empty nicknames.
                unset($emptyKeys[$k]);
            }

            // Remove a lone unmatched opener so "Bob Jones (" keeps surname Jones.
            $open = array_key_first($pending);
            if ($open !== null && is_string($parts[$open])) {
                $cleaned = $parts[$open];
                if (str_starts_with($cleaned, $openingDelimiter)) {
                    $cleaned = self::stripOpener($cleaned, $openingDelimiter);
                }

                $cleaned = rtrim($cleaned, ',;');
                if ($cleaned === '') {
                    unset($parts[$open]);
                } else {
                    $parts[$open] = $cleaned;
                }
            }
        }

        foreach ($strayDrops as $k) {
            unset($parts[$k]);
        }

        foreach (array_keys($emptyKeys) as $k) {
            unset($parts[$k]);
        }

        return $parts;
    }

    private static function stripOpener(string $part, string $opener): string
    {
        // Keep mbstring semantics for subclasses overriding the opener regex.
        return str_starts_with($part, $opener)
            && mb_check_encoding($opener, 'UTF-8')
            && mb_check_encoding($part, 'UTF-8')
            ? substr($part, strlen($opener))
            : mb_substr($part, mb_strlen($opener, 'UTF-8'), null, 'UTF-8');
    }

    /**
     * @param  list<array{open: string, close: string, symmetric: bool}>  $delimiterStack
     */
    private function matchingCloserCount(string $part, array $delimiterStack): int
    {
        $matches = $this->closerCountFor($part, $delimiterStack, false);
        if ($matches > 0) {
            return $matches;
        }

        // Asymmetric closers may carry punctuation; symmetric quotes must end the token.
        $trimmed = rtrim($part, '.,;:');
        if ($trimmed === $part || $trimmed === '') {
            return 0;
        }

        return $this->closerCountFor($trimmed, $delimiterStack, true);
    }

    /**
     * @param  list<array{open: string, close: string, symmetric: bool}>  $delimiterStack
     */
    private function closerCountFor(string $part, array $delimiterStack, bool $asymmetricOnly): int
    {
        $suffix = '';
        $matches = 0;
        $partLength = strlen($part);

        for ($i = count($delimiterStack) - 1; $i >= 0; $i--) {
            if ($asymmetricOnly && $delimiterStack[$i]['symmetric']) {
                break;
            }

            $closer = $delimiterStack[$i]['close'];
            if ($closer === '') {
                break;
            }

            $suffix .= $closer;
            if (strlen($suffix) > $partLength) {
                break;
            }

            if (str_ends_with($part, $suffix)) {
                $matches = count($delimiterStack) - $i;
            }
        }

        return $matches;
    }

    /**
     * Cache the last closer per quote to keep repeated unmatched openers linear.
     *
     * @param  PartArray  $parts
     */
    private function symmetricCloserAppears(array $parts, int $openKey, string $stripped, string $closer): bool
    {
        $closerLength = mb_strlen($closer, 'UTF-8');

        if ($stripped !== '' && self::endsWithCloser($stripped, $closer, $closerLength)) {
            return true;
        }

        if (! array_key_exists($closer, $this->lastCloserIndex)) {
            $last = null;
            foreach ($parts as $k => $part) {
                if (! is_string($part)
                    || ! self::endsWithCloser($part, $closer, $closerLength)) {
                    continue;
                }

                // Self-balanced quoted tokens cannot close an earlier orphan quote.
                if (mb_strlen($part, 'UTF-8') >= $closerLength * 2
                    && str_starts_with($part, $closer)) {
                    continue;
                }

                $last = $k;
            }

            $this->lastCloserIndex[$closer] = $last;
        }

        $last = $this->lastCloserIndex[$closer];

        return $last !== null && $last > $openKey;
    }

    private static function endsWithCloser(string $part, string $closer, int $closerLength): bool
    {
        // Valid UTF-8 needs only a byte suffix check; retain mbstring substitution
        // semantics for malformed strings passed directly to the mapper.
        return mb_check_encoding($part, 'UTF-8')
            ? str_ends_with($part, $closer)
            : mb_substr($part, -$closerLength, null, 'UTF-8') === $closer;
    }

    protected function buildRegexp(): string
    {
        if (empty($this->delimiters)) {
            return '';
        }

        $keys = array_keys($this->delimiters);

        // Longest opener wins, so << takes precedence over <.
        usort($keys, static fn(string $a, string $b): int => mb_strlen($b, 'UTF-8') <=> mb_strlen($a, 'UTF-8'));

        $alternation = implode('|', array_map(
            static fn(string $key): string => preg_quote($key, '/'),
            $keys
        ));

        return '/^(' . $alternation . ')/u';
    }

    private function openerBytes(): string
    {
        return implode('', array_keys($this->delimiters));
    }
}
