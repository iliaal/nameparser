<?php

namespace Iliaal\NameParser;

use Iliaal\NameParser\Part\AbstractPart;
use Iliaal\NameParser\Part\Firstname;
use Iliaal\NameParser\Part\GivenNamePart;
use Iliaal\NameParser\Part\Ignored;
use Iliaal\NameParser\Part\Initial;
use Iliaal\NameParser\Part\Lastname;
use Iliaal\NameParser\Part\LastnamePrefix;
use Iliaal\NameParser\Part\Middlename;
use Iliaal\NameParser\Part\MiddlenamePrefix;
use Iliaal\NameParser\Part\Nickname;
use Iliaal\NameParser\Part\Salutation;
use Iliaal\NameParser\Part\SalutationConnector;
use Iliaal\NameParser\Part\Suffix;

class Name
{
    private const string PARTS_NAMESPACE = 'Iliaal\NameParser\Part';

    /**
     * @var array<string, class-string<AbstractPart>>
     */
    private const array TYPE_MAP = [
        'Firstname' => Firstname::class,
        'GivenNamePart' => GivenNamePart::class,
        'Initial' => Initial::class,
        'Lastname' => Lastname::class,
        'LastnamePrefix' => LastnamePrefix::class,
        'Middlename' => Middlename::class,
        'Nickname' => Nickname::class,
        'Salutation' => Salutation::class,
        'Suffix' => Suffix::class,
    ];

    private const array EXPORT_KEYS = [
        Salutation::class => 'salutation',
        SalutationConnector::class => 'salutation',
        Firstname::class => 'firstname',
        Initial::class => 'initials',
        Middlename::class => 'middlename',
        MiddlenamePrefix::class => 'middlename',
        LastnamePrefix::class => 'lastname_prefix',
        Lastname::class => 'lastname',
        Suffix::class => 'suffix',
        Nickname::class => 'nickname',
        Ignored::class => '',
    ];

    /**
     * @var array<int, AbstractPart|string> the parts that make up this name
     */
    protected array $parts = [];

    /**
     * Retain original casing for confidence assessment.
     */
    protected ?string $source = null;

    /**
     * @var array<int|string, string>|null
     */
    protected ?array $confidenceSuffixes = null;

    /**
     * @var array<int|string, string>|null
     */
    protected ?array $confidenceSalutations = null;

    /**
     * @var list<string>|null
     */
    protected ?array $confidenceTokens = null;

    /**
     * @var array<string, string>|null
     */
    protected ?array $confidenceNicknameDelimiters = null;

    protected ?string $confidenceWhitespace = null;

    /**
     * @var array<string, string>|null
     */
    protected ?array $confidenceConnectors = null;

    /**
     * Raw strings remain in getParts(); getters and export() only read AbstractPart instances.
     *
     * @param  array<int, AbstractPart|string>|null  $parts
     * @param  array<int|string, string>|null  $confidenceSuffixes
     * @param  array<int|string, string>|null  $confidenceSalutations
     * @param  array<string, string>|null  $confidenceNicknameDelimiters
     * @param  array<string, string>|null  $confidenceConnectors
     *
     * @throws \InvalidArgumentException when the whitespace set is not valid UTF-8
     */
    public function __construct(
        ?array $parts = null,
        ?array $confidenceSuffixes = null,
        ?array $confidenceSalutations = null,
        ?array $confidenceNicknameDelimiters = null,
        ?string $confidenceWhitespace = null,
        ?array $confidenceConnectors = null,
    ) {
        if ($confidenceWhitespace !== null) {
            Text::assertValidWhitespace($confidenceWhitespace);
        }

        $this->confidenceSuffixes = $confidenceSuffixes;
        $this->confidenceSalutations = $confidenceSalutations;
        $this->confidenceNicknameDelimiters = $confidenceNicknameDelimiters;
        $this->confidenceWhitespace = $confidenceWhitespace;
        $this->confidenceConnectors = $confidenceConnectors;

        if ($parts !== null) {
            $this->setParts($parts);
        }
    }

    /**
     * display form only: it drops the comma structure and may not re-parse to
     * the same fields (e.g. a surname-plus-credential row)
     */
    public function __toString(): string
    {
        return implode(' ', $this->getAll(true));
    }

    /**
     * set the parts this name consists of
     *
     * raw string parts are retained in getParts() but ignored by every getter
     * and by export().
     *
     * @param  array<int, AbstractPart|string>  $parts
     * @return $this
     */
    public function setParts(array $parts): Name
    {
        $this->parts = $parts;

        return $this;
    }

