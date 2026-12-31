<?php

namespace Iliaal\NameParser\Mapper;

use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Language\German;
use Iliaal\NameParser\Part\AbstractPart;
use Iliaal\NameParser\Part\Ignored;
use Iliaal\NameParser\Part\Nickname;
use Iliaal\NameParser\Part\Suffix;
use Iliaal\NameParser\StructuralCommaSplitter;
use Iliaal\NameParser\Text;

/**
 * @phpstan-import-type PartArray from AbstractMapper
 */
class SuffixMapper extends AbstractMapper
{
    /**
     * @var array<string, string>
     */
    private array $connectors;

    private ?bool $uniformUpperOverride = null;

    private bool $tailScanActive = false;

    /**
     * First raw name token index in the parts under the active tail scan,
     * computed once so each single-letter candidate avoids a prefix rescan.
     */
    private ?int $tailFirstNameIndex = null;

    /**
     * Per-index nearest preceding part that is not a nickname or span-wrapped
     * token (-1 when none), built once per tail scan for the "ma" guard.
     *
     * @var list<int>|null
     */
    private ?array $tailInitialAnchors = null;

    /**
     * Suffix keys that also occur as real given names / surnames (Vietnamese
     * "Do"/"Vi", Chinese "Ma", roman numerals, short allied-health creds).
     * These get casing and position disambiguation; all other keys always strip.
     */
    public const array AMBIGUOUS_KEYS = [
        'do' => true, 'vi' => true, 'vii' => true, 'viii' => true,
        'ix' => true, 'x' => true, 'ma' => true, 'ms' => true,
        'pe' => true, 'dc' => true, 'pa' => true,
        'ii' => true, 'iii' => true, 'iv' => true, 'mba' => true,
        'ba' => true, 'bs' => true, 'lac' => true, 'np' => true,
        'od' => true, 'pt' => true, 'rd' => true, 'rn' => true,
    ];

    /**
     * The subset of AMBIGUOUS_KEYS that lean toward a real name. Confidence
     * flags these as undecidable in uniform-case input: an uppercase "DO"
     * could be the surname Do, but an uppercase "RN" is almost always a cred.
     */
    public const array NAME_LEANING_KEYS = [
        'do' => true, 'vi' => true, 'ma' => true, 'ba' => true, 'lac' => true,
    ];

    /**
     * AMBIGUOUS_KEYS that also occur as real US surnames per Census data (Ii,
     * Iv, Mba and the related roman numerals). Unlike NAME_LEANING_KEYS these
     * read as credentials under mixed casing, but uniform-case input could
     * equally mean a surname, so Confidence flags an all-caps occurrence.
     * Credentials that are not real names (Rn, Pt, Od...) stay unflagged to
     * keep review volume down on all-caps datasets.
     */
    public const array SURNAME_COLLIDING_KEYS = [
        'ii' => true, 'iii' => true, 'iv' => true, 'mba' => true,
    ];

    /**
     * The first byte of each separator splitJoin() accepts: slash, hyphen, en dash.
     */
    private const string JOIN_BYTES = "/-\xE2";

    /**
     * Larger suffix dictionaries, or ones with longer strings, are not cached.
     */
    private const int MAX_CACHED_SUFFIXES = 4096;

    private const int MAX_CACHED_SUFFIX_BYTES = 64;

    /**
     * A copy of the last configured suffix dictionary joinSpacedCredentials() saw,
     * and its two-word credentials: first word, second word, and a pattern for the pair.
     *
     * @var array{array<int|string, string>, array<string, array<string, string>>}|null
     */
    private static ?array $spacedCredentials = null;

    /**
     * @var array<string, string>
     */
    private array $spanDelimiters;

    private string $spanDelimiterBytes;

    /**
     * @param  array<int|string, string>  $suffixes
     * @param  array<string, string>  $nicknameDelimiters  lets the suffix scan
     *   leave closers and interior dictionary hits in multi-token nicknames
     *   for NicknameMapper instead of consuming them as credentials
     * @param  array<string, string>  $connectors  honorific connectors a scan
     *   must leave in place; empty keeps the English defaults
     */
    public function __construct(
        protected array $suffixes,
        protected bool $matchSinglePart = false,
        protected int $reservedParts = 2,
        array $nicknameDelimiters = [],
        array $connectors = [],
    ) {
        $this->connectors = $connectors === [] ? SalutationMapper::DEFAULT_CONNECTORS : $connectors;
        $this->spanDelimiters = Text::sanitizeNicknameDelimiters($nicknameDelimiters);
        $this->spanDelimiterBytes = implode('', array_merge(
            array_keys($this->spanDelimiters),
            array_values($this->spanDelimiters),
        ));
    }

    public function matchesSinglePart(): bool
    {
        return $this->matchSinglePart;
    }

    public function getReservedParts(): int
    {
        return $this->reservedParts;
    }

    /**
     * @internal Comma-pipeline whole-input casing signal. Always reset after
     * the parse; the mapper is memoized. Not part of the stable public API.
     */
    public function setUniformUpperOverride(?bool $override): void
    {
        $this->uniformUpperOverride = $override;
    }

