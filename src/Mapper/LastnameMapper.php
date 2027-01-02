<?php

namespace Iliaal\NameParser\Mapper;

use Iliaal\NameParser\Part\AbstractPart;
use Iliaal\NameParser\Part\GivenNamePart;
use Iliaal\NameParser\Part\Ignored;
use Iliaal\NameParser\Part\Lastname;
use Iliaal\NameParser\Part\LastnamePrefix;
use Iliaal\NameParser\Part\Nickname;
use Iliaal\NameParser\Part\Salutation;
use Iliaal\NameParser\Part\Suffix;
use Iliaal\NameParser\Text;

/**
 * @phpstan-import-type PartArray from AbstractMapper
 */
class LastnameMapper extends AbstractMapper
{
    /**
     * Particle keys that don't double as a given name, unlike "Van" or "Della".
     */
    private const array SURNAME_ONLY_PREFIXES = [
        'mhic' => true,
        'ní' => true,
        "ni\u{0301}" => true,
        'ó' => true,
        "o\u{0301}" => true,
        'st' => true,
        'uí' => true,
        "ui\u{0301}" => true,
    ];

    /**
     * "S.T.", "S.T" and "Ó.", but not "St."; Text::key() drops the periods.
     */
    private const string DOTTED_INITIALS = '/\A(?:\p{L}\p{M}*\.)+(?:\p{L}\p{M}*)?\z/u';

    /**
     * @param  array<int|string, string>  $prefixes
     */
    public function __construct(
        protected array $prefixes,
        protected bool $matchSinglePart = false,
        protected bool $surnameOnly = false,
    ) {}

    public function matchesSinglePart(): bool
    {
        return $this->matchSinglePart;
    }

    public function isSurnameOnly(): bool
    {
        return $this->surnameOnly;
    }

    /**
     * @param  PartArray  $parts
     * @return PartArray
     */
    #[\Override]
    public function map(array $parts): array
    {
        $parts = $this->normalizeParts($parts);

        if (! $this->matchSinglePart && count($parts) < 2) {
            return $parts;
        }

        return $this->mapParts($parts);
    }

    /**
     * @param  PartArray  $parts
     * @return PartArray
     */
    protected function mapParts(array $parts): array
    {
        $k = $this->skipIgnoredParts($parts);
        if (! $this->matchSinglePart && $k < 1) {
            return $parts;
        }

        $k++;
        $remapIgnored = true;

        while (--$k >= 0) {
            $part = $parts[$k];

            // Bind across nicknames inside compound surnames.
            if ($part instanceof Nickname) {
                continue;
            }

            // The comma already marks every remaining word as surname.
            if ($this->surnameOnly && $part instanceof Ignored) {
                continue;
            }

            if ($part instanceof AbstractPart) {
                break;
            }

            // "- Smith" has no word before the dash, but "Smith - Jones, Anna" does.
            if (Text::isDash($part) && ! ($this->surnameOnly && $this->hasWordBefore($parts, $k))) {
                break;
            }

            if ($this->isFollowedByLastnamePart($parts, $k)) {
                if ($mapped = $this->mapAsPrefixIfPossible($parts, $k)) {
                    $parts[$k] = $mapped;

                    continue;
                }

                if ($this->shouldStopMapping($parts, $k)) {
                    break;
                }
            }

            $parts[$k] = new Lastname($part);
            $remapIgnored = false;
        }

        if ($remapIgnored) {
            $parts = $this->remapIgnored($parts);
        }

        return $parts;
    }

    /**
     * @param  PartArray  $parts
     */
    private function hasWordBefore(array $parts, int $index): bool
    {
        while (--$index >= 0) {
            $part = $parts[$index];
            if (is_string($part) && ! Text::isDash($part)) {
                return true;
            }

            // A title before the dash is not part of the surname.
            if ($part instanceof Salutation) {
                break;
            }
        }

        return false;
    }

    /**
     * @param  PartArray  $parts
     */
    private function mapAsPrefixIfPossible(array $parts, int $k): ?Lastname
    {
        $part = $parts[$k];

        if (! is_string($part)) {
            return null;
        }

        // "V.A.N. 't Hoff" has initials, although key() reads them as "van".
        if (preg_match(self::DOTTED_INITIALS, $part) === 1 && $this->isBeforeArticle($parts, $k)) {
            return null;
        }

        if ($this->isApplicablePrefix($parts, $k)) {
            return new LastnamePrefix($part, $this->prefixes[$this->particleKey($part) ?? $this->getKey($part)]);
        }

        $article = $this->skipNicknameParts($parts, $k + 1);
        $next = $parts[$article];
        if ($next instanceof LastnamePrefix && $this->particleKey($next->getValue()) === "'t") {
            $key = $this->getKey($part);
            $surname = $parts[$this->skipNicknameParts($parts, $article + 1)];
            if (Text::isPrepositionBeforeArticle($part, $surname instanceof AbstractPart ? $surname->getValue() : $surname, $key)) {
                return new LastnamePrefix($part, $key);
            }
        }

        if ($this->isCombinedWithPrefix($part)) {
            return new Lastname($part);
        }

        return null;
    }

    /**
     * Whether "'t" or "van't" is among the particles that follow.
     *
     * @param  PartArray  $parts
     */
    private function isBeforeArticle(array $parts, int $k): bool
    {
        while (($next = $parts[$k = $this->skipNicknameParts($parts, $k + 1)]) instanceof LastnamePrefix) {
            if (in_array($this->particleKey($next->getValue()), ["'t", "van't"], true)) {
                return true;
            }
        }

        return false;
    }

