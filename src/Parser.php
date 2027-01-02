<?php

namespace Iliaal\NameParser;

use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Language\German;
use Iliaal\NameParser\Mapper\AbstractMapper;
use Iliaal\NameParser\Mapper\FirstnameMapper;
use Iliaal\NameParser\Mapper\InitialMapper;
use Iliaal\NameParser\Mapper\LastnameMapper;
use Iliaal\NameParser\Mapper\MiddlenameMapper;
use Iliaal\NameParser\Mapper\NicknameMapper;
use Iliaal\NameParser\Mapper\SalutationMapper;
use Iliaal\NameParser\Mapper\SuffixMapper;
use Iliaal\NameParser\Part\Firstname;
use Iliaal\NameParser\Part\GivenNamePart;
use Iliaal\NameParser\Part\Ignored;
use Iliaal\NameParser\Part\Initial;
use Iliaal\NameParser\Part\Lastname;
use Iliaal\NameParser\Part\Middlename;
use Iliaal\NameParser\Part\Salutation;
use Iliaal\NameParser\Part\Suffix;

class Parser
{
    protected string $whitespace = " \r\n\t";

    /**
     * @var array<int, \Iliaal\NameParser\Mapper\AbstractMapper>
     */
    protected array $mappers = [];

    // Keep bookkeeping private to avoid collisions with subclass properties.
    private bool $customMappers = false;

    private bool $promotedDefaultMappers = false;

    /**
     * @var array<int, LanguageInterface>
     */
    protected array $languages = [];

    /**
     * @var array<string, string>
     */
    protected array $nicknameDelimiters = [];

    protected int $maxSalutationIndex = 0;

    protected int $maxCombinedInitials = 2;

    /**
     * Caller-asserted surname-first order; romanized names cannot reliably reveal it.
     */
    protected bool $surnameFirst = false;

    /**
     * @var array<int|string, string>|null
     */
    private ?array $prefixes = null;

    /**
     * @var array<int|string, string>|null
     */
    private ?array $suffixes = null;

    /**
     * @var array<int|string, string>|null
     */
    private ?array $salutations = null;

    /**
     * @var array<string, string>|null
     */
    private ?array $connectors = null;

    /**
     * The two orders of an exact English/German pair have immutable merged
     * dictionaries. Keep separate entries because the first language wins.
     *
     * @var array<string, array<string, array<int|string, string>>>
     */
    private static array $builtinPairDictionaries = [];

    private ?string $normalizePattern = null;

    private ?string $normalizePatternKey = null;

    private ?Parser $firstSegmentParser = null;

    private ?Parser $surnameSegmentParser = null;

    private ?Parser $secondSegmentParser = null;

    /**
     * Carries whole-input casing into the memoized given-segment mapper.
     */
    private ?InitialMapper $secondSegmentInitialMapper = null;

    /**
     * @var list<SuffixMapper>
     */
    private array $secondSegmentSuffixMappers = [];

    private const int MAX_TOKEN_ANALYSIS_ENTRIES = 1024;

    /**
     * "First Middle Last" or "Last, First Middle". Each word is ASCII letters
     * and inner apostrophes ending in lowercase, so it is neither an initial
     * nor an all-caps credential. A middle name may be a single capital.
     */
    private const string PLAIN_NAME_PATTERN = '/\A(?<word>[A-Za-z](?:[A-Z\']*+[a-z]++)++)(?:, ?(?&word))?+(?: (?:(?&word)|[A-Z]\.?+))*+\z/';

    /**
     * Words of the salutation, suffix, prefix, and connector dictionary keys.
     *
     * @var array<array-key, true>|null
     */
    private ?array $dictionaryWords = null;

    /**
     * The exact built-in English language has immutable dictionaries.
     *
     * @var array<array-key, true>|null
     */
    private static ?array $englishDictionaryWords = null;

    /**
     * The exact built-in German language has immutable dictionaries too.
     *
     * @var array<array-key, true>|null
     */
    private static ?array $germanDictionaryWords = null;

    /**
     * An exact English/German pair has immutable dictionary keys, with
     * one entry per precedence order.
     *
     * @var array<string, array<array-key, true>>
     */
    private static array $builtinPairDictionaryWords = [];

    /**
     * Reuse Unicode case analysis within one parse; release entries afterward.
     *
     * @var array<string, array{letters: string, upper: bool, lower: bool, cased: bool}>
     */
    private array $tokenAnalysisMemo = [];

    /**
     * Pre-split tails for the overridable parseSplitName() hook. Each parse()
     * owns its stack entry and pops it in finally, preserving re-entrant calls.
     *
     * @var list<array{0: string, 1: list<string>}>
     */
    private array $preSplitTailStack = [];

    private ?SalutationMapper $leadingSalutationMapper = null;

    /**
     * @param  array<int, LanguageInterface>  $languages
     */
    public function __construct(array $languages = [])
    {
        if (empty($languages)) {
            $languages = [new English()];
        }

        $this->languages = $languages;
    }

    /**
     * split full names into the following parts:
     * - prefix / salutation  (Mr., Mrs., etc)
     * - given name / first name
     * - middle initials
     * - surname / last name
     * - suffix (II, Phd, Jr, etc)
     */
    public function parse(string $name): Name
    {
        // Subclasses can bypass setWhitespace() through the property or getter.
        Text::assertValidWhitespace($this->getWhitespace());

        // Scrubbing can shrink malformed input; cap the original bytes as well.
        $this->assertInputByteBudget($name);
        $name = mb_scrub($name, 'UTF-8');

        $this->tokenAnalysisMemo = [];

        // Reset casing overrides retained by memoized mappers.
        AbstractMapper::resetUniformUpperOverrides($this->mappers);

        try {
            return $this->parseInput($name);
        } finally {
            $this->tokenAnalysisMemo = [];
        }
    }