    /**
     * @param  PartArray  $parts
     * @return PartArray
     */
    #[\Override]
    public function map(array $parts): array
    {
        $parts = $this->normalizeParts($parts);

        if ($this->isMatchingSinglePart($parts)) {
            $first = $parts[0];
            if (is_string($first)) {
                $parts[0] = new Suffix($first, self::renderCredential($first, $this->suffixes));
            }

            return $parts;
        }

        // Uniform-uppercase input has no casing signal; compute it only for candidates.
        $uniformUpper = null;

        // Map leading credentials before initials can split them in "Smith, MD John".
        $leadingSuffixIndexes = $this->reservedParts === 0
            ? $this->mapLeadingSuffixRun($parts)
            : [];
        /** @var array<int, true> $leadingCandidateIndexes */
        $leadingCandidateIndexes = [];
        if ($leadingSuffixIndexes !== []) {
            $uniformUpper = $this->isUniformUpperContext($parts, $this->uniformUpperOverride);

            if (! $uniformUpper) {
                // Skipped nicknames make the last mapped index differ from the run length.
                $leadingCandidateIndexes = $this->mapLeadingUnknownCredentialRun(
                    $parts,
                    $leadingSuffixIndexes[count($leadingSuffixIndexes) - 1] + 1,
                );
            }
        }
        /** @var array<int, true> $leadingSet */
        $leadingSet = array_fill_keys($leadingSuffixIndexes, true);

        /** @var list<int> $suffixIndexes */
        $suffixIndexes = [];
        /** @var array<int, true> $noiseIndexes */
        $noiseIndexes = [];
        /** @var array<int, true> $candidateIndexes */
        $candidateIndexes = [];
        $mappedSuffix = false;
        $crossedBridge = false;
        /** @var list<int> $crossedIndexes */
        $crossedIndexes = [];
        $spanOpenerPrefix = null;
        $nicknameParts = null;
        $this->tailScanActive = true;
        $this->tailFirstNameIndex = null;
        $this->tailInitialAnchors = null;
        try {
            for ($k = count($parts) - 1; $k >= 0; $k--) {
                if (isset($leadingSet[$k])) {
                    continue;
                }

                $part = $parts[$k];

                // Nicknames and ignored connectors do not end a credential run.
                if ($part instanceof Nickname || $part instanceof Ignored) {
                    continue;
                }

                if (! is_string($part)) {
                    break;
                }

                if (! $this->isSuffix($part)) {
                    if (! $this->canSkipInterruptedTailAtIndex($k)) {
                        break;
                    }

                    if ($this->isTailNoise($part)) {
                        // Ahead of a name, "&" may join two titles; SalutationMapper needs it.
                        if ($crossedBridge && isset($this->connectors[$this->getKey($part)])) {
                            continue;
                        }

                        $spanOpenerPrefix ??= $this->buildSpanOpenerPrefix($parts);
                        if ($this->isSpanTailToken($parts, $k, $spanOpenerPrefix)
                            || $this->isMappedNickname($parts, $k, $spanOpenerPrefix, $nicknameParts)) {
                            break;
                        }

                        $noiseIndexes[$k] = true;

                        continue;
                    }

                    $uniformUpper ??= $this->isUniformUpperContext($parts, $this->uniformUpperOverride);

                    // Crossing a name ends the candidate run: JM in "John Paul JM Smith MD" is initials.
                    if (! $crossedBridge && ! $uniformUpper && $this->isUnknownCredentialCandidate($part)) {
                        $candidateIndexes[$k] = true;

                        continue;
                    }

                    if (! $mappedSuffix) {
                        break;
                    }

                    $crossedBridge = true;
                    $crossedIndexes[] = $k;

                    continue;
                }

                // Preserve nickname closers such as "(Bob Jr)"; an unpaired "MD)" can still be a suffix.
                $spanOpenerPrefix ??= $this->buildSpanOpenerPrefix($parts);
                if ($this->isSpanTailToken($parts, $k, $spanOpenerPrefix)) {
                    break;
                }

                // A scan can also cross a plain name token and reach a dictionary hit
                // inside a nickname. Only shield it if the actual nickname scan agrees.
                if ($this->isMappedNickname($parts, $k, $spanOpenerPrefix, $nicknameParts)) {
                    break;
                }

                // Past a name, a lone I, V or X is a middle initial: "Mary Ann V. Smith MD".
                if ($crossedIndexes !== [] && $this->isLoneLetterKey($this->getKey($part))) {
                    if ($this->holdsNameToken($parts, $crossedIndexes, $nicknameParts)) {
                        break;
                    }

                    $crossedIndexes = [];
                }

                if (! $this->canMapAtIndex($parts, $part, $k)) {
                    break;
                }

                $suffixIndexes[] = $k;
                $mappedSuffix = true;
            }
        } finally {
            $this->tailScanActive = false;
            $this->tailFirstNameIndex = null;
            $this->tailInitialAnchors = null;
        }

        if ($suffixIndexes === []) {
            $candidateIndexes = [];
        }
        $candidateIndexes += $leadingCandidateIndexes;

        $suffixIndexes = array_merge($leadingSuffixIndexes, $suffixIndexes);

        // Unknown candidates require a dictionary anchor.
        if ($suffixIndexes === []) {
            return $parts;
        }

        // Preserve all-caps given names before the first anchor: "Smith, JOHN MD".
        if ($this->reservedParts === 0 && $candidateIndexes !== []) {
            /** @var array<int, true> $creditSet */
            $creditSet = array_fill_keys($suffixIndexes, true) + $candidateIndexes + $noiseIndexes;
            $hasSurvivor = false;
            foreach ($parts as $i => $survivor) {
                if (is_string($survivor) && ! isset($creditSet[$i])) {
                    $hasSurvivor = true;

                    break;
                }
            }

            if (! $hasSurvivor) {
                $minDictionaryIndex = min($suffixIndexes);
                foreach (array_keys($candidateIndexes) as $i) {
                    if ($i < $minDictionaryIndex) {
                        unset($candidateIndexes[$i]);
                    }
                }
            }
        }

        return $this->rewriteCredentialTail($parts, $suffixIndexes, $noiseIndexes, $candidateIndexes);
    }

    /**
     * @param  PartArray  $parts
     * @param  list<int>  $suffixIndexes
     * @param  array<int, true>  $noiseIndexes
     * @param  array<int, true>  $candidateIndexes
     * @return PartArray
     */
    private function rewriteCredentialTail(array $parts, array $suffixIndexes, array $noiseIndexes, array $candidateIndexes): array
    {
        /** @var array<int, true> $suffixIndexSet */
        $suffixIndexSet = array_fill_keys($suffixIndexes, true);

        $creditIndexes = array_keys($suffixIndexSet + $candidateIndexes);
        sort($creditIndexes);
        /** @var array<int, true> $creditSet */
        $creditSet = array_fill_keys($creditIndexes, true);

        $rewritten = [];

        foreach ($parts as $i => $part) {
            if (isset($creditSet[$i]) || isset($noiseIndexes[$i])) {
                continue;
            }

            $rewritten[] = $part;
        }

        foreach ($creditIndexes as $index) {
            $part = $parts[$index];

            if (! is_string($part)) {
                continue;
            }

            $rewritten[] = isset($suffixIndexSet[$index])
                ? new Suffix($part, self::renderCredential($part, $this->suffixes))
                : new Suffix($part);
        }

        return $rewritten;
    }