    private function isCombinedWithPrefix(string $part): bool
    {
        $pos = strpos($part, '-');

        if ($pos === false) {
            return false;
        }

        return $this->isPrefix(substr($part, $pos + 1));
    }

    /**
     * @param  PartArray  $parts
     */
    protected function skipIgnoredParts(array $parts): int
    {
        $k = count($parts);

        while (--$k >= 0) {
            $part = $parts[$k];

            if ($this->isIgnoredPart($part)) {
                continue;
            }

            // Skip trailing punctuation placeholders; ordinary ASCII names avoid the regex.
            if (is_string($part)
                && ($part === '' || ! str_contains('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz', $part[0]))
                && preg_match('/[\p{L}\p{N}]/u', $part) !== 1) {
                continue;
            }

            break;
        }

        return $k;
    }

    /**
     * Check whether an already-started surname should absorb more parts.
     *
     * @param  PartArray  $parts
     */
    protected function shouldStopMapping(array $parts, int $k): bool
    {
        if ($this->surnameOnly) {
            return false;
        }

        if ($k < 1) {
            return true;
        }

        $lastPart = $parts[$this->skipNicknameParts($parts, $k + 1)];

        if ($lastPart instanceof LastnamePrefix) {
            return true;
        }

        if (! $lastPart instanceof AbstractPart) {
            return false;
        }

        $length = Text::graphemeLengthUpTo($lastPart->getValue(), 3);

        return $length === 1 || $length >= 3;
    }

    protected function isIgnoredPart(AbstractPart|string $part): bool
    {
        return $part instanceof Suffix
            || $part instanceof Nickname
            || $part instanceof Salutation
            || $part instanceof Ignored;
    }

    /**
     * If no surname was found, reconsider the skipped parts.
     *
     * @param  PartArray  $parts
     * @return PartArray
     */
    protected function remapIgnored(array $parts): array
    {
        $k = count($parts);

        while (--$k >= 0) {
            $part = $parts[$k];

            if (! $this->isIgnoredPart($part)) {
                break;
            }

            // Titles, credentials, and connectors cannot become a missing surname.
            if ($part instanceof Suffix || $part instanceof Salutation || $part instanceof Ignored) {
                continue;
            }

            $parts[$k] = new Lastname($part);
        }

        return $parts;
    }

    /**
     * @param  PartArray  $parts
     */
    protected function isFollowedByLastnamePart(array $parts, int $index): bool
    {
        $next = $this->skipNicknameParts($parts, $index + 1);

        return isset($parts[$next]) && $parts[$next] instanceof Lastname;
    }

    /**
     * Prefer a firstname over a lone prefix unless surname-only context, an
     * adjacent prefix (ignoring nicknames) or a title before a word that reads
     * as a particle selects the surname interpretation.
     * This heuristic can absorb a given name such as Della in Della van Berg.
     *
     * @param  PartArray  $parts
     */
    protected function isApplicablePrefix(array $parts, int $index): bool
    {
        $part = $parts[$index];

        if (! is_string($part) || ! $this->isPrefix($part)) {
            return false;
        }

        // Nicknames do not interrupt the adjacent-particle surname heuristic.
        $next = $this->skipNicknameParts($parts, $index + 1);
        if (($parts[$next] ?? null) instanceof LastnamePrefix) {
            return true;
        }

        // The comma already identifies this segment as surname-only, and "'t" is never a given name.
        if ($this->surnameOnly || in_array($this->particleKey($part), ["'t", "van't"], true)) {
            return true;
        }

        if ($this->hasUnmappedPartsBefore($parts, $index)) {
            return true;
        }

        // InitialMapper may already have mapped the only given-name evidence.
        foreach ($parts as $k => $previous) {
            if ($k === $index) {
                break;
            }

            if ($previous instanceof GivenNamePart && $previous->normalize() !== '') {
                return true;
            }
        }

        // "Mr. de Vries" has no given name, but "Mr. Van Truong" does.
        $title = $this->findFirstMapped(Salutation::class, $parts);

        return $title !== false && $title < $index && $this->readsAsParticle($part, $parts[$next]);
    }

    /**
     * Lowercase before a capitalized surname marks a particle; in uniform case
     * only the surname-only keys do. Initials never do.
     */
    private function readsAsParticle(string $part, AbstractPart|string $surname): bool
    {
        if (preg_match(self::DOTTED_INITIALS, $part) === 1) {
            return false;
        }

        if (isset(self::SURNAME_ONLY_PREFIXES[$this->getKey($part)])) {
            return true;
        }

        $surname = $surname instanceof AbstractPart ? $surname->getValue() : $surname;

        return Text::isLowerCase($part) && Text::isCased($surname) && ! Text::isLowerCase($surname);
    }

    protected function isPrefix(string $word): bool
    {
        return $this->particleKey($word) !== null;
    }

    private function particleKey(string $word): ?string
    {
        return Text::particleKey($word, $this->prefixes, $this->getKey($word));
    }

    /**
     * @param  PartArray  $parts
     */
    protected function skipNicknameParts(array $parts, int $startIndex): int
    {
        $total = count($parts);

        for ($i = $startIndex; $i < $total; $i++) {
            if (! ($parts[$i] instanceof Nickname)) {
                return $i;
            }
        }

        return $total - 1;
    }
}