    private function parseInput(string $name): Name
    {

        $this->assertInputByteBudget($name);
        $name = $this->normalize($name);

        // Custom mappers may hold their own curly delimiters, so they get the text as typed.
        if (! $this->customMappers || $this->promotedDefaultMappers) {
            $name = Text::straightenCurlyQuotes($name, $this->getNicknameDelimiters());
            $name = GluedTitles::separate(
                $name,
                $this->getSalutations(),
                $this->getSuffixes(),
                $this->getConnectors(),
                $this->getNicknameDelimiters(),
            );
        }

        $this->assertInputTokenBudget($name);

        if (! $this->customMappers || $this->promotedDefaultMappers) {
            $name = SuffixMapper::joinSpacedCredentialsWithDelimiters(
                $name,
                $this->getSuffixes(),
                $this->getNicknameDelimiters(),
                $this->surnameFirst ? $this->surnameFirstSplitIndex(...) : null,
                $this->surnameFirst ? $this->surnameFirstGivenParts(...) : null,
            );
        }

        $plain = $this->parsePlainName($name);
        if ($plain !== null) {
            return $plain;
        }

        $segments = $this->splitStructuralCommas($name);

        if (count($segments) > 1) {
            // Reuse the split while preserving subclass parseSplitName() overrides.
            $tail = array_slice($segments, 1);
            $given = implode(',', $tail);
            $this->preSplitTailStack[] = [$given, $tail];

            try {
                return $this->parseSplitName($segments[0], $given)
                    ->setSource($name, $this->tokenizeSegments($segments));
            } finally {
                array_pop($this->preSplitTailStack);
            }
        }

        $tokens = $this->tokenizeWords($name);

        if ($this->surnameFirst) {
            // Keep leading salutations attached to the surname segment.
            if (count($tokens) > 1 && ($taken = $this->takeSurnameFirst($tokens)) !== null) {
                return $this->parseSplitName($taken[0], implode(' ', $taken[1]))
                    ->setSource($name, $tokens);
            }
        }

        return $this->parseParts($tokens)->setSource($name, $tokens);
    }

    /**
     * Build a plain name without running the mappers: with no dictionary word
     * in it, the default pipelines assign its fields by position. Returns null
     * when the input may need the mappers.
     */
    private function parsePlainName(string $name): ?Name
    {
        // Subclass hooks, custom mappers, and custom delimiters keep the mapper path.
        if ($this::class !== self::class
            || $this->customMappers
            || $this->nicknameDelimiters !== []
            || preg_match(self::PLAIN_NAME_PATTERN, $name) !== 1) {
            return null;
        }

        $hasComma = str_contains($name, ',');
        if ($this->surnameFirst && ! $hasComma) {
            return null;
        }

        $tokens = explode(' ', $hasComma ? str_replace([', ', ','], ' ', $name) : $name);
        $last = count($tokens) - 1;

        // LastnameMapper also takes the word before a two-letter surname ("Kim Jong Un").
        if (! $hasComma && ($last < 1 || strlen($tokens[$last]) < 3)) {
            return null;
        }

        $dictionaryWords = $this->dictionaryWords ??= $this->dictionaryWordsForLanguage();
        foreach ($tokens as $token) {
            if (isset($dictionaryWords[Text::key($token)])) {
                return null;
            }
        }

        $surnameIndex = $hasComma ? 0 : $last;
        $firstnameIndex = $hasComma ? 1 : 0;
        $parts = [];
        foreach ($tokens as $i => $token) {
            $parts[] = match (true) {
                $i === $surnameIndex => new Lastname($token),
                $i === $firstnameIndex => new Firstname($token),
                strlen($token) === 1 || $token[1] === '.' => new Initial($token),
                default => new Middlename($token),
            };
        }

        return $this->makeName($parts)->setSource($name, $tokens);
    }

    /**
     * @return array<array-key, true>
     */
    private function dictionaryWordsForLanguage(): array
    {
        if (count($this->languages) === 1) {
            $language = $this->languages[array_key_first($this->languages)];
            if ($language::class === English::class) {
                return self::$englishDictionaryWords ??= $this->collectDictionaryWords();
            }
            if ($language::class === German::class) {
                return self::$germanDictionaryWords ??= $this->collectDictionaryWords();
            }
        }

        if (count($this->languages) === 2) {
            [$first, $second] = array_values($this->languages);
            if (($first::class === English::class && $second::class === German::class)
                || ($first::class === German::class && $second::class === English::class)) {
                return self::$builtinPairDictionaryWords[$first::class] ??= $this->collectDictionaryWords();
            }
        }

        return $this->collectDictionaryWords();
    }

    /**
     * @return array<array-key, true>
     */
    private function collectDictionaryWords(): array
    {
        $words = [];
        $dictionaries = [
            $this->getSalutations(),
            $this->getSuffixes(),
            $this->getLastnamePrefixes(),
            $this->getConnectors(),
        ];

        foreach ($dictionaries as $dictionary) {
            foreach (array_keys($dictionary) as $key) {
                foreach (explode(' ', (string) $key) as $word) {
                    $words[$word] = true;
                }
            }
        }

        return $words;
    }