    /**
     * @return array<int, AbstractPart|string>
     */
    public function getParts(): array
    {
        return $this->parts;
    }

    /**
     * record the normalized input this name was parsed from
     *
     * @param  list<string>|null  $confidenceTokens
     * @return $this
     */
    public function setSource(string $source, ?array $confidenceTokens = null): Name
    {
        $this->source = $source;
        $this->confidenceTokens = $confidenceTokens;

        return $this;
    }

    /**
     * the normalized input this name was parsed from, or null when none was
     * recorded (e.g. a manually constructed Name)
     */
    public function getSource(): ?string
    {
        return $this->source;
    }

    /**
     * record the parser nickname-delimiter configuration, so getConfidence()
     * decorates exactly like the parse did
     *
     * @param  array<string, string>|null  $delimiters
     * @return $this
     */
    public function setConfidenceNicknameDelimiters(?array $delimiters): Name
    {
        $this->confidenceNicknameDelimiters = $delimiters;

        return $this;
    }

    /**
     * the stored parser nickname-delimiter configuration, or null when none
     * was recorded (getConfidence() then uses defaults)
     *
     * @return array<string, string>|null
     */
    public function getConfidenceNicknameDelimiters(): ?array
    {
        return $this->confidenceNicknameDelimiters;
    }

    /**
     * record the parser whitespace configuration, so getConfidence() splits
     * exactly like the parse did
     *
     * @return $this
     *
     * @throws \InvalidArgumentException when the set is not valid UTF-8
     */
    public function setConfidenceWhitespace(?string $whitespace): Name
    {
        if ($whitespace !== null) {
            Text::assertValidWhitespace($whitespace);
        }

        $this->confidenceWhitespace = $whitespace;

        return $this;
    }

    /**
     * the stored parser whitespace configuration, or null when none was
     * recorded (getConfidence() then uses defaults)
     */
    public function getConfidenceWhitespace(): ?string
    {
        return $this->confidenceWhitespace;
    }

    /**
     * advisory confidence signal for this parse, derived from the input and
     * nickname-delimiter/whitespace/connector configuration the parser saw. Read-only;
     * parse() is unaffected.
     *
     * Editing parts does not replace the saved source or token snapshot. Without
     * a source, a manually constructed Name falls back to its rendered string,
     * still honoring its supplied confidence configuration. Rendering can change
     * casing and lose comma structure; parse via Parser when the
     * original input's ambiguity matters.
     *
     * @return array{ambiguous: bool, notes: list<string>}
     */
    public function getConfidence(): array
    {
        return Confidence::assess(
            $this->source ?? $this->__toString(),
            $this->confidenceSuffixes,
            $this->confidenceSalutations,
            $this->confidenceTokens,
            $this->confidenceNicknameDelimiters,
            $this->confidenceWhitespace,
            $this->confidenceConnectors,
        );
    }

    /**
     * @return array<string, string>|null
     */
    private function groupBuiltInParts(bool $includeExtraFields): ?array
    {
        // Use the ordinary getters for custom parts, whose normalization may
        // be overridden. Check every part before calling normalize() on any.
        foreach ($this->parts as $part) {
            if ($part instanceof AbstractPart && ! isset(self::EXPORT_KEYS[$part::class])) {
                return null;
            }
        }

        $groups = [];
        foreach ($this->parts as $part) {
            if (! $part instanceof AbstractPart) {
                continue;
            }

            $key = self::EXPORT_KEYS[$part::class];
            if ($key === '' || ($value = $part->normalize()) === '') {
                continue;
            }

            if ($key === 'lastname_prefix') {
                if (isset($groups['lastname'])) {
                    $groups['lastname'] .= ' ' . $value;
                } else {
                    $groups['lastname'] = $value;
                }
                if (! $includeExtraFields) {
                    continue;
                }
            }

            if (isset($groups[$key])) {
                $groups[$key] .= ' ' . $value;
            } else {
                $groups[$key] = $value;
            }
            if ($includeExtraFields && $part instanceof GivenNamePart) {
                if (isset($groups['given_name'])) {
                    $groups['given_name'] .= ' ' . $value;
                } else {
                    $groups['given_name'] = $value;
                }
            }
        }

        return $groups;
    }