    /**
     * @param  PartArray  $parts
     */
    protected function isMatchingSinglePart(array $parts): bool
    {
        if (! $this->matchSinglePart) {
            return false;
        }

        if (count($parts) !== 1 || ! is_string($parts[0])) {
            return false;
        }

        return $this->isSuffix($parts[0]);
    }

    protected function isSuffix(AbstractPart|string $part): bool
    {
        if ($part instanceof AbstractPart) {
            return false;
        }

        if (! array_key_exists($this->getKey($part), $this->suffixes)) {
            return self::isJoinedCredential($part, $this->suffixes);
        }

        if ($this->isAmbiguous($part)) {
            // ALL-CAPS or an exact dictionary rendering (LAc) identifies a credential.
            return $this->matchesCredentialCase($part);
        }

        return true;
    }

    /**
     * Rewrites "Ph. D." to "Ph.D.", so a two-word abbreviation written with a
     * space is one token, as it is without one. Only dictionary credentials whose
     * rendered form shows two words, at least one of them longer than a letter,
     * qualify: PhD, RPh and LAc, but not MD, since "M. D." may be initials. A
     * word needs its period unless it is all consonants: "Ph" is no name, but the
     * "Ed" of a configured EdD is. The first word of the text is never rewritten,
     * and only credentials may follow the pair in its comma segment: in
     * "John PH D Smith" the letters are initials. Name-led multi-word nicknames in the space-form parser
     * retain their literal words. Structural comma-tail readings are unchanged.
     *
     * @internal Shared by Parser and Confidence.
     *
     * @param  array<int|string, string>  $suffixes
     */
    public static function joinSpacedCredentials(string $text, array $suffixes): string
    {
        return self::joinSpacedCredentialsWithDelimiters($text, $suffixes, NicknameMapper::DEFAULT_DELIMITERS);
    }

    /**
     * Same credential normalization using the caller's nickname delimiters.
     * The optional surname split returns the first given-name word index.
     * Its preview returns the given segment after its first suffix scan.
     *
     * @internal Shared by Parser and Confidence.
     *
     * @param  array<int|string, string>  $suffixes
     * @param  array<string, string>  $nicknameDelimiters
     * @param  (callable(list<string>): ?int)|null  $surnameSplit
     * @param  (callable(list<string>, int): PartArray)|null  $surnameGivenParts
     */
    public static function joinSpacedCredentialsWithDelimiters(
        string $text,
        array $suffixes,
        array $nicknameDelimiters,
        ?callable $surnameSplit = null,
        ?callable $surnameGivenParts = null,
    ): string {
        // Skip names in which no word but the first could start one.
        if (preg_match('/[ ,](?:[^ ,]*\.|[^ ,aeiouy]+) /i', $text) !== 1) {
            return $text;
        }

        $pairs = self::spacedCredentials($suffixes);
        if ($pairs === []) {
            return $text;
        }

        $tokens = explode(' ', $text);
        $endsSegment = true;
        $protectedSpaces = null;
        $spaceAfter = strlen($text) - strlen($tokens[count($tokens) - 1]) - 1;

        // Work backwards: in "R. Ph. D." the "Ph." belongs to the credential after it.
        for ($i = count($tokens) - 2; $i >= 0; $i--) {
            // Keep the original byte offset even after joining words to the right.
            $space = $spaceAfter;
            $spaceAfter -= strlen($tokens[$i]) + 1;
            $comma = strrpos($tokens[$i], ',');
            if ($i === 0 && $comma === false) {
                break;
            }

            // Whether only credentials follow the next word in its segment.
            $next = $tokens[$i + 1];
            $endsSegment = $endsSegment || str_contains($next, ',');
            if (! $endsSegment) {
                continue;
            }

            // Punctuation after the credential stays where it is.
            $first = $comma === false ? $tokens[$i] : substr($tokens[$i], $comma + 1);
            $second = substr($next, 0, strcspn($next, ',;:'));
            $pattern = $pairs[Text::key($first)][Text::key($second)] ?? null;
            if ($pattern !== null
                && preg_match($pattern, $first . ' ' . $second) === 1
                && self::isCredential($first . $second, $suffixes)) {
                $protectedSpaces ??= self::nicknameJoinBoundaries($text, $nicknameDelimiters, $suffixes, $pairs, $surnameSplit, $surnameGivenParts);
                if (! isset($protectedSpaces[$space])) {
                    $tokens[$i] .= $next;
                    unset($tokens[$i + 1]);

                    continue;
                }
            }

            $endsSegment = self::isCredential(substr($next, 0, strcspn($next, ',')), $suffixes);
        }

        return implode(' ', $tokens);
    }