    /**
     * handles split-parsing of comma-separated name parts: the surname segment
     * before the first comma, and the given-name segment (first/middle names
     * plus any trailing credentials) after it
     */
    protected function parseSplitName(string $surname, string $given): Name
    {
        // Only reuse the matching stack entry; direct or nested calls may have
        // a different given segment. The owning parse() pops the entry.
        $tailSegments = null;
        $head = end($this->preSplitTailStack);

        if ($head !== false && $head[0] === $given) {
            $tailSegments = $head[1];
        }

        return $this->parseSplitNameSegments($surname, $given, $tailSegments ?? $this->splitStructuralCommas($given));
    }

    /**
     * @param  list<string>  $tailSegments
     */
    private function parseSplitNameSegments(string $surname, string $given, array $tailSegments): Name
    {
        // Avoid empty Firstname parts from trailing commas.
        if (trim($given) === '') {
            // Empty comma tails still honor caller-asserted surname-first order.
            if ($this->surnameFirst) {
                $surnameTokens = $this->tokenizeWords(trim($surname));
                $taken = $this->takeSurnameFirst($surnameTokens);

                if ($taken !== null) {
                    return $this->parseSplitName($taken[0], implode(' ', $taken[1]));
                }

                $reattached = $this->reattachLeadingSalutations($surnameTokens);
                if ($reattached !== null) {
                    $surname = $reattached;
                }
            }

            return $this->makeName($this->getFirstSegmentParser()->parseNormalizedSegment($surname)->getParts());
        }

        $uniformUpper = $this->isUniformUpperInput($surname . ' ' . $given);
        return $this->parseSplitParts($surname, $this->givenSegmentParts($given, $tailSegments, $uniformUpper), $uniformUpper);
    }

    /**
     * @param  list<string>  $tailSegments
     * @return array<int, \Iliaal\NameParser\Part\AbstractPart|string>
     */
    private function givenSegmentParts(string $given, array $tailSegments, bool $uniformUpper): array
    {
        return count($tailSegments) > 1
            ? $this->splitCommaCredentials($tailSegments, $uniformUpper)
            : $this->tokenizeWords($given);
    }

    /**
     * The parent already normalized and budget-checked this segment.
     */
    private function parseNormalizedSegment(string $segment): Name
    {
        return $this->parseParts($this->tokenizeWords(trim($segment)));
    }

    /**
     * @param  array<int, \Iliaal\NameParser\Part\AbstractPart|string>  $givenParts
     */
    private function parseSplitParts(string $surname, array $givenParts, bool $uniformUpper): Name
    {
        // Unknown uppercase tails imply credentials only when the left side
        // already has a given name; surname-only and uniform-case inputs stay ambiguous.
        if (! $uniformUpper && ! $this->surnameFirst && $this->isUnknownCredentialTail($givenParts)) {
            $western = $this->getFirstSegmentParser()->parseNormalizedSegment($surname);

            if ($this->hasGivenNameParts($western) && ! $this->leadsWithLastnamePrefix($western)) {
                return $this->makeName(array_merge(
                    $western->getParts(),
                    $this->creditTailParts($givenParts),
                ));
            }
        }

        $secondSegment = $this->getSecondSegmentParser();
        $this->secondSegmentInitialMapper?->setUniformUpperOverride($uniformUpper);
        foreach ($this->secondSegmentSuffixMappers as $mapper) {
            $mapper->setUniformUpperOverride($uniformUpper);
        }

        try {
            $givenName = $secondSegment->parseParts($givenParts);
        } finally {
            $this->secondSegmentInitialMapper?->setUniformUpperOverride(null);
            foreach ($this->secondSegmentSuffixMappers as $mapper) {
                $mapper->setUniformUpperOverride(null);
            }
        }

        if ($this->surnameFirst && ! $this->hasGivenNameParts($givenName)) {
            $taken = $this->takeSurnameFirst($this->tokenizeWords(trim($surname)));

            if ($taken !== null) {
                $base = $this->parseSplitParts(
                    $taken[0],
                    $taken[1],
                    $this->isUniformUpperInput($surname),
                );

                return $this->makeName(array_merge($base->getParts(), $givenName->getParts()));
            }
        }

        $hasGiven = $this->hasGivenNameParts($givenName);
        $surnameParser = $hasGiven ? $this->getSurnameSegmentParser() : $this->getFirstSegmentParser();
        $surnameName = $surnameParser->parseNormalizedSegment($surname);
        $parts = array_merge($surnameName->getParts(), $givenName->getParts());

        return $this->makeName($hasGiven || $this->hasGivenNameParts($surnameName)
            ? $parts
            : $this->promoteSoleGenerationalSuffix($parts));
    }

    /**
     * A sole generational suffix becomes the given name in "Smith, Jr".
     * The caller keeps it as a suffix when there is a given name.
     *
     * @param  array<int, \Iliaal\NameParser\Part\AbstractPart|string>  $parts
     * @return array<int, \Iliaal\NameParser\Part\AbstractPart|string>
     */
    private function promoteSoleGenerationalSuffix(array $parts): array
    {
        $hasLast = false;
        /** @var list<int> $genIndexes */
        $genIndexes = [];

        foreach ($parts as $i => $part) {
            if ($part instanceof Lastname && $part->normalize() !== '') {
                $hasLast = true;
            }

            if (! ($part instanceof Suffix)) {
                continue;
            }

            $key = Text::key($part->getValue());

            if ($key === 'junior' || $key === 'senior' || $key === 'jr' || $key === 'sr') {
                $genIndexes[] = $i;
            }
        }

        if (! $hasLast || $genIndexes === []) {
            return $parts;
        }

        foreach ($genIndexes as $i) {
            $part = $parts[$i];
            if ($part instanceof Suffix) {
                $parts[$i] = new Firstname($part->getValue());
            }
        }

        return $parts;
    }