    /**
     * @return array{salutation: string, firstname: string, initials: string, middlename: string, lastname_prefix: string, lastname: string, suffix: string, nickname: string, given_name: string, full_name: string}|null
     */
    private function exportBuiltInParts(): ?array
    {
        $groups = $this->groupBuiltInParts(true);
        if ($groups === null) {
            return null;
        }

        $given = $groups['given_name'] ?? '';
        $last = $groups['lastname'] ?? '';

        return [
            'salutation' => $groups['salutation'] ?? '',
            'firstname' => $groups['firstname'] ?? '',
            'initials' => $groups['initials'] ?? '',
            'middlename' => $groups['middlename'] ?? '',
            'lastname_prefix' => $groups['lastname_prefix'] ?? '',
            'lastname' => $last,
            'suffix' => $groups['suffix'] ?? '',
            'nickname' => $groups['nickname'] ?? '',
            'given_name' => $given,
            'full_name' => $given === '' || $last === '' ? $given . $last : $given . ' ' . $last,
        ];
    }

    /**
     * every part under a stable key set, with an empty string when the part is
     * absent. Unlike getAll(), no key is ever omitted.
     *
     * `lastname` already contains any prefix; `lastname_prefix` is a
     * convenience extract, not a component to prepend.
     *
     * @return array{salutation: string, firstname: string, initials: string, middlename: string, lastname_prefix: string, lastname: string, suffix: string, nickname: string, given_name: string, full_name: string}
     */
    public function toArray(): array
    {
        if (static::class === self::class && ($fields = $this->exportBuiltInParts()) !== null) {
            return $fields;
        }

        return [
            'salutation' => $this->getSalutation(),
            'firstname' => $this->getFirstname(),
            'initials' => $this->getInitials(),
            'middlename' => $this->getMiddlename(),
            'lastname_prefix' => $this->getLastnamePrefix(),
            'lastname' => $this->getLastname(),
            'suffix' => $this->getSuffix(),
            'nickname' => $this->getNickname(),
            'given_name' => $this->getGivenName(),
            'full_name' => $this->getFullName(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function getAll(bool $format = false): array
    {
        if (static::class === self::class && ($groups = $this->groupBuiltInParts(false)) !== null) {
            $all = [];
            if (isset($groups['salutation'])) {
                $all['salutation'] = $groups['salutation'];
            }
            if (isset($groups['firstname'])) {
                $all['firstname'] = $groups['firstname'];
            }
            if (isset($groups['nickname'])) {
                $all['nickname'] = $format ? '(' . $groups['nickname'] . ')' : $groups['nickname'];
            }
            if (isset($groups['middlename'])) {
                $all['middlename'] = $groups['middlename'];
            }
            if (isset($groups['initials'])) {
                $all['initials'] = $groups['initials'];
            }
            if (isset($groups['lastname'])) {
                $all['lastname'] = $groups['lastname'];
            }
            if (isset($groups['suffix'])) {
                $all['suffix'] = $groups['suffix'];
            }

            return $all;
        }

        return array_filter(
            [
                'salutation' => $this->getSalutation(),
                'firstname' => $this->getFirstname(),
                'nickname' => $this->getNickname($format),
                'middlename' => $this->getMiddlename(),
                'initials' => $this->getInitials(),
                'lastname' => $this->getLastname(),
                'suffix' => $this->getSuffix(),
            ],
            static fn(string $value): bool => $value !== '',
        );
    }

    /**
     * get the given name (first name, middle names and initials)
     * in the order they were entered while still applying normalisation
     */
    public function getGivenName(): string
    {
        return $this->export('GivenNamePart');
    }

    /**
     * get the given name followed by the last name (including any prefixes)
     *
     * display form only, like __toString()
     */
    public function getFullName(): string
    {
        $given = $this->getGivenName();
        $last = $this->getLastname();
        if ($given === '') {
            return $last;
        }

        return $last === '' ? $given : $given . ' ' . $last;
    }

    public function getFirstname(): string
    {
        return $this->export('Firstname');
    }

    public function getLastname(bool $pure = false): string
    {
        return $this->export('Lastname', $pure);
    }

    public function getLastnamePrefix(): string
    {
        return $this->export('LastnamePrefix');
    }

    public function getInitials(): string
    {
        return $this->export('Initial');
    }

    public function getSuffix(): string
    {
        return $this->export('Suffix');
    }

    public function getSalutation(): string
    {
        return $this->export('Salutation');
    }

    /**
     * the honorific split into one entry per person addressed, for callers with
     * a single prefix field per contact: "Mr. and Mrs. Brad Smith" gives
     * ['Mr.', 'Mrs.']. Stacked titles for one person stay together
     * ("Rev. Dr John Doe" gives ['Rev. Dr.']), and a name with no honorific
     * gives an empty list, so read the first entry as `[0] ?? ''`. Joining the
     * entries with " and " reproduces getSalutation() only under the default
     * English connectors; a ConnectorsInterface language renders its own join
     * word ("Herr und Frau").
     *
     * @return list<string>
     */
    public function getSalutations(): array
    {
        $salutations = [];

        foreach ($this->getSalutationGroups() as $group) {
            if (count($group) === 1) {
                $salutations[] = $group[0]->normalize();

                continue;
            }

            $values = [];
            foreach ($group as $part) {
                $values[] = $part->normalize();
            }

            $salutations[] = implode(' ', $values);
        }

        return $salutations;
    }

    /**
     * the second person a joint honorific addresses ("Mr. and Mrs. Brad Smith"
     * gives Mrs. Smith), or null when the honorific covers one person. The
     * partner shares the surname but has no given name of her own, since the
     * parsed first name belongs to the person actually named.
     *
     * Returns a Name so the caller decides between "Mrs. Smith" and
     * "Mrs. Brad Smith". Titles beyond the second addressee are not reachable.
     * A parsed name's partner retains its source and confidence tokens, so its
     * confidence describes the original input, not just the partner's display.
     */
    public function getPartner(): ?Name
    {
        $groups = $this->getSalutationGroups();

        if (count($groups) < 2) {
            return null;
        }

        $parts = [];

        foreach ($groups[1] as $salutation) {
            $parts[] = clone $salutation;
        }

        // LastnamePrefix inherits Lastname, so surname particles are included.
        foreach ($this->parts as $part) {
            if ($part instanceof Lastname) {
                $parts[] = clone $part;
            }
        }

        $partner = new Name(
            $parts,
            $this->confidenceSuffixes,
            $this->confidenceSalutations,
            $this->confidenceNicknameDelimiters,
            $this->confidenceWhitespace,
            $this->confidenceConnectors,
        );

        // Preserve confidence provenance; manually constructed names keep their fallback.
        if ($this->source !== null || $this->confidenceTokens !== null) {
            $partner->setSource($this->source ?? (string) $this, $this->confidenceTokens);
        }

        return $partner;
    }

    /**
     * Group at connector boundaries, omitting empty parts and groups.
     *
     * @return list<list<Salutation>>
     */
    private function getSalutationGroups(): array
    {
        $groups = [];
        $current = [];

        foreach ($this->parts as $part) {
            if (!$part instanceof Salutation) {
                continue;
            }

            if ($part instanceof SalutationConnector) {
                if ($current !== []) {
                    $groups[] = $current;
                    $current = [];
                }

                continue;
            }

            if ($part->normalize() !== '') {
                $current[] = $part;
            }
        }

        if ($current !== []) {
            $groups[] = $current;
        }

        return $groups;
    }

    /**
     * whether the honorific covers two people ("Mr. and Mrs. Brad Smith"). The
     * parsed given and family name belong to the person actually named; the
     * title alone implies the partner, so household imports should branch on
     * this rather than treat the row as one individual.
     *
     * Only a title-anchored form is detected. A bare "Brad and Jane Smith"
     * carries no honorific to attach the connector to and reports false.
     */
    public function isJoint(): bool
    {
        return count($this->getSalutationGroups()) >= 2;
    }

    public function getNickname(bool $wrap = false): string
    {
        $nickname = $this->export('Nickname');

        if ($wrap && $nickname !== '') {
            return '(' . $nickname . ')';
        }

        return $nickname;
    }

    public function getMiddlename(): string
    {
        return $this->export('Middlename');
    }

    protected function export(string $type, bool $strict = false): string
    {
        $matched = [];
        // Built-in, non-strict exports can resolve the part class once.
        // Subclasses still dispatch through their isType() override.
        $className = ! $strict && static::class === self::class ? (self::TYPE_MAP[$type] ?? null) : null;

        foreach ($this->parts as $part) {
            if ($className !== null ? $part instanceof $className : ($part instanceof AbstractPart && $this->isType($part, $type, $strict))) {
                $normalized = $part->normalize();
                if ($normalized !== '') {
                    $matched[] = $normalized;
                }
            }
        }

        return implode(' ', $matched);
    }

    protected function isType(AbstractPart $part, string $type, bool $strict = false): bool
    {
        $className = self::TYPE_MAP[$type] ?? self::PARTS_NAMESPACE . '\\' . $type;

        if ($strict) {
            if ($type === 'Lastname') {
                return $part instanceof Lastname && ! $part instanceof LastnamePrefix;
            }

            return $part::class === $className;
        }

        return $part instanceof $className;
    }
}
