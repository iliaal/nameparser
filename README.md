# iliaal/nameparser

[![CI](https://github.com/iliaal/nameparser/actions/workflows/ci.yml/badge.svg)](https://github.com/iliaal/nameparser/actions/workflows/ci.yml)
[![Latest Version](https://img.shields.io/packagist/v/iliaal/nameparser)](https://packagist.org/packages/iliaal/nameparser)
[![PHP Version](https://img.shields.io/packagist/php-v/iliaal/nameparser)](https://packagist.org/packages/iliaal/nameparser)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](https://opensource.org/licenses/MIT)
[![Follow @iliaa](https://img.shields.io/badge/Follow-@iliaa-000000?style=flat&logo=x&logoColor=white)](https://x.com/intent/follow?screen_name=iliaa)

Parse a string containing a full name into its parts (salutation, first name,
middle names, initials, last name with prefixes, suffix, nickname).

This is a fork of
[theiconic/name-parser](https://github.com/theiconic/name-parser) (dormant
since ~2020), built on the modernization in
[codebyzach/name-parser](https://github.com/CodeByZach/name-parser). It adds
casing- and credential-aware parsing and a confidence/ambiguity signal, and
targets PHP 8.3+.

## Why this fork

The upstream parser keys every token through `strtolower()` before matching it
against its salutation/suffix dictionaries, so it cannot tell an all-caps
credential from a same-spelled name. Two failure modes follow, both common in
professional and clinician name lists:

1. A trailing credential without a comma swallows the surname:
   `"Jane Doe DDS"` parsed to last name **"Dds"** (the real surname lost).
2. A short credential token that is also a real name is mis-stripped:
   the Vietnamese surname **"Do"** and given name **"Vi"** were consumed as the
   credentials DO / VI.

This fork fixes both and adds an advisory confidence pass for the ambiguous
cases.

### What changed

- An ambiguous token (`Do`, `Vi`, `Ma`, roman numerals, two-letter credentials)
  is a credential only when written ALL-CAPS (`DO`, `VI`). Title or lower case
  keeps it as a name part, and lowercase `vi` renders as `Vi`. People write
  credentials in caps and names in title case, so the original casing carries
  the signal that lowercasing discarded.
- A lone name-colliding token in a comma given-name segment stays a name unless
  its casing reads as a credential.
- `Confidence::assess()` flags input where a token matches a credential but the
  casing is uninformative (uniform-case input, or a lowercase token), so you can
  route it to manual review.
- The English dictionary includes DDS, DO, DVM, PsyD, LCSW, MSW, MBA, EMBA, Esq,
  roman numerals VI to X, `Hon.`, and more, inherited from the CodeByZach fork.
- Nursing and allied-health credentials (RN, NP, PharmD, APRN, PA-C, OTR/L, and
  30+ more), mined by frequency from the NPI registry, no longer leak into the
  first name.
- Dictionary credentials of two or more characters joined by slashes, hyphens,
  or en dashes (`"Jane Doe, MD/PhD"`, `"Jane Doe MD-PhD"`) are read like a single
  credential, under the same casing rule. A key containing a slash or hyphen can
  itself be joined, as in `OTR/L/PhD` or `PA-C-MBA`. Slash combinations of only
  `Do`, `Vi`, `Ma`, `Ba`, and `Lac` (`DO/MA`) are not read this way, since they
  may be surnames. Names are hyphenated too, so a join with a hyphen or en dash
  also needs one credential that is neither `Junior`, `Senior`, nor a key of
  `SuffixMapper::AMBIGUOUS_KEYS`: `"Jane PA-DO"` keeps `Pa-Do` as the surname.
- `Ph. D.`, `Psy. D.`, `Pharm. D.`, `R. Ph.`, and `L. Ac.` written with a space
  are read like `Ph.D.`, and `getSource()` returns the joined form. `Ph D` and
  `R Ph` need no periods. They are joined only at the end of the name or before a
  comma or another credential: `"John PH D Smith"` keeps the initials `P H D`.
  `M. D.` with a space may be two initials, so it is not joined; neither are the
  first two words of the input. A configured credential
  follows its rendered form: `EdD` also matches `Ed. D.`. A parser with custom
  mappers gets the text as typed.
- An opening `(` or quote with no matching close no longer swallows the surname
  (`"John (Bob Smith"` keeps `Smith`).
- A word of only dashes is not read as a first or middle name: `"John - Smith"`
  gives John Smith, and `"Smith, -"` only a last name. `getSource()` still has
  the dash, and `"Smith - Jones, Anna"` keeps `Smith - Jones` as the last name.
- A nickname in curly double quotes is read like one in straight quotes:
  `Robert “Bob” Smith` and `Robert „Bob“ Smith` both give nickname `Bob`. See
  [Configuration](#configuration) for when this applies.
- Uniform-uppercase input can't mark a token as initials, so a two-letter given
  name stays a name (`"JO ANDERSON"` keeps `Jo`, not `J` + initial `O`).
  Mixed-case combined initials still split (`"JM Walker"` to `J` `M` Walker).
- Everything after the first comma is the given-name segment, so a
  comma-separated middle name is kept (`"Smith, John, Robert"` keeps `Robert`)
  while trailing credentials are still stripped.
- Surname particles of one or two letters keep their place in the surname
  instead of becoming initials: Irish `"Éamon Ó Cuív"` keeps `Ó Cuív`, and
  capitalised continental particles (`"Jean DE Vries"`, `"Mary LE Blanc"`) no
  longer split into initials `D E` and `L E`. Irish `Ó`, `Ní`, `Nic`, `Uí`,
  `Ua`, and `Mhic` are in the default dictionary and render capitalised.
- The Dutch `'t` belongs to the surname: `"Jan van 't Hoff"` has last name
  `van 't Hoff`, and `"Sophie in 't Veld"` has `in 't Veld` (`aan`, `op`, and `uit`
  work the same way before `'t`). `van't` in one word is a particle too, and a
  curly apostrophe in these forms renders straight. `"'t Hooft"` on its own is a
  surname without a first name. A multi-word nickname in single quotes after the
  surname still pairs with the apostrophe of `'t`.
- After a title, a lowercase particle before a capitalised one-word surname stays
  in the surname: `"Mr. de Vries"` and `"Dhr. van Dijk"` have no first name, while
  `"Mr. Van Truong"` keeps `Van`. `St.`, `Ó`, `Ní`, `Uí`, and `Mhic` stay in the
  surname whatever their case (`"DR ST JOHN"`). `"MR DE VRIES"` and `"Mr. De Vries"`
  still give first name `De`, and initials such as `S.T.` in `"DR. S.T. PATEL"` stay
  the first name.
- `Dame`, `Lady`, `Lord`, `Pastor`, `Professor`, `Reverend`, and `Rt Hon` are in
  the default dictionary, so `"Lord Ashcroft"` reads as a title plus surname.
  `Rt Hon` also matches its abbreviated and article-led forms
  (`"Rt. Hon. Boris Johnson"`, `"The Rt Hon Boris Johnson"`). Several of these
  are also real surnames, so the confidence pass flags the bare two-token form.

- A title typed without the space after its period is still a title: `"Dr.John Smith"`,
  `"Prof.Dr.Hans Müller"`, and `"Smith, Dr.John"` read like the spaced form, and
  `getSource()` returns that form. This covers one-word titles at the start of the name
  or right after its first comma; `"Rt.Hon.Boris Johnson"`, `"Mr.&Mrs. Smith"`, and a title
  inside a nickname stay as typed. So do a configured credential (`"Jane Doe, Dr.PH"`)
  and an all-caps word after the comma of a mixed-case name (`"Jane Doe, DR.NAT"`).
  A parser with custom mappers gets the text as typed.

## Requirements

- PHP 8.3+ (CI tests PHP 8.3 through 8.6)
- `ext-mbstring`

## Installation

```bash
composer require iliaal/nameparser
```

### Migrating from The Iconic

Replace the `theiconic/name-parser` requirement with `iliaal/nameparser` in
`composer.json`, then update your Composer lockfile and installed dependencies.
The fork requires PHP 8.3+ and `ext-mbstring`; check the CLI and deployment runtimes.

Change application imports and fully qualified class names from
`TheIconic\NameParser` to `Iliaal\NameParser`, for example:

```diff
-use TheIconic\NameParser\Parser;
+use Iliaal\NameParser\Parser;
```

Re-run your application's name fixtures before upgrading: the casing and
credential rules intentionally change some parsed fields (see [What changed](#what-changed)).
This is not a promise of identical output for every input.

Review the fork's explicit exceptions when migrating:

- `LengthException` for parser or confidence [input limits](#parsing-limits),
  including supplied confidence-token budgets, or the fixed
  [combined-initial expansion ceiling](#configuration).
- `InvalidArgumentException` for invalid-UTF-8 whitespace configuration or a
  combined-initials limit outside 0 through 64 (including direct `InitialMapper`
  construction); see [Configuration](#configuration).
- `UnexpectedValueException` if internal PCRE control-character stripping fails
  during parsing or confidence assessment. Malformed UTF-8 name input is scrubbed
  first; it does not by itself trigger this exception (the input limits still apply).

## Usage

```php
use Iliaal\NameParser\Parser;

$parser = new Parser();
$name = $parser->parse('Dr. Jane A. Doe DDS');

$name->getSalutation();   // "Dr."
$name->getFirstname();    // "Jane"
$name->getInitials();     // "A."
$name->getLastname();     // "Doe"
$name->getSuffix();       // "DDS"
$name->getFullName();     // "Jane A. Doe"
```

`Name` also exposes `getMiddlename()`, `getNickname()`,
`getLastnamePrefix()`, `getGivenName()`, `getAll()`, `toArray()`,
`getSalutations()`, `isJoint()`, `getPartner()`, `getConfidence()`, and `getSource()`. `getLastname(true)` returns the surname
without any particle prefix; the default `getLastname()` already includes
prefixes.

### Structured output

`toArray()` returns every part under a fixed key set, with an empty string for
any part that is absent. Unlike `getAll()`, which omits empty parts, it needs no
existence checks:

```php
$parser->parse('Dr. Jane A. Doe DDS')->toArray();
// [
//   'salutation' => 'Dr.', 'firstname' => 'Jane', 'initials' => 'A.',
//   'middlename' => '', 'lastname_prefix' => '', 'lastname' => 'Doe',
//   'suffix' => 'DDS', 'nickname' => '', 'given_name' => 'Jane A.',
//   'full_name' => 'Jane A. Doe',
// ]
```

`lastname` already includes any particle prefix (`de la Torre`);
`lastname_prefix` is a convenience extract, not a component to prepend.

### Editing parsed parts

`getParts()` returns the part objects used by the `Name`. Calling `setValue()`
on an ordinary name part updates its normalized output, even after a getter has
cached it: changing a `Lastname` from `smith` to `jones` changes `getLastname()`
from `Smith` to `Jones`. Initials also normalize their current value.

Salutations, suffixes, and surname/middle-name prefixes keep the rendered form
supplied at construction. Their `setValue()` changes only `getValue()`, so a
suffix constructed from `md` with rendered form `MD` still renders `MD` after
changing its raw value. Replace these objects through `Name::setParts()` when
changing their rendered form. Editing parts does not update `getSource()` or
rerun parsing; parse a revised input string when you need a new interpretation.

### Joint names

An honorific can cover two people. The parser still returns one `Name`, and the
given and family name belong to the person actually named, so `isJoint()` tells
you when the row implies a second contact:

```php
$name = $parser->parse('Mr. and Mrs. Brad Smith');

$name->isJoint();         // true
$name->getSalutation();   // "Mr. and Mrs."
$name->getSalutations();  // ['Mr.', 'Mrs.']
$name->getFirstname();    // "Brad"
$name->getLastname();     // "Smith"
```

`getSalutation()` renders the honorific the input carried. `getSalutations()`
splits it one entry per person, for a contact record that holds a single prefix:

```php
$salutations  = $name->getSalutations();
$prefix       = $salutations[0] ?? '';                                    // "Mr."
$partnerTitle = $salutations[1] ?? '';                                    // "Mrs."
$partner      = $partnerTitle === '' ? '' : $partnerTitle . ' ' . $name->getLastname();
```

The partner shares the surname, not the given name. Stacked titles address one
person and stay in one entry (`Rev. Dr John Doe` gives `['Rev. Dr.']`), and a
name with no honorific gives an empty list. `Mr. & Mrs.` normalizes to the same
value as `Mr. and Mrs.`.

`getPartner()` returns that second person as a `Name`, so you can read the parts
you need instead of assembling them:

```php
$partner = $name->getPartner();     // Name, or null when isJoint() is false

$partner->getSalutation();          // "Mrs."
$partner->getLastname();            // "Smith"
$partner->getFirstname();           // "", Brad's given name is not hers
(string) $partner;                  // "Mrs. Smith"
```

A particle surname crosses over whole (`Mr. and Mrs. van der Berg` gives a
partner with `van der Berg`), while the given name, initials and any credential
stay with the person actually named.

Only the title-anchored form is detected. A bare `Brad and Jane Smith` has no
honorific for the connector to attach to and reports `isJoint() === false`.
Two people each given a name is the other undetected form:

```php
$name = $parser->parse('Mr. Andrew and Mrs Sally Smith');
$name->toArray();
// salutation "Mr.", firstname "Andrew", middlename "Sally", lastname "Smith"
```

The conjunction and the second title are kept out of every getter rather than
title-cased into a name, so `getMiddlename()` gives `Sally` and not
`And Mrs Sally`. The parser does not decide that Sally is a second person, so her
given name stays where it lands. Both tokens remain visible as `Ignored` parts in
`getParts()` if you want to recover the structure yourself:

```php
use Iliaal\NameParser\Part\Ignored;

$household = array_values(array_filter(
    $name->getParts(),
    static fn($part): bool => $part instanceof Ignored,
));
```

### Confidence / ambiguity

For batch imports where a wrong split is a data-integrity problem, check whether
the input was decidable from its casing, either as a standalone pre-check on a
raw string or on the parsed result.

```php
use Iliaal\NameParser\Confidence;

// pre-check, before parsing (default English ambiguous-key set)
$result = Confidence::assess('NGUYEN, VI');
// ['ambiguous' => true, 'notes' => ["'VI' could be a name or a credential; input casing is uniform"]]

// or read it off the parse; uses the parser's tokens and dictionaries
$result = $parser->parse('NGUYEN, VI')->getConfidence();

if ($result['ambiguous']) {
    // queue the row for manual review instead of trusting the parse
}
```

`getConfidence()` is read-only and does not change what `parse()` returns. A
mixed-case input like `"Nguyen, Vi"` stays unflagged; the title-case `Vi`
resolves to the given name.

Editing a parsed `Name` through its parts or `setParts()` does not update the
saved source or confidence tokens. `getConfidence()` still assesses that
original input, and `getPartner()` carries the same confidence provenance.
Parse a revised input string when you need confidence for an edited name.

A manually constructed `Name` without `setSource()` assesses its rendered
`(string) $name` instead. Rendering can change casing and lose comma
structure, so it can give a different confidence result from the original
input. Supplied confidence dictionaries, nickname delimiters, whitespace and
connectors are still honored; manual construction does not force defaults.
`setSource($source, $tokens)` replaces the stored source and token snapshot.
Omitting `$tokens` clears any previous snapshot and tokenizes the new source
when confidence is requested.

Parsed confidence is not an encoding-validity check. `parse()` scrubs malformed
UTF-8 before saving the normalized source, so `getConfidence()` cannot report
bytes that were replaced or removed. For example,
`Confidence::assess("John Smith\xFF")` flags `input is not valid UTF-8`, but
parsing that input and calling `getConfidence()` returns no ambiguity notes.
Other name/credential ambiguity is still assessed after scrubbing.
When malformed input must trigger review, check
`mb_check_encoding($input, 'UTF-8')` before parsing, or call
`Confidence::assess($input)` on the raw input. The latter still enforces the
[input limits](#parsing-limits), including the size after UTF-8 substitution,
and can throw instead of returning a confidence result. The replacement or
removal behavior follows `mb_substitute_character()`, as described there.

A suffix, nickname, or empty trailing comma does not settle a two-part
salutation collision: `"Lord Ashcroft MD"`, `"Lord Ashcroft (Bob)"`, and
`"Lord Ashcroft,"` are still flagged. An unattributed honorific connector in
the comma tail does not supply a name either: `"Lord Ashcroft, and"` and
`"Lord Ashcroft, and Rev."` remain ambiguous, but `"Lord Ashcroft, and Lady"`
retains the name-colliding `Lady` as a given name. A structural comma with
name-bearing content on both sides, as in `"Lord, Ashcroft"`, resolves it.

For a non-default language set, standalone `Confidence::assess($string)` still
uses the English salutation/connector scope and the full ambiguous-suffix table.
`Name::getConfidence()` uses the parser's configured suffixes, salutations, connectors, and
token boundaries, including custom whitespace rules, so prefer it when you need
confidence for an actual parse. Standalone callers can scope the
dictionaries with `Confidence::assess($string, $parser->getSuffixes(),
$parser->getSalutations(), connectors: $parser->getConnectors())`; standalone tokenization still splits on whitespace
and commas.

Disambiguation keys off casing, so both all-caps legacy data and all-lowercase
input are ambiguous to the confidence pass. The parser treats an ambiguous
ALL-CAPS trailing token as a credential, but keeps the lowercase form as a name
part and normalizes its casing:

- Under uniform uppercase, Confidence flags a token only when it is name-leaning
  (`Do`, `Vi`, `Ma`, `Ba`, `Lac`) or a Census surname collision (`II`, `III`,
  `IV`, `MBA`). Credentials that are not also names (`RN`, `PT`, `OD`, and other
  roman numerals such as `VII`) stay unflagged to keep review volume manageable
  on all-caps datasets.
- All-lowercase input flags any credential collision. The parser keeps a
  lowercase token as a name part, so a real lowercase credential there would be
  a wrong split worth routing to review.

### Languages

`new Parser()` uses the English dictionary. Passing languages **replaces** that
list entirely (salutations, suffixes, and surname particles), it does not merge
onto English. `new Parser([new German()])` gives German honorifics and ordinals
only, not English professional credentials or English particles such as `van`.

Compose dictionaries when you need both:

```php
use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Language\German;

$parser = new Parser([new English(), new German()]);
```

Dictionary keys merge in constructor order, and the first language wins on
collisions. With English first, `Fr.` resolves to `Fr.`. With German first, it
resolves to `Frau`.

A language can also contribute joint-honorific connectors by implementing
`ConnectorsInterface`: the bundled German adds `und`, so `Herr und Frau
Schmidt` parses as a joint name with `isJoint()` true. The English `and` and
`&` connectors always stay available regardless of the language set.

### Configuration

Fluent setters on `Parser`:

- `setSurnameFirst(true)` opts into first-token surname order for space-separated
  names (`Mao Zedong` → last `Mao`); see [Surname-first input](#surname-first-input)
  for comma handling and multi-token surnames. Romanized order cannot be auto-detected.
- `setNicknameDelimiters(['<<' => '>>'])` **replaces** the default pairs
  (`()[]{}<>` and quotes). An empty array restores the defaults; it does not
  disable nicknames. A nonempty array does not fall back to the defaults,
  even if all its pairs are ignored. The parser uses the first 32 valid pairs
  in insertion order. Each opener and closer must be nonempty, valid UTF-8,
  and at most 64 bytes. Pairs containing commas, whitespace, or Unicode
  control or format characters are ignored. `getNicknameDelimiters()` returns
  the configured pairs before filtering (or the defaults for an empty array).
  While the straight pair `"` is configured, a pair of curly double quotes
  (U+201C to U+201F) around a nickname is rewritten to straight quotes before
  parsing, and `getSource()` returns the rewritten text. Each quote of the pair
  must touch a space, comma, bracket, straight single quote or the edge of the
  name on its outer side, with no straight double quote between them. A
  complete custom wrapper directly enclosing a curly pair at token boundaries
  also works, such as `«“Bob”»` with a configured `«` / `»` pair. Curly
  single quotes are not rewritten, since `’` is also an apostrophe. Nothing is
  rewritten when a configured pair contains a curly double quote, or on a parser
  with custom mappers.
- `setWhitespace($chars)` sets the characters collapsed to spaces (see
  [Parsing limits](#parsing-limits)). A whitespace set that is not valid UTF-8
  throws `InvalidArgumentException`; write a no-break space as `"\u{00A0}"`,
  not the raw byte `"\xA0"`.
- `setMaxSalutationIndex($n)` sets how far the salutation mapper scans. The
  default `0`, like any negative value, accepts only a leading run of titles,
  optionally after a leading `The`: `Francis Mr` has no salutation and
  `John Lord Smith Jr` keeps `Lord` as its middle name. The default also caps
  the scan at one step fewer than the name has tokens, but at least one step,
  so when every token is a title the last one stays a name: `Mr. Dr.` gets
  salutation `Mr.` and last name `Dr.`. A lone `Mr.` still gets salutation
  `Mr.`, and `Rt Hon Dr.` gets `Rt Hon. Dr.` because its three tokens take
  two steps (see below). A positive `$n` stops
  the scan after `$n` steps and also promotes a title that follows a name
  token: with `2`, `Francis Mr` gets salutation `Mr.` and `John Lord Smith Jr`
  gets `Lord`. Each token, title or not, is one step, except that a multi-word
  title such as `Rt Hon` is one step and a connector such as `and` between two
  titles is none. So with `1`, `Mr. Mrs. Smith` keeps only `Mr.` and `Mrs.`
  becomes the first name, `Rt Hon John Smith` keeps `Rt Hon.`, and
  `The Rev. Mark Williams` gets no salutation because the leading `The` uses
  the only step. With `2`, `Rt Hon Dr. John Smith` gets `Rt Hon. Dr.` and
  `Mr. and Mrs. Smith` gets `Mr. and Mrs.`.
- `setMaxCombinedInitials($limit)` accepts 0 through 64. Values outside that
  range throw `InvalidArgumentException`; combined-token expansion is also
  capped at 131,072 expanded initial parts per parse and throws
  `LengthException` above that expansion ceiling.
- `setMappers([...])` replaces the single-segment (Western, no-comma) pipeline
  only. Structural comma forms and successful surname-first splits use dedicated
  sub-parsers built from the language dictionaries, bypassing this list. With
  `setSurnameFirst(true)`, unsplit no-comma input still uses the configured
  pipeline: for example, `Kim` or `Dr. Kim` has fewer than two tokens after
  leading salutations. Pass `[]` to restore the default pipeline.

### Surname-first input

`setSurnameFirst(true)` takes the first token after any recognized leading
salutation as the surname when at least two tokens remain. It does not infer
multi-token surnames: `van Gogh Vincent` gives last name `Van`, first name `Gogh`,
and middle name `Vincent`. Use an explicit given-name segment for those surnames:

```php
$parser = (new Parser())->setSurnameFirst(true);
$name = $parser->parse('van Gogh, Vincent');
$name->getLastname();   // "van Gogh"
$name->getFirstname();  // "Vincent"
```

A comma takes precedence when its tail supplies a given name, as above. An
empty tail (`Kim Jong Un,`) or credential-only tail (`Kim Jong Un, MD`) still
uses first-token surname order, giving last name `Kim`, first name `Jong`, and
middle name `Un`; the latter also keeps suffix `MD`. Merely appending a comma
or credential does not establish a multi-token surname boundary.

When fewer than two tokens remain after leading salutations, this split is not
applied and ordinary mapping decides the fields: `Kim` stays a first name,
while `Dr. Kim` has salutation `Dr.` and last name `Kim`. These examples use
the default pipeline. For no-comma input, this fallback honors a custom
`setMappers()` list; structural comma forms still use the dedicated sub-parsers.

### Comparing two names

`Iliaal\NameParser\Comparison\NameComparator` compares two person names and
returns an `Agreement` together with the `Reason` list explaining why.

With parsed `Name` objects:

```php
use Iliaal\NameParser\Comparison\NameComparator;
use Iliaal\NameParser\Comparison\NameParts;
use Iliaal\NameParser\Comparison\Reason;
use Iliaal\NameParser\Parser;

$parser = new Parser();
$comparator = new NameComparator([['Bob', 'Robert']]);

$result = $comparator->compare(
    NameParts::fromName($parser->parse('Bob Miller')),
    NameParts::fromName($parser->parse('MILLER, ROBERT LEE')),
);

$result->agreement;                      // Agreement::Same
$result->has(Reason::Nickname);          // true
$result->has(Reason::MiddleMissing);     // true
```

With separate parts already on hand:

```php
$result = $comparator->compare(
    new NameParts(given: 'R.', surname: 'Miller', suffix: 'Jr.'),
    new NameParts(given: 'Robert', surname: 'Miller', middle: 'Lee', suffix: 'II'),
);

$result->agreement; // Agreement::Possible
$result->reasons;   // [Reason::FirstInitial, Reason::MiddleMissing, Reason::Suffix]
```

Every comparison returns one of four `Agreement` values:

- `Agreement::Same` (`'same'`): the two names agree (for example, exact match,
  case/accent folding, a listed nickname pair, a missing middle name or suffix,
  or reordered compound surnames).
- `Agreement::Possible` (`'possible'`): the names might belong to the same
  person and should be checked by a human (for example, a first initial, a
  partial surname, a spelling difference, `Jr` against `II`, or words placed in
  different fields).
- `Agreement::Different` (`'different'`): the names contradict each other;
  `$result->reasons` lists only the contradicting reasons.
- `Agreement::Unknown` (`'unknown'`): the names could not be compared (invalid
  UTF-8 or a part over 1,024 bytes, a missing first name or surname, or no
  writing script in common).

| Reason | Value | Meaning |
|---|---|---|
| `Reason::Nickname` | `nickname` | First or middle names matched through a supplied nickname pair or a nickname field. |
| `Reason::FirstInitial` | `first_initial` | One first name is an initial of the other. |
| `Reason::MiddleInitial` | `middle_initial` | A middle name matched an initial on the other side. |
| `Reason::MiddleMissing` | `middle_missing` | One side has no middle name, or extra middle words were left over. |
| `Reason::MiddleName` | `middle_name` | Middle names contradict each other or appear in a different order. |
| `Reason::KnownByMiddleName` | `known_by_middle_name` | One side's first name appears as a middle name on the other side. |
| `Reason::FirstName` | `first_name` | First names do not match. |
| `Reason::Surname` | `surname` | Surnames do not match. |
| `Reason::SurnamePart` | `surname_part` | One surname's words are all contained in the other surname. |
| `Reason::SurnameOrder` | `surname_order` | Both surnames have the same words in a different order. |
| `Reason::WordPlacement` | `word_placement` | Both names contain the same words overall, placed in different fields. |
| `Reason::Spelling` | `spelling` | Words of five or more letters are within edit distance (optimal string alignment), or short given names differ by one added letter or by `c`/`k`, `i`/`y` or `s`/`z` (`Jon` and `John`, `Eric` and `Erik`). An added final `a` or `e` (`Paul` and `Paula`) does not count. |
| `Reason::Suffix` | `suffix` | Generational suffixes differ (`Jr` vs `II`, or lists that share one such as `Jr III` vs `Jr IV`, are `Possible`; other differences are `Different`). |
| `Reason::SuffixMissing` | `suffix_missing` | Only one side carries a generational suffix. |
| `Reason::MissingPart` | `missing_part` | First name or surname is empty after folding. |
| `Reason::DifferentScripts` | `different_scripts` | The two names share no writing script (for example, Cyrillic against Latin). |
| `Reason::Unreadable` | `unreadable` | A part is invalid UTF-8 or longer than 1,024 bytes. |

Two warnings before relying on the result:

- `Agreement::Same` is about names, not identity. Two different people can share
  the same name; find the person by licence number, identifier, or birth date
  first, and use name comparison to check whether the record agrees.
- Nicknames come from the caller. No nickname list is shipped with the library;
  pass the pairs you want to `new NameComparator($nicknames)`.

### Parsing limits

`parse()` accepts at most 1,048,576 input bytes and 65,536 non-empty tokens.
It throws `LengthException` before comma segmentation or mapper allocation when
either limit is exceeded. Below the limits, parsing cost is designed to grow
linearly with input size, and the performance suite checks this for repeated
quote, nickname, credential, single-letter suffix, and salutation runs. Treat
the limits as a size cap, not a per-row time guarantee: if rows come from an
untrusted source, apply your own time budget per batch. Consecutive empty
comma segments are coalesced during structural splitting, so a delimiter-only
row at the byte limit does not allocate one array entry per comma.

Standalone `Confidence::assess($string)` applies the same byte and token limits.
Both entry points check the byte limit on the original input and again after
UTF-8 scrubbing, before whitespace or control-character normalization can
shrink it. A multibyte `mb_substitute_character()` replacement can therefore
make otherwise in-limit malformed input exceed the byte cap.
`Name::getConfidence()` reuses the tokens from the already validated parse
instead of tokenizing the source again. Explicitly supplied token arrays are
also limited to 65,536 entries and 1,048,576 aggregate token bytes; supplying
tokens does not bypass validation of the original string.

Custom nickname delimiters have a separate comma-splitting limit. If any valid
configured opener or closer is longer than one byte (including ASCII `<<` / `>>`
and Unicode `«` / `»`), nickname commas are not shielded when the normalized
input exceeds 4,096 bytes. This applies even when that longer pair is unused in
the input. A comma inside a nickname can then become a surname/given-name
separator and change the parsed fields. For long rows with nickname commas,
use only single-byte delimiter pairs, such as the defaults; their byte-level
scan has no 4,096-byte cutoff. The overall input limits still apply.

Normalization first collapses the configured whitespace characters to spaces
(the default includes tabs and line breaks), then strips remaining C0 and C1
control characters. With `setWhitespace('')`, interior tabs are kept inside a
token instead of separating names: `"John\tSmith"` stays one first-name token,
whereas the default configuration gives first name `John` and surname `Smith`.
Leading and trailing tabs are still trimmed. Every Unicode format character
(category Cf) is stripped, including bidi controls, zero-width characters such
as ZWJ and ZWNJ, the soft hyphen, and tag characters. The line and paragraph separators
U+2028 and U+2029 become spaces. Invalid UTF-8 is scrubbed using the current
process-wide `mb_substitute_character()` setting: normally `?`, a configured
replacement code point, or removal with `'none'`. The parser does not change
that setting. Replacement happens before tokenization, so the chosen setting
can change name boundaries and parsed fields.
Variation selectors are kept, so ideographic variants in names survive.

### Ambiguous inputs

Some inputs have no structural signal. A comma followed only by credentials can
mean full name plus credentials (`Jane Doe, MD`) or surname plus credentials
(`Hidalgo Castillo, MD`). The parser keeps the left side in Western order in
that case. Use an explicit given-name segment, for example
`Hidalgo Castillo, Maria, MD`, or post-process feeds where the left side is a
surname-only field.

In default Western-order parsing, a given name that is also a surname particle
can be absorbed into a following particle surname. If `Della` is the given name, `Della van Berg` is parsed
incorrectly: `getFirstname()` is empty and `getLastname()` is `della van Berg`.
`Della Smith` does keep `Della` as the given name; the additional particle is
what triggers the surname-chain heuristic. A nickname or credential does not
fix this (`Della (Bob) van Berg` and `Della van Berg, MD` have the same missing
first name). When you know the boundary, use `van Berg, Della` or
`van Berg, Della, MD` to preserve the intended given name and surname.

An anglicised Irish surname with the fada dropped is undecidable the same way.
`Eamon O Cuiv` and `John F Kennedy` have identical structure and casing, so a
bare `O` between spaces stays a middle initial. The fada form `Ó` resolves as a particle, and the joined
apostrophe form (`O'Cuiv`) is a single token that never needed one.

Two-token surnames without particles are also ambiguous in space-separated names.
`Jennifer Chen Wu` and `Mary Jo Li` share the same token structure, but one wants
`Chen Wu` as a surname while the other wants `Jo` as a middle name. The parser
applies a compound-surname heuristic for two-character terminal surnames.

Unknown trailing credentials follow the same casing rule as the ambiguous
tokens. When a known credential anchors the tail and the input is mixed-case, an
adjacent unknown all-caps token is kept as a credential too: `John Smith MD FACS`
and `Smith, John, MD, FACS` keep both in the suffix. A pure all-caps segment
with no prior dictionary anchor is kept as a name (`Smith, JOHN, MD` → first
`John`, suffix `MD`), because it is indistinguishable from an all-caps given
name. Prefer the known credential first when the unknown stands alone
(`Smith, MD, FACS`). Uniform all-caps rows cannot recover unknown credentials:
with no case signal, an unknown token could equally be a surname, so it stays in
the name.

A comma followed by one unknown all-caps word is read as a credential when the
left side is a full name: `Christina Nemec, LMHP` gives first `Christina`, last
`Nemec`, and suffix `LMHP`. An all-caps given name after a two-word surname has
the same shape, so `Rowan Ellery, NGUYEN` gives first `Rowan` and suffix
`NGUYEN`. Provider data almost always means a credential in this shape
(`Pamela Simon, COTA`), so `getConfidence()` does not flag it; write the given
name in title case (`Rowan Ellery, Nguyen`) to keep the comma reading. A left
side that starts with a surname particle is read as a bare surname:
`Van Horn, MARIA` keeps first `Maria` and last `van Horn`.

`getFullName()` and `toArray()['full_name']` are the given name plus surname only
(no salutation, nickname, or suffix). `__toString()` is the richer display line
from `getAll(true)` (salutation through suffix, nickname wrapped). Both drop
comma structure and may not re-parse to the same fields, so treat them as
display output only.

### Performance

Reuse one `Parser` across a batch rather than constructing a new one per row.
The parser memoizes its merged dictionaries, mapper pipeline, and comma-segment
sub-parsers on first use, so a shared instance pays that setup cost once.

## Development

```bash
composer install
composer test     # phpunit with a 256 MiB memory limit
composer analyse  # phpstan (level 9)
composer lint     # php-cs-fixer (dry run)
```

## Credits

Original library by [The Iconic](https://github.com/theiconic). Modernization to
PHP 8.3+ by [Zachary Miller](https://github.com/CodeByZach). Casing/credential
parsing and confidence signal in this fork by Ilia Alshanetsky.

## License

MIT. See [LICENSE](LICENSE). Upstream copyright notices are retained.