    /**
     * @param  list<string>  $tailSegments
     * @return array<int, \Iliaal\NameParser\Part\AbstractPart|string>
     */
    private function splitCommaCredentials(array $tailSegments, bool $uniformInput): array
    {
        return $this->commaCredentialTail()->split($tailSegments, $uniformInput);
    }

    private function commaCredentialTail(): CommaCredentialTail
    {
        return new CommaCredentialTail(
            $this->getSuffixes(),
            $this->isMemoizedUnknownCandidate(...),
            $this->mapCommaSegmentSuffixes(...),
            $this->isMemoizedCredentialRider(...),
            $this->getNicknameDelimiters(),
            $this->getConnectors(),
        );
    }

    /**
     * @return list<string>
     */
    private function tokenizeWords(string $text): array
    {
        /** @var list<string> $tokens */
        $tokens = [];

        foreach (explode(' ', $text) as $token) {
            if ($token !== '') {
                $tokens[] = $token;
            }
        }

        return $tokens;
    }

    /**
     * @param  list<string>  $segments
     * @return list<string>
     */
    private function tokenizeSegments(array $segments): array
    {
        $tokens = [];

        foreach ($segments as $segment) {
            foreach ($this->tokenizeWords(trim($segment)) as $token) {
                $tokens[] = $token;
            }
        }

        return $tokens;
    }

    /**
     * @param  array<int, \Iliaal\NameParser\Part\AbstractPart|string>  $tokens
     * @return array<int, \Iliaal\NameParser\Part\AbstractPart|string>
     */
    private function mapCommaSegmentSuffixes(array $tokens, bool $uniformUpper): array
    {
        $this->getSecondSegmentParser();
        $mapper = $this->secondSegmentSuffixMappers[0] ?? null;

        if ($mapper === null) {
            return $tokens;
        }

        $mapper->setUniformUpperOverride($uniformUpper);

        try {
            return $mapper->map($tokens);
        } finally {
            $mapper->setUniformUpperOverride(null);
        }
    }

    /**
     * @return array{letters: string, upper: bool, lower: bool, cased: bool}
     */
    private function analyzeToken(string $token): array
    {
        $cached = $this->tokenAnalysisMemo[$token] ?? null;

        if ($cached !== null) {
            return $cached;
        }

        $analysis = Text::analyzeToken($token);

        if (count($this->tokenAnalysisMemo) < self::MAX_TOKEN_ANALYSIS_ENTRIES) {
            $this->tokenAnalysisMemo[$token] = $analysis;
        }

        return $analysis;
    }

    /**
     * Memoized Text::isUnknownCredentialCandidate(), so each token's letters
     * are extracted once per parse. Text stays the canonical definition.
     */
    private function isMemoizedUnknownCandidate(string $token): bool
    {
        // Bytewise is safe: ASCII never appears inside a valid UTF-8 multibyte sequence.
        if (strpbrk($token, '()[]{}<>"\'') !== false) {
            return false;
        }

        $analysis = $this->analyzeToken($token);

        if (! $analysis['upper']) {
            return false;
        }

        return Text::graphemeLengthUpTo($analysis['letters'], 2) >= 2;
    }

    /**
     * Memoized Text::isCredentialTailRider(). Text stays the canonical definition.
     */
    private function isMemoizedCredentialRider(string $token): bool
    {
        $letters = $this->analyzeToken($token)['letters'];

        return $letters === mb_strtoupper($letters, 'UTF-8');
    }