    /**
     * Find original space offsets between words of matched multi-word nicknames.
     * Inspect only when a credential pair would otherwise be joined. Use
     * the parser's structural comma mask and nickname scanner so orphan
     * openers and custom delimiters have their normal meaning.
     *
     * @param  array<string, string>  $nicknameDelimiters
     * @param  array<int|string, string>  $suffixes
     * @param  array<string, array<string, string>>  $pairs
     * @param  (callable(list<string>): ?int)|null  $surnameSplit
     * @param  (callable(list<string>, int): PartArray)|null  $surnameGivenParts
     * @return array<int, true>
     */
    private static function nicknameJoinBoundaries(
        string $text,
        array $nicknameDelimiters,
        array $suffixes,
        array $pairs,
        ?callable $surnameSplit,
        ?callable $surnameGivenParts,
    ): array {
        $delimiters = Text::sanitizeNicknameDelimiters($nicknameDelimiters);
        if ($delimiters === [] || strpbrk($text, implode('', array_keys($delimiters))) === false
            || ! mb_check_encoding($text, 'UTF-8')) {
            return [];
        }

        // In a structural comma tail the same wrapped words can be an
        // intentional credential run rather than a nickname. Leave those
        // readings to the existing comma parser, including casing rules.
        if (str_contains(StructuralCommaSplitter::mask($text, $delimiters), ',')) {
            return [];
        }

        $trimmed = ltrim($text);
        $position = strlen($text) - strlen($trimmed);
        $words = [];
        $starts = [];
        foreach (explode(' ', rtrim($trimmed)) as $word) {
            if ($word !== '') {
                $starts[] = $position;
                $words[] = $word;
            }
            $position += strlen($word) + 1;
        }

        $mapper = new NicknameMapper($delimiters);
        $mapped = $mapper->mapWithSpanBounds($words);
        if ($mapped['bounds'] === []) {
            return [];
        }

        // The space-form parser maps a suffix tail before nicknames. A custom
        // closer may itself be consumed as a credential. Require a complete
        // span to survive that step before preventing a credential join.
        $afterSuffix = (new self($suffixes, false, 2, $delimiters))->map($words);
        $bounds = self::survivingNameLedBounds($mapper, $words, $mapped, $afterSuffix, $suffixes, $pairs);
        $outerBounds = $mapped['bounds'];
        unset($mapped, $afterSuffix);

        $split = $surnameSplit === null ? null : $surnameSplit($words);
        if ($split !== null) {
            foreach ($outerBounds as [$first, $last]) {
                if ($first >= $split || $split > $last) {
                    continue;
                }
                // The split destroys this outer span. No join within it is
                // protected unless an inner wrapper survives independently.
                $wasProtected = false;
                foreach ($bounds as $index => $bound) {
                    if ($bound[0] === $first) {
                        unset($bounds[$index]);
                        $wasProtected = true;
                        break;
                    }
                }
                if ($wasProtected && $surnameSplit !== null && $surnameGivenParts !== null) {
                    $givenWords = array_slice($words, $split);
                    $givenMapped = $mapper->mapWithSpanBounds($givenWords);
                    if ($givenMapped['bounds'] === []) {
                        break;
                    }
                    $givenAfterSuffix = $surnameGivenParts($words, $split);

                    // The split can expose structural commas that are then
                    // removed. Match against the same separator-free tokens.
                    $givenMaskedWords = explode(' ', StructuralCommaSplitter::mask(implode(' ', $givenWords), $delimiters));
                    $givenBounds = self::survivingNameLedBounds(
                        $mapper,
                        $givenMaskedWords,
                        $givenMapped,
                        $givenAfterSuffix,
                        $suffixes,
                        $pairs,
                        true,
                    );
                    if ($givenBounds === []) {
                        break;
                    }
                    $givenCounts = self::nicknameSpanCounts($givenMaskedWords, $givenMapped['bounds'], true, true);
                    unset($givenMapped, $givenAfterSuffix);

                    // Preserve #111's credential classifications: the same
                    // complete nickname must survive with the old joins too.
                    // Omitting the preview gives precisely that old policy.
                    $joined = self::joinSpacedCredentialsWithDelimiters($text, $suffixes, $delimiters, $surnameSplit);
                    $joinedWords = array_values(array_filter(explode(' ', trim($joined)), static fn(string $word): bool => $word !== ''));
                    $joinedSplit = $surnameSplit($joinedWords);
                    if ($joinedSplit === null) {
                        break;
                    }
                    $joinedAfterSuffix = $surnameGivenParts($joinedWords, $joinedSplit);
                    $joinedMapped = $mapper->mapWithSpanBounds($joinedAfterSuffix);
                    $joinedCounts = self::nicknameSpanCounts($joinedAfterSuffix, $joinedMapped['bounds'], compact: true);
                    foreach ($givenBounds as [$innerFirst, $innerLast]) {
                        if ($split + $innerLast > $last) {
                            break;
                        }
                        $innerSpan = str_replace(' ', '', self::nicknameSpanText($givenMaskedWords, $innerFirst, $innerLast, true));
                        if (($joinedCounts[$innerSpan] ?? 0) === $givenCounts[$innerSpan]) {
                            $bounds[] = [$split + $innerFirst, $split + $innerLast];
                        }
                    }
                }

                break; // Non-overlapping outer spans cross at most one split.
            }
        }

        $protected = [];
        foreach ($bounds as [$first, $last]) {
            for ($index = $first; $index < $last; $index++) {
                $protected[$starts[$index] + strlen($words[$index])] = true;
            }
        }

        return $protected;
    }

    /**
     * @param  list<string>  $words
     * @param  array{parts: PartArray, bounds: list<array{int, int}>}  $mapped
     * @param  PartArray  $afterSuffix
     * @param  array<int|string, string>  $suffixes
     * @param  array<string, array<string, string>>  $pairs
     * @return list<array{int, int}>
     */
    private static function survivingNameLedBounds(
        NicknameMapper $mapper,
        array $words,
        array $mapped,
        array $afterSuffix,
        array $suffixes,
        array $pairs,
        bool $masked = false,
    ): array {
        $surviving = $mapper->mapWithSpanBounds($afterSuffix);
        $originalCounts = self::nicknameSpanCounts($words, $mapped['bounds'], $masked);
        $survivingCounts = self::nicknameSpanCounts($afterSuffix, $surviving['bounds']);
        $bounds = [];
        foreach ($mapped['bounds'] as [$first, $last]) {
            $span = self::nicknameSpanText($words, $first, $last, $masked);
            if (($survivingCounts[$span] ?? 0) !== $originalCounts[$span]) {
                continue;
            }
            // A credential-led span retains its joins; nested openers do not
            // override the first-word decision of a still-intact span.
            $part = $mapped['parts'][$first] ?? null;
            $raw = $part instanceof Nickname ? $part->getValue() : '';
            $key = Text::key($raw);
            if ($key !== '' && self::renderCredential($raw, $suffixes) === null && ! isset($pairs[$key])) {
                $bounds[] = [$first, $last];
            }
        }

        return $bounds;
    }