    /**
     * true when every cased token in the whole comma-bearing input is
     * uppercase, so casing carries no signal. Memoized
     * Text::isUniformUpperTokens(), which stays the canonical definition.
     */
    private function isUniformUpperInput(string $name): bool
    {
        // Bound casing-analysis splitting independently of configured token boundaries.
        $tokens = preg_split('/[\s,]+/u', $name, Text::MAX_INPUT_TOKENS + 1) ?: [];
        $hasCased = false;

        foreach ($tokens as $token) {
            $analysis = $this->analyzeToken((string) $token);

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
     * @param  array<int, \Iliaal\NameParser\Part\AbstractPart|string>  $givenParts
     */
    private function isUnknownCredentialTail(array $givenParts): bool
    {
        return $this->commaCredentialTail()->isUnknownTail($givenParts);
    }

    /**
     * @param  array<int, \Iliaal\NameParser\Part\AbstractPart|string>  $givenParts
     * @return array<int, \Iliaal\NameParser\Part\AbstractPart>
     */
    private function creditTailParts(array $givenParts): array
    {
        return $this->commaCredentialTail()->creditParts($givenParts);
    }

    /**
     * A Western reading whose first name is a surname particle ("Van Horn")
     * shows the left side is a bare surname, so the comma tail is its given name.
     */
    private function leadsWithLastnamePrefix(Name $name): bool
    {
        if ($this->hasGivenNamePlaceholder($name)) {
            return false;
        }

        $words = array_values(array_filter(
            $name->getParts(),
            static fn($part): bool => $part instanceof GivenNamePart,
        ));

        foreach ($words as $i => $part) {
            if (! ($part instanceof Firstname)) {
                continue;
            }

            $prefixes = $this->getPrefixes();
            $key = Text::particleKey($part->getValue(), $prefixes);
            if ($key !== null && ! in_array($key, ["'t", "van't"], true)) {
                return true;
            }

            // An initial is a given name: the tail of "J. 't Hooft Smith, FACS" stays a credential.
            if ($i > 0) {
                return false;
            }

            return $key !== null
                || isset($words[2])
                && Text::particleKey($words[1]->getValue(), $prefixes) === "'t"
                && Text::isPrepositionBeforeArticle($part->getValue(), $words[2]->getValue());
        }

        return false;
    }

    /**
     * A dash in place of the given name ("- Smith", "Smith, -") shows which
     * words are the surname.
     */
    private function hasGivenNamePlaceholder(Name $name): bool
    {
        foreach ($name->getParts() as $part) {
            if ($part instanceof GivenNamePart || $part instanceof Lastname) {
                return false;
            }

            if (is_string($part) && Text::isDash($part)) {
                return true;
            }
        }

        return false;
    }

    protected function hasGivenNameParts(Name $name): bool
    {
        if ($this->hasGivenNamePlaceholder($name)) {
            return true;
        }

        foreach ($name->getParts() as $part) {
            if ($part instanceof GivenNamePart && $part->normalize() !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, \Iliaal\NameParser\Part\AbstractPart|string>  $parts
     */
    private function parseParts(array $parts): Name
    {
        // Empty tokens from disabled whitespace collapse must not add export spaces.
        $filtered = [];
        foreach ($parts as $part) {
            if (is_string($part) && $part === '') {
                continue;
            }

            $filtered[] = $part;
        }

        foreach ($this->getMappers() as $mapper) {
            $filtered = array_values($mapper->map($filtered));
        }

        return $this->makeName($filtered);
    }

    /**
     * @param  array<int, \Iliaal\NameParser\Part\AbstractPart|string>  $parts
     */
    private function makeName(array $parts): Name
    {
        // Preserve parse-time configuration for getConfidence().
        return new Name(
            $parts,
            $this->getSuffixes(),
            $this->getSalutations(),
            $this->getNicknameDelimiters(),
            $this->getWhitespace(),
            $this->getConnectors(),
        );
    }

    protected function getFirstSegmentParser(): Parser
    {
        return $this->firstSegmentParser ??= SegmentParserFactory::newSegmentParser(
            $this->getWhitespace(),
            $this->getNicknameDelimiters(),
        )->setMappers(
            SegmentParserFactory::newDefaultPipeline(
                true,
                $this->getSalutations(),
                $this->getMaxSalutationIndex(),
                $this->getSuffixes(),
                $this->getNicknameDelimiters(),
                $this->getConnectors(),
                $this->getMaxCombinedInitials(),
                $this->getLastnamePrefixes(),
            ),
        );
    }

    protected function getSurnameSegmentParser(): Parser
    {
        return $this->surnameSegmentParser ??= SegmentParserFactory::newSegmentParser(
            $this->getWhitespace(),
            $this->getNicknameDelimiters(),
        )->setMappers([
            SegmentParserFactory::newSuffixMapper($this->getSuffixes(), false, 1, $this->getNicknameDelimiters(), $this->getConnectors()),
            SegmentParserFactory::newNicknameMapper($this->getNicknameDelimiters()),
            SegmentParserFactory::newSalutationMapper(
                $this->getSalutations(),
                $this->getMaxSalutationIndex(),
                true,
                $this->getSuffixes(),
                $this->getNicknameDelimiters(),
                $this->getConnectors(),
            ),
            SegmentParserFactory::newSuffixMapper($this->getSuffixes(), false, 1, $this->getNicknameDelimiters()),
            SegmentParserFactory::newLastnameMapper($this->getLastnamePrefixes(), true, true),
        ]);
    }

    protected function getSecondSegmentParser(): Parser
    {
        if ($this->secondSegmentParser === null) {
            $this->secondSegmentInitialMapper = SegmentParserFactory::newInitialMapper(
                $this->getMaxCombinedInitials(),
                true,
                $this->getLastnamePrefixes(),
            );
            $this->secondSegmentSuffixMappers = [
                SegmentParserFactory::newSuffixMapper($this->getSuffixes(), true, 0, $this->getNicknameDelimiters(), $this->getConnectors()),
                SegmentParserFactory::newSuffixMapper($this->getSuffixes(), true, 0, $this->getNicknameDelimiters()),
            ];
            $this->secondSegmentParser = SegmentParserFactory::newSegmentParser(
                $this->getWhitespace(),
                $this->getNicknameDelimiters(),
            )->setMappers([
                $this->secondSegmentSuffixMappers[0],
                SegmentParserFactory::newNicknameMapper($this->getNicknameDelimiters()),
                SegmentParserFactory::newSalutationMapper(
                    $this->getSalutations(),
                    $this->getMaxSalutationIndex(),
                    true,
                    $this->getSuffixes(),
                    $this->getNicknameDelimiters(),
                    $this->getConnectors(),
                ),
                $this->secondSegmentSuffixMappers[1],
                $this->secondSegmentInitialMapper,
                SegmentParserFactory::newFirstnameMapper(),
                SegmentParserFactory::newMiddlenameMapper(true, $this->getLastnamePrefixes()),
            ]);
        }

        return $this->secondSegmentParser;
    }

    /**
     * @return array<int, \Iliaal\NameParser\Mapper\AbstractMapper>
     */
    public function getMappers(): array
    {
        if (! $this->customMappers && empty($this->mappers)) {
            $this->mappers = SegmentParserFactory::newDefaultPipeline(
                false,
                $this->getSalutations(),
                $this->getMaxSalutationIndex(),
                $this->getSuffixes(),
                $this->getNicknameDelimiters(),
                $this->getConnectors(),
                $this->getMaxCombinedInitials(),
                $this->getLastnamePrefixes(),
            );
        }

        return $this->mappers;
    }

    /**
     * set the mappers for this parser.
     *
     * Only the unsplit, non-comma pipeline uses this list. Structural comma
     * input ("Last, First") and successful surname-first splits go through
     * dedicated surname/given-name sub-parsers built by SegmentParserFactory.
     * With setSurnameFirst(true), no-comma input that cannot split (for
     * example "Kim" or "Dr. Kim") still uses this list. The language
     * dictionaries propagate to the dedicated sub-parsers.
     *
     * Name::getConfidence() always uses the language-merged suffix dictionary
     * (getSuffixes()), not a custom SuffixMapper's constructor map.
     *
     * An empty list resets the parser to the default pipeline.
     *
     * @param  array<int, \Iliaal\NameParser\Mapper\AbstractMapper>  $mappers
     */
    public function setMappers(array $mappers): Parser
    {
        // Repeated setMappers(getMappers()) must keep defaults bound to config setters.
        $promotesDefaultMappers = $mappers !== []
            && $this->mappers !== []
            && $mappers === $this->mappers
            && (! $this->customMappers || $this->promotedDefaultMappers);

        $this->mappers = $mappers;
        $this->customMappers = $mappers !== [];
        $this->promotedDefaultMappers = $promotesDefaultMappers;

        return $this;
    }

    private function invalidateMapperCache(): void
    {
        // Subclasses may replace $languages before calling a config setter.
        $this->prefixes = null;
        $this->suffixes = null;
        $this->salutations = null;
        $this->connectors = null;
        $this->dictionaryWords = null;
        $this->leadingSalutationMapper = null;

        if (! $this->customMappers) {
            $this->mappers = [];
            $this->promotedDefaultMappers = false;
        } elseif ($this->promotedDefaultMappers) {
            // Promoted parser-owned defaults still follow configuration changes.
            $this->resyncConfigurableMappers();
        }

        $this->firstSegmentParser = null;
        $this->surnameSegmentParser = null;
        $this->secondSegmentParser = null;
        $this->secondSegmentInitialMapper = null;
        $this->secondSegmentSuffixMappers = [];
    }

    /**
     * Rebuild promoted defaults without changing their order or per-mapper flags.
     */
    private function resyncConfigurableMappers(): void
    {
        foreach ($this->mappers as $i => $mapper) {
            if ($mapper instanceof InitialMapper) {
                $this->mappers[$i] = SegmentParserFactory::newInitialMapper(
                    $this->getMaxCombinedInitials(),
                    $mapper->matchesLastPart(),
                    $this->getLastnamePrefixes(),
                );
            } elseif ($mapper instanceof SalutationMapper) {
                $this->mappers[$i] = SegmentParserFactory::newSalutationMapper(
                    $this->getSalutations(),
                    $this->getMaxSalutationIndex(),
                    $mapper->requiresRemainder(),
                    $this->getSuffixes(),
                    $this->getNicknameDelimiters(),
                    $this->getConnectors(),
                );
            } elseif ($mapper instanceof NicknameMapper) {
                $this->mappers[$i] = SegmentParserFactory::newNicknameMapper($this->getNicknameDelimiters());
            } elseif ($mapper instanceof SuffixMapper) {
                $this->mappers[$i] = SegmentParserFactory::newSuffixMapper(
                    $this->getSuffixes(),
                    $mapper->matchesSinglePart(),
                    $mapper->getReservedParts(),
                    $this->getNicknameDelimiters(),
                );
            } elseif ($mapper instanceof LastnameMapper) {
                $this->mappers[$i] = SegmentParserFactory::newLastnameMapper(
                    $this->getLastnamePrefixes(),
                    $mapper->matchesSinglePart(),
                    $mapper->isSurnameOnly(),
                );
            } elseif ($mapper instanceof MiddlenameMapper) {
                $this->mappers[$i] = SegmentParserFactory::newMiddlenameMapper(
                    $mapper->mapsWithoutLastname(),
                    $this->getLastnamePrefixes(),
                );
            } elseif ($mapper instanceof FirstnameMapper) {
                $this->mappers[$i] = SegmentParserFactory::newFirstnameMapper();
            }
        }
    }

    /**
     * normalize the name: collapse the configured whitespace run, then strip
     * what must never reach the mappers.
     *
     * Strips Cc controls and every Cf format character (bidi controls,
     * zero-width characters, soft hyphen, tag characters), so input cannot
     * inject terminal/log sequences, truncate NUL-sensitive consumers, spoof
     * via bidi reordering, or hide text in invisible code points. U+2028 and
     * U+2029 become spaces. Everything else passes through untouched (no NFKC:
     * "ﬁ" stays "ﬁ"). With an empty whitespace set, tab remains an intentional
     * exception: it is kept, not stripped, though it does not split tokens; all
     * other controls are still stripped. Whitespace
     * collapsing only decides what becomes a space, and always matches whole
     * code points: setWhitespace() and parse() reject a set that is not valid
     * UTF-8. Invalid input bytes are scrubbed using the current process-wide
     * mb_substitute_character() setting before collapsing (normally "?", a
     * configured code point, or removal with "none"). That setting is not
     * changed by the parser and can affect token boundaries. The
     * control strip never returns an unstripped string, so the result is
     * always valid UTF-8.
     */
    protected function normalize(string $name): string
    {
        $whitespace = $this->getWhitespace();

        // Printable ASCII with single interior spaces is already normalized.
        if ($whitespace === " \r\n\t"
            && preg_match(Text::NORMALIZED_ASCII_NAME_PATTERN, $name) === 1) {
            return $name;
        }

        // A direct call can carry bytes parse() would have scrubbed; /u collapse needs valid UTF-8.
        if (! mb_check_encoding($name, 'UTF-8')) {
            $name = mb_scrub($name, 'UTF-8');
        }

        $name = trim(Text::replaceLineSeparators($name));

        // Strip NUL bytewise: it is the comma placeholder.
        $name = str_replace("\x00", '', $name);

        if ($whitespace !== '') {
            $name = preg_replace($this->normalizePattern($whitespace), ' ', $name) ?? $name;

            // Custom edge whitespace becomes spaces only after the first trim().
            return trim(Text::stripControlChars(trim($name)));
        }

        return trim(Text::stripControlChars($name, true));
    }

    private function normalizePattern(string $whitespace): string
    {
        if ($this->normalizePattern === null || $this->normalizePatternKey !== $whitespace) {
            // Use /u to avoid matching bytes inside unrelated multibyte characters.
            $this->normalizePattern = '/[' . preg_quote($whitespace, '/') . ']+/u';
            $this->normalizePatternKey = $whitespace;
        }

        return $this->normalizePattern;
    }

    /**
     * @return list<string>
     */
    private function splitStructuralCommas(string $name): array
    {
        return StructuralCommaSplitter::split($name, $this->getNicknameDelimiters());
    }

    private function assertInputByteBudget(string $name): void
    {
        Text::assertInputByteBudget($name);
    }

    private function assertInputTokenBudget(string $name): void
    {
        // Exceeding N tokens requires at least N+1 bytes of tokens and N separators.
        if (strlen($name) < (Text::MAX_INPUT_TOKENS * 2) + 1) {
            return;
        }

        StructuralCommaSplitter::assertTokenBudget($name, $this->getNicknameDelimiters());
    }

    /**
     * peel leading salutations and take the next token as the surname. Returns
     * null when fewer than two tokens remain after peeling.
     *
     * @param  list<string>  $tokens
     * @return array{0: string, 1: list<string>}|null
     */
    private function takeSurnameFirst(array $tokens): ?array
    {
        $peeled = $this->peelLeadingSalutations($tokens);

        if (count($tokens) < 2) {
            return null;
        }

        $surname = array_shift($tokens);
        $segment = $peeled === []
            ? $surname
            : implode(' ', $peeled) . ' ' . $surname;

        return [$segment, $tokens];
    }

    /**
     * Resolve the same leading surname boundary used by the parser.
     *
     * @param  list<string>  $words
     */
    private function surnameFirstSplitIndex(array $words): ?int
    {
        $taken = $this->takeSurnameFirst($words);
        if ($taken === null) {
            return null;
        }

        $split = count($words) - count($taken[1]);

        return array_slice($words, $split) === $taken[1] ? $split : null;
    }

    /**
     * Preview the given segment up to NicknameMapper. Splitting a wrapper may
     * expose a structural comma, so use the normal comma and suffix path.
     *
     * @param  list<string>  $words
     * @return array<int, \Iliaal\NameParser\Part\AbstractPart|string>
     */
    private function surnameFirstGivenParts(array $words, int $split): array
    {
        $given = implode(' ', array_slice($words, $split));
        $uniformUpper = $this->isUniformUpperInput(implode(' ', $words));

        return $this->mapCommaSegmentSuffixes(
            $this->givenSegmentParts($given, $this->splitStructuralCommas($given), $uniformUpper),
            $uniformUpper,
        );
    }

    /**
     * Preserve salutations when surname-first parsing leaves one name token.
     *
     * @param  list<string>  $tokens
     */
    private function reattachLeadingSalutations(array $tokens): ?string
    {
        $peeled = $this->peelLeadingSalutations($tokens);

        if ($peeled === []) {
            return null;
        }

        return implode(' ', array_merge($peeled, $tokens));
    }

    /**
     * Greedily peel multi-word salutations so surname-first routing keeps them
     * attached to the surname segment.
     *
     * @param  list<string>  $tokens
     * @return list<string>
     */
    private function peelLeadingSalutations(array &$tokens): array
    {
        // Subclass getters can change without a config setter.
        $cacheable = $this::class === self::class;
        $mapper = $cacheable ? $this->leadingSalutationMapper : null;
        if ($mapper === null) {
            $mapper = new SalutationMapper(
                $this->getSalutations(),
                suffixes: $this->getSuffixes(),
                nicknameDelimiters: $this->getNicknameDelimiters(),
                connectors: $this->getConnectors(),
            );
            if ($cacheable) {
                $this->leadingSalutationMapper = $mapper;
            }
        }

        // There is nothing to peel if the first token cannot start a title.
        if ($cacheable && (! isset($tokens[0]) || ! $mapper->mayStartLeadingSalutation($tokens[0]))) {
            return [];
        }

        $mapped = $mapper->map($tokens);
        $offset = 0;
        $peeled = [];
        $sawSalutation = false;

        if (isset($mapped[0], $mapped[1])
            && is_string($mapped[0])
            && Text::key($mapped[0]) === 'the'
            && $mapped[1] instanceof Salutation) {
            $peeled[] = $mapped[0];
            $offset++;
        }

        while (isset($mapped[$offset]) && $mapped[$offset] instanceof Salutation) {
            $peeled[] = $mapped[$offset]->normalize();
            $sawSalutation = true;
            $offset++;
        }

        if (! $sawSalutation) {
            return [];
        }

        $tokens = [];
        foreach (array_slice($mapped, $offset) as $part) {
            if (is_string($part)) {
                $tokens[] = $part;
            } elseif ($part instanceof Ignored) {
                // Keep unattributed connectors visible for the segment mapper to re-wrap.
                $tokens[] = $part->getValue();
            }
        }

        return $peeled;
    }

    /**
     * get a string of characters that are supposed to be treated as whitespace
     */
    public function getWhitespace(): string
    {
        return $this->whitespace;
    }

    /**
     * set the string of characters that are supposed to be treated as whitespace
     *
     * @throws \InvalidArgumentException when the set is not valid UTF-8
     */
    public function setWhitespace(string $whitespace): Parser
    {
        Text::assertValidWhitespace($whitespace);

        $this->whitespace = $whitespace;
        $this->invalidateMapperCache();

        return $this;
    }

    /**
     * @return array<int|string, string>
     */
    public function getLastnamePrefixes(): array
    {
        return $this->prefixes ??= $this->mergeFromLanguages('getLastnamePrefixes');
    }

    /**
     * merged suffix dictionary for the configured languages (first language wins
     * on key collision). Use as the second argument to Confidence::assess().
     *
     * @return array<int|string, string>
     */
    public function getSuffixes(): array
    {
        return $this->suffixes ??= $this->mergeFromLanguages('getSuffixes');
    }

    /**
     * @return array<int|string, string>
     */
    public function getSalutations(): array
    {
        return $this->salutations ??= $this->mergeFromLanguages('getSalutations');
    }

    /**
     * honorific connector tokens ("Mr. and Mrs.", "Herr und Frau") as key =>
     * rendered form. Languages add theirs via ConnectorsInterface (first
     * language wins on collision); the English defaults are always present.
     *
     * @return array<string, string>
     */
    public function getConnectors(): array
    {
        if ($this->connectors === null) {
            $merged = [];

            foreach ($this->languages as $language) {
                if ($language instanceof ConnectorsInterface) {
                    $merged += $language->getConnectors();
                }
            }

            $this->connectors = $merged + SalutationMapper::DEFAULT_CONNECTORS;
        }

        return $this->connectors;
    }

    /**
     * Legacy alias for subclass compatibility; prefer getLastnamePrefixes().
     *
     * @return array<int|string, string>
     */
    protected function getPrefixes(): array
    {
        return $this->getLastnamePrefixes();
    }

    /**
     * @param  'getSuffixes'|'getSalutations'|'getLastnamePrefixes'  $method
     * @return array<int|string, string>
     */
    private function mergeFromLanguages(string $method): array
    {
        // Built-in dictionaries are immutable constants. Avoid copying a
        // whole table into every parser and retained Name when no merge is needed.
        if (count($this->languages) === 1) {
            $language = $this->languages[array_key_first($this->languages)];
            if ($language::class === English::class || $language::class === German::class) {
                return $language->$method();
            }
        }

        if (count($this->languages) === 2) {
            [$first, $second] = array_values($this->languages);
            if (($first::class === English::class && $second::class === German::class)
                || ($first::class === German::class && $second::class === English::class)) {
                return self::$builtinPairDictionaries[$first::class][$method] ??=
                    $first->$method() + $second->$method();
            }
        }

        $merged = [];

        foreach ($this->languages as $language) {
            $merged += $language->$method();
        }

        return $merged;
    }

    /**
     * configured nickname delimiter pairs (defaults when none were set);
     * parsing ignores invalid or over-limit entries
     *
     * @return array<string, string>
     */
    public function getNicknameDelimiters(): array
    {
        return $this->nicknameDelimiters !== []
            ? $this->nicknameDelimiters
            : NicknameMapper::DEFAULT_DELIMITERS;
    }

    /**
     * @param  array<string, string>  $nicknameDelimiters
     */
    public function setNicknameDelimiters(array $nicknameDelimiters): Parser
    {
        $this->nicknameDelimiters = $nicknameDelimiters;
        $this->invalidateMapperCache();

        return $this;
    }

    public function getMaxSalutationIndex(): int
    {
        return $this->maxSalutationIndex;
    }

    public function setMaxSalutationIndex(int $maxSalutationIndex): Parser
    {
        $this->maxSalutationIndex = $maxSalutationIndex;
        $this->invalidateMapperCache();

        return $this;
    }

    public function getMaxCombinedInitials(): int
    {
        return $this->maxCombinedInitials;
    }

    public function setMaxCombinedInitials(int $maxCombinedInitials): Parser
    {
        if ($maxCombinedInitials < 0 || $maxCombinedInitials > InitialMapper::MAX_COMBINED) {
            throw new \InvalidArgumentException(
                'Combined initials limit must be between 0 and ' . InitialMapper::MAX_COMBINED,
            );
        }

        $this->maxCombinedInitials = $maxCombinedInitials;
        $this->invalidateMapperCache();

        return $this;
    }

    public function isSurnameFirst(): bool
    {
        return $this->surnameFirst;
    }

    /**
     * Read space-separated input in first-token surname order after leading
     * salutations. Empty and credential-only comma tails also use this order;
     * an explicit comma given-name segment takes precedence. Multi-token
     * surnames need that explicit boundary. With fewer than two tokens after
     * salutations, ordinary mapping applies; for no-comma input this honors a
     * custom setMappers() list. Successful splits and structural comma forms
     * use the dedicated sub-parsers instead.
     */
    public function setSurnameFirst(bool $surnameFirst): Parser
    {
        $this->surnameFirst = $surnameFirst;

        return $this;
    }
}