    /**
     * @param  PartArray  $parts
     * @param  list<array{int, int}>  $bounds
     * @return array<string, int>
     */
    private static function nicknameSpanCounts(array $parts, array $bounds, bool $masked = false, bool $compact = false): array
    {
        $counts = [];
        foreach ($bounds as [$first, $last]) {
            $span = self::nicknameSpanText($parts, $first, $last, $masked);
            if ($compact) {
                $span = str_replace(' ', '', $span);
            }
            $counts[$span] = ($counts[$span] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * @param  PartArray  $parts
     */
    private static function nicknameSpanText(array $parts, int $first, int $last, bool $masked): string
    {
        $span = implode(' ', array_filter(array_slice($parts, $first, $last - $first + 1), is_string(...)));

        if ($masked) {
            $span = str_replace(StructuralCommaSplitter::COMMA_PLACEHOLDER, ',', trim(preg_replace('/[ ,]+/', ' ', $span) ?? $span));
        }

        return $span;
    }

    /**
     * Whether the dictionary reads the word as a credential in any position;
     * an ambiguous one such as "Do" needs its credential casing.
     *
     * @param  array<int|string, string>  $suffixes
     */
    private static function isCredential(string $word, array $suffixes): bool
    {
        $key = Text::key($word);
        if (! array_key_exists($key, $suffixes)) {
            return self::isJoinedCredential($word, $suffixes);
        }

        return ! isset(self::AMBIGUOUS_KEYS[$key]) || Text::matchesCredentialCase($word, $suffixes[$key]);
    }

    /**
     * @param  array<int|string, string>  $suffixes
     * @return array<string, array<string, string>>
     */
    private static function spacedCredentials(array $suffixes): array
    {
        static $english = null;
        if ($suffixes === English::SUFFIXES) {
            return $english ??= self::buildSpacedCredentials(English::SUFFIXES);
        }

        if (self::$spacedCredentials !== null && self::$spacedCredentials[0] === $suffixes) {
            return self::$spacedCredentials[1];
        }

        $pairs = self::buildSpacedCredentials($suffixes);
        if (count($suffixes) > self::MAX_CACHED_SUFFIXES) {
            return $pairs;
        }

        // Copy by value so a reference inside the caller's table cannot change the cached one.
        $copy = [];
        foreach ($suffixes as $key => $rendered) {
            if (strlen((string) $key) > self::MAX_CACHED_SUFFIX_BYTES || strlen($rendered) > self::MAX_CACHED_SUFFIX_BYTES) {
                return $pairs;
            }

            $copy[$key] = $rendered;
        }

        self::$spacedCredentials = [$copy, $pairs];

        return $pairs;
    }

    /**
     * @param  array<int|string, string>  $suffixes
     * @return array<string, array<string, string>>
     */
    private static function buildSpacedCredentials(array $suffixes): array
    {
        $pairs = [];
        foreach ($suffixes as $key => $rendered) {
            if (mb_strlen($rendered, 'UTF-8') < 3
                || Text::key($rendered) !== (string) $key
                || preg_match('/\A(\p{Lu}\p{Ll}*)(\p{Lu}\p{Ll}*)\z/u', $rendered, $words) !== 1) {
                continue;
            }

            $pattern = [];
            foreach ([$words[1], $words[2]] as $word) {
                $optional = preg_match('/\A[b-df-hj-np-tv-xz]+\z/i', $word) === 1;
                $pattern[] = $word . ($optional ? '\.?' : '\.');
            }

            $pairs[Text::key($words[1])][Text::key($words[2])] = '/\A' . implode(' ', $pattern) . '\z/iu';
        }

        return $pairs;
    }

    /**
     * The dictionary form of a credential, or of dictionary credentials joined
     * by slashes, hyphens or en dashes ("MD/PhD", "MD-PhD"); null for any other
     * token. A joined token needs an all-caps or exact form of each ambiguous
     * credential and no single-character key. A slash join also needs one
     * credential outside NAME_LEANING_KEYS: "DO/MA" may be two surnames. Names
     * are hyphenated too, so any other join needs one that is not in
     * AMBIGUOUS_KEYS, Junior or Senior.
     * A separator within a dictionary key (OTR/L, PA-C) can also be part of a
     * joined credential.
     *
     * @internal Shared with CommaCredentialTail.
     *
     * @param  array<int|string, string>  $suffixes
     */
    public static function renderCredential(string $token, array $suffixes): ?string
    {
        $key = Text::key($token);
        if (array_key_exists($key, $suffixes)) {
            return $suffixes[$key];
        }

        $rendered = [];
        $nameLeaning = true;
        $credentials = explode('/', $token);

        foreach ($credentials as $credential) {
            $key = Text::key($credential);
            $value = self::joinedCredentialValue($credential, $key, $suffixes);
            if ($value === null) {
                return self::renderMixedJoin($token, $suffixes);
            }

            $rendered[] = $value;
            $nameLeaning = $nameLeaning && isset(self::NAME_LEANING_KEYS[$key]);
        }

        return $nameLeaning ? null : implode('/', $rendered);
    }

    /**
     * @param  array<int|string, string>  $suffixes
     */
    private static function joinedCredentialValue(string $credential, string $key, array $suffixes): ?string
    {
        if (mb_strlen($key, 'UTF-8') < 2
            || ! array_key_exists($key, $suffixes)
            || (isset(self::AMBIGUOUS_KEYS[$key]) && ! Text::matchesCredentialCase($credential, $suffixes[$key]))) {
            return null;
        }

        return $suffixes[$key];
    }

    /**
     * The slash split failed. Try complete joins at every separator, including
     * joins that contain a dictionary key with an internal separator, rather
     * than treating its fragments as separate credentials. Work backwards so
     * overlapping custom keys do not require exponential backtracking; prefer
     * an ordinary component when it can finish the join, otherwise the longest
     * usable compound key.
     *
     * @param  array<int|string, string>  $suffixes
     */
    private static function renderMixedJoin(string $token, array $suffixes): ?string
    {
        // Credentials sit at even offsets and the separators between them at odd ones.
        $pieces = self::splitJoin($token);
        $count = intdiv(count($pieces) + 1, 2);

        // Build the compound-key index only if a route cannot continue
        // with an ordinary component.
        $spans = null;

        // A route stores one dictionary key, and its length in pieces, whose
        // remaining suffix can be rendered. The terminal sentinel is present
        // but never rendered.
        $routes = [$count => ['', 0]];
        for ($i = $count - 1; $i >= 0; --$i) {
            $credential = $pieces[2 * $i];
            $key = Text::key($credential);
            if (isset($routes[$i + 1]) && self::joinedCredentialValue($credential, $key, $suffixes) !== null) {
                $routes[$i] = [$key, 1];

                continue;
            }

            // A compound key spanning two parts would have matched the whole token.
            $spans ??= $count > 2 ? self::compoundCredentialSpans($suffixes) : [];
            foreach ($spans[$key] ?? [] as $length) {
                if (! isset($routes[$i + $length])) {
                    continue;
                }
                $compound = implode('', array_slice($pieces, 2 * $i, 2 * $length - 1));
                $compoundKey = Text::key($compound);
                if (self::joinedCredentialValue($compound, $compoundKey, $suffixes) !== null) {
                    $routes[$i] = [$compoundKey, $length];

                    break;
                }
            }
        }

        if (! isset($routes[0])) {
            return null;
        }

        $rendered = '';
        $anchored = false;
        for ($i = 0; $i < $count; $i += $length) {
            [$key, $length] = $routes[$i];
            $rendered .= $suffixes[$key] . ($pieces[2 * ($i + $length) - 1] ?? '');
            $anchored = $anchored
                || (! isset(self::AMBIGUOUS_KEYS[$key]) && $key !== 'junior' && $key !== 'senior');
        }

        return $anchored ? $rendered : null;
    }

    /**
     * @param  array<int|string, string>  $suffixes
     * @return array<string, non-empty-array<int, int>>
     */
    private static function compoundCredentialSpans(array $suffixes): array
    {
        // Reuse only indexes for the exact built-in dictionary contents.
        // Differing custom tables always derive fresh spans.
        static $english = null;
        static $german = null;

        if ($suffixes === English::SUFFIXES) {
            return $english ??= self::buildCompoundCredentialSpans(English::SUFFIXES);
        }
        if ($suffixes === German::SUFFIXES) {
            return $german ??= self::buildCompoundCredentialSpans(German::SUFFIXES);
        }

        return self::buildCompoundCredentialSpans($suffixes);
    }

    /**
     * @param  array<int|string, string>  $suffixes
     * @return array<string, non-empty-array<int, int>>
     */
    private static function buildCompoundCredentialSpans(array $suffixes): array
    {
        $spans = [];
        foreach ($suffixes as $key => $rendered) {
            if (! is_string($key) || strpbrk($key, self::JOIN_BYTES) === false) {
                continue;
            }

            $keyPieces = self::splitJoin($key);
            $length = intdiv(count($keyPieces) + 1, 2);
            $spans[Text::key($keyPieces[0])][$length] = $length;
        }
        foreach ($spans as &$lengths) {
            rsort($lengths);
        }
        unset($lengths);

        return $spans;
    }

    /**
     * @return non-empty-list<string>
     */
    private static function splitJoin(string $token): array
    {
        // Bytewise, so malformed UTF-8 from a direct mapper call cannot fail the split.
        return preg_split('~(/|-|\xE2\x80\x93)~', $token, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$token];
    }

    /**
     * true when a token that is not itself a dictionary key joins dictionary
     * credentials; see renderCredential().
     *
     * @internal Shared with CommaCredentialTail.
     *
     * @param  array<int|string, string>  $suffixes
     */
    public static function isJoinedCredential(string $token, array $suffixes): bool
    {
        $length = strcspn($token, self::JOIN_BYTES);
        if (! isset($token[$length])) {
            return false;
        }

        // A two-part join starts with a dictionary credential; this rejects names such as Smith-Jones early.
        if (strpbrk(substr($token, $length + 1), self::JOIN_BYTES) === false
            && ! array_key_exists(Text::key(substr($token, 0, $length)), $suffixes)) {
            return false;
        }

        return self::renderCredential($token, $suffixes) !== null;
    }

    protected function isAmbiguous(string $part): bool
    {
        return isset(self::AMBIGUOUS_KEYS[$this->getKey($part)]);
    }

    /**
     * @param  PartArray  $parts
     */
    protected function canMapAtIndex(array $parts, string $part, int $index): bool
    {
        if ($this->getKey($part) === 'ma' && $this->isPrecededBySingleInitial($parts, $index)) {
            return false;
        }

        // After a given name, I/V/X denote middle initials. Credential-only
        // segments and numeric ordinals retain the suffix reading.
        $key = $this->getKey($part);
        if ($this->reservedParts === 0
            && $this->isLoneLetterKey($key)
            && $this->hasPrecedingNameToken($parts, $index)) {
            return false;
        }

        if ($index > $this->reservedParts - 1) {
            return true;
        }

        if ($this->reservedParts !== 2 || $index !== 1) {
            return false;
        }

        $key = $this->getKey($part);

        // A lone roman letter after a firstname more likely denotes a surname or initial.
        if (mb_strlen($key, 'UTF-8') < 2) {
            return false;
        }

        return ! in_array($key, ['junior', 'senior'], true);
    }

    private function isLoneLetterKey(string $key): bool
    {
        return mb_strlen($key, 'UTF-8') < 2 && preg_match('/\p{L}/u', $key) === 1;
    }

    private function canSkipInterruptedTailAtIndex(int $index): bool
    {
        return $index > $this->reservedParts - 1;
    }

    /**
     * leading run of dictionary suffixes at the head of a comma given segment
     * ("MD John"), returned as the indexes to map. Only applies when a
     * non-suffix name token remains after the run, so a segment that is nothing
     * but credentials falls through to the normal tail logic instead.
     *
     * @param  PartArray  $parts
     * @return list<int>
     */
    private function mapLeadingSuffixRun(array $parts): array
    {
        /** @var list<int> $run */
        $run = [];
        /** @var list<int> $letters */
        $letters = [];
        $count = count($parts);
        $k = 0;

        for (; $k < $count; $k++) {
            $part = $parts[$k];

            if ($part instanceof Nickname) {
                continue;
            }

            if (! is_string($part) || ! $this->isSuffix($part)) {
                break;
            }

            // Junior/Senior at the head of a given segment are names.
            $key = $this->getKey($part);
            if ($key === 'junior' || $key === 'senior') {
                break;
            }

            if ($this->isLoneLetterKey($key)) {
                $letters[] = $k;

                continue;
            }

            $run[] = $k;
        }

        if ($run === [] && $letters === []) {
            return [];
        }

        $hasWord = false;
        $uniformUpper = null;
        /** @var list<int> $names */
        $names = [];
        for (; $k < $count; $k++) {
            $part = $parts[$k];

            if (is_string($part) && ! $this->isSuffix($part)) {
                if ($letters === []) {
                    return $run;
                }

                $hasWord = true;
                if (! $this->isTailNoise($part)) {
                    // A word that may itself be a credential, like "JOHN" in mixed input, proves no name.
                    $uniformUpper ??= $this->isUniformUpperContext($parts, $this->uniformUpperOverride);
                    if ($uniformUpper || ! $this->isUnknownCredentialCandidate($part)) {
                        $names[] = $k;
                    }
                }
            }
        }

        if (! $hasWord) {
            return [];
        }

        // Ahead of a name, a lone I, V or X is an initial ("Smith, V. John"), not a credential.
        $nicknameParts = null;
        if ($this->holdsNameToken($parts, $names, $nicknameParts)) {
            return $run;
        }

        $run = array_merge($run, $letters);
        sort($run);

        return $run;
    }

    /**
     * Only candidates adjacent to the leading credential run can join it.
     *
     * @param  PartArray  $parts
     * @return array<int, true>
     */
    private function mapLeadingUnknownCredentialRun(array $parts, int $start): array
    {
        /** @var array<int, true> $run */
        $run = [];

        for ($index = $start; $index < count($parts); $index++) {
            $part = $parts[$index];
            if ($part instanceof Nickname) {
                continue;
            }

            if (! is_string($part) || ! $this->isUnknownCredentialCandidate($part)) {
                break;
            }

            $run[$index] = true;
        }

        return $run;
    }

    /**
     * Record earlier unmatched openers per delimiter and position for O(1) tail checks.
     * Each pair whose opener opens a span gets one byte per part ("\1" while a span is open);
     * pairs that never open are omitted. Return an empty table when no token can open a span.
     *
     * @param  PartArray  $parts
     * @return array<int, string>
     */
    private function buildSpanOpenerPrefix(array $parts): array
    {
        if ($this->spanDelimiterBytes === '') {
            return [];
        }

        /** @var array<int, string> $candidates */
        $candidates = [];

        foreach ($parts as $index => $part) {
            if (is_string($part) && strpbrk($part, $this->spanDelimiterBytes) !== false) {
                $candidates[$index] = $part;
            }
        }

        if ($candidates === []) {
            return [];
        }

        $count = count($parts);
        $prefix = [];
        $pair = -1;

        foreach ($this->spanDelimiters as $open => $close) {
            $pair++;
            $open = (string) $open;
            $symmetric = $open === $close;
            $seen = false;
            $opened = false;
            $depth = 0;
            $column = '';
            $filled = 0;

            foreach ($candidates as $index => $part) {
                // A token without this pair's opener or closer leaves the span state unchanged.
                if (! str_contains($part, $open) && ($symmetric || ! str_contains($part, $close))) {
                    continue;
                }

                $column .= str_repeat($seen ? "\1" : "\0", $index + 1 - $filled);
                $filled = $index + 1;

                if ($symmetric) {
                    $delta = self::symmetricBoundaryDelta($part, $open);
                    if ($seen && self::isStandaloneSymmetricDelimiter($part, $open)) {
                        $delta = -1;
                    }
                    if ($delta === 0
                        && self::isStandaloneSymmetricDelimiter($part, $open)
                        && self::hasLaterSymmetricCloser($parts, $index, $open)) {
                        $delta = 1;
                    }
                    if ($delta > 0) {
                        $seen = true;
                    } elseif ($delta < 0) {
                        $seen = false;
                    }
                } else {
                    $depth = max(0, $depth + substr_count($part, $open) - substr_count($part, $close));
                    $seen = $depth > 0;
                }

                $opened = $opened || $seen;
            }

            if (! $opened) {
                continue;
            }

            $prefix[$pair] = $column . str_repeat($seen ? "\1" : "\0", $count - $filled);
        }

        return $prefix;
    }

    /**
     * @param  PartArray  $parts
     * @param  array<int, string>  $spanOpenerPrefix
     * @param  PartArray|null  $nicknameParts
     */
    private function isMappedNickname(array $parts, int $index, array $spanOpenerPrefix, ?array &$nicknameParts): bool
    {
        foreach ($spanOpenerPrefix as $column) {
            if (($column[$index] ?? "\0") === "\1") {
                $nicknameParts ??= (new NicknameMapper($this->spanDelimiters))->mapKeepingTokenIndexes($parts);

                return ($nicknameParts[$index] ?? null) instanceof Nickname;
            }
        }

        return false;
    }

    /**
     * Whether any of these words is left once NicknameMapper has taken its spans.
     *
     * @param  PartArray  $parts
     * @param  list<int>  $indexes
     * @param  PartArray|null  $nicknameParts
     */
    private function holdsNameToken(array $parts, array $indexes, ?array &$nicknameParts): bool
    {
        // Without delimiters there are no nickname spans to set aside.
        if ($this->spanDelimiters === []) {
            return $indexes !== [];
        }

        $nicknameParts ??= (new NicknameMapper($this->spanDelimiters))->mapKeepingTokenIndexes($parts);

        foreach ($indexes as $index) {
            if (is_string($nicknameParts[$index] ?? null)) {
                return true;
            }
        }

        return false;
    }

    /**
     * An unbalanced closer is a span tail only when an earlier opener exists.
     * Self-contained "(MD)" and stray "MD)" remain eligible suffixes.
     *
     * @param  PartArray  $parts
     * @param  array<int, string>  $spanOpenerPrefix
     */
    private function isSpanTailToken(array $parts, int $index, array $spanOpenerPrefix = []): bool
    {
        $part = $parts[$index];
        if (! is_string($part)
            || $this->spanDelimiterBytes === ''
            || $spanOpenerPrefix === []
            || strpbrk($part, $this->spanDelimiterBytes) === false) {
            return false;
        }

        $pair = 0;

        foreach ($this->spanDelimiters as $open => $close) {
            $open = (string) $open;
            $symmetric = $open === $close;

            if ($symmetric) {
                if (self::symmetricBoundaryDelta($part, $open) >= 0
                    && ! self::isStandaloneSymmetricDelimiter($part, $open)) {
                    $pair++;

                    continue;
                }
            } elseif (substr_count($part, $close) <= substr_count($part, $open)) {
                $pair++;

                continue;
            }

            if (($spanOpenerPrefix[$pair][$index] ?? "\0") === "\1") {
                return true;
            }

            $pair++;
        }

        return false;
    }

    /**
     * Symmetric delimiters open only at a token start and close only at a token
     * end. Internal apostrophes therefore have no delimiter state effect.
     */
    private static function symmetricBoundaryDelta(string $part, string $delimiter): int
    {
        $delimiterLength = strlen($delimiter);
        if ($delimiterLength === 0) {
            return 0;
        }
        $partLength = strlen($part);
        $leading = 0;
        while ($leading * $delimiterLength < $partLength
            && substr($part, $leading * $delimiterLength, $delimiterLength) === $delimiter) {
            $leading++;
        }
        if ($leading > 1 && $leading * $delimiterLength === $partLength) {
            return $leading % 2 === 1 ? 1 : 0;
        }

        $trailing = 0;
        $trailingLimit = max(0, $partLength - ($leading * $delimiterLength));
        while ($trailing * $delimiterLength < $trailingLimit
            && substr(
                $part,
                $partLength - ($trailing + 1) * $delimiterLength,
                $delimiterLength,
            ) === $delimiter) {
            $trailing++;
        }

        return $leading - $trailing;
    }

    private static function isStandaloneSymmetricDelimiter(string $part, string $delimiter): bool
    {
        return $part === $delimiter;
    }

    /**
     * @param  PartArray  $parts
     */
    private static function hasLaterSymmetricCloser(array $parts, int $openIndex, string $delimiter): bool
    {
        $delimiterLength = strlen($delimiter);
        for ($index = $openIndex + 1, $count = count($parts); $index < $count; $index++) {
            $part = $parts[$index];
            if (! is_string($part) || ! str_ends_with($part, $delimiter)) {
                continue;
            }

            if (str_starts_with($part, $delimiter) && strlen($part) >= $delimiterLength * 2) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * whether a raw name-shaped token (letters, not a credential, not noise)
     * precedes the given index; decoration parts and extracted nicknames are
     * transparent to the check
     *
     * @param  PartArray  $parts
     */
    private function hasPrecedingNameToken(array $parts, int $index): bool
    {
        if ($this->tailScanActive) {
            $this->tailFirstNameIndex ??= $this->firstNameTokenIndex($parts, count($parts));

            return $this->tailFirstNameIndex < $index;
        }

        return $this->firstNameTokenIndex($parts, $index) < $index;
    }

    /**
     * first index below $limit holding a raw name token, or $limit when none
     *
     * @param  PartArray  $parts
     */
    private function firstNameTokenIndex(array $parts, int $limit): int
    {
        for ($i = 0; $i < $limit; $i++) {
            $part = $parts[$i];
            if (! is_string($part)) {
                continue;
            }

            if ($this->isSuffix($part) || Text::isCredentialTailNoise($part)) {
                continue;
            }

            if (Text::letters($part) !== '') {
                return $i;
            }
        }

        return $limit;
    }

    private function isUnknownCredentialCandidate(string $part): bool
    {
        if (array_key_exists($this->getKey($part), $this->suffixes)) {
            return false;
        }

        return Text::isUnknownCredentialCandidate($part);
    }

    private function isTailNoise(string $part): bool
    {
        return Text::isCredentialTailNoise($part);
    }

    /**
     * @param  PartArray  $parts
     */
    private function isPrecededBySingleInitial(array $parts, int $index): bool
    {
        $anchor = $this->precedingInitialAnchor($parts, $index);
        if ($anchor < 0) {
            return false;
        }

        $previous = $parts[$anchor];
        if (! is_string($previous)) {
            return false;
        }

        return Text::graphemeLengthUpTo(Text::letters($previous), 2) === 1;
    }

    /**
     * @param  PartArray  $parts
     */
    private function precedingInitialAnchor(array $parts, int $index): int
    {
        if ($this->tailScanActive) {
            if ($this->tailInitialAnchors === null) {
                $anchors = [];
                $anchor = -1;
                foreach ($parts as $i => $part) {
                    $anchors[] = $anchor;
                    if (! $this->isInitialGuardTransparent($part)) {
                        $anchor = $i;
                    }
                }
                $this->tailInitialAnchors = $anchors;
            }

            return $this->tailInitialAnchors[$index];
        }

        for ($i = $index - 1; $i >= 0; $i--) {
            if (! $this->isInitialGuardTransparent($parts[$i])) {
                return $i;
            }
        }

        return -1;
    }

    /**
     * Nicknames must not change the preceding-initial signal in "John A (Bob) MA".
     */
    private function isInitialGuardTransparent(AbstractPart|string $part): bool
    {
        return $part instanceof Nickname
            || (is_string($part) && Text::isSpanWrappedToken($part, $this->spanDelimiters));
    }

    protected function isUpperCase(string $part): bool
    {
        return Text::isUpperCase($part);
    }

    private function matchesCredentialCase(string $part): bool
    {
        return $this->isUpperCase($part)
            || Text::letters($part) === Text::letters($this->suffixes[$this->getKey($part)]);
    }
}
