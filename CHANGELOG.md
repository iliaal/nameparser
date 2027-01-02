# Changelog

All notable changes to this project are documented here. The format is based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project
adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- `NameComparator` keeps dotted given-name initials such as `J.R.` as initials
  when the middle field contributes no words or the field ends in ignored
  punctuation. Previously, they could be mistaken for generational suffixes.

- `&` between two titles survives a credential in comma form:
  `Smith, Mr. & Mrs. John, MD` and `Smith, Mr. & Mrs. John MD` gave one salutation
  `Mr. Mrs.` and no partner. They now read like `and`, so a title-only
  `Smith, Mr. & Mrs., MD` gives `Mr.`, as `Mr. and Mrs.` does.
- A middle initial `I`, `V` or `X` stays an initial when a credential or generational
  suffix follows the surname: `Dr. John V. Smith Jr.` gave suffix `V Jr` and no
  initial, and `Mary Ann V. Smith MD` gave suffix `V MD`.
- A leading initial `I`, `V` or `X` after the comma stays an initial: `Smith, V. John`
  gave suffix `V` and no initial.
- A title with no space after its period is read as a title: `Dr.John Smith` and
  `Smith, Dr.John` gave first name `Dr.John`, and `Dr.Smith, John` gave last name
  `Dr.Smith`. `getSource()` returns the form with the space.
- `Ms.N’Diaye` with a curly apostrophe is read like `Ms.N'Diaye`, as title `Ms.` and
  surname `N’Diaye`. It gave first name `Ms.N’Diaye`, because `Ms.N` was taken for
  the credential MSN.
- The English dictionary knows 42 more clinical credentials, for example `MBBS`,
  `MBChB`, `ANP-BC` and `LCSW-C`: `Jane Doe MBBS` gave last name `Mbbs` and middle
  name `Doe`; it now gives last name `Doe` and suffix `MBBS`.
- In surname-first mode, spaced credential normalization retains the joins in a
  matched wrapper split across surname and given-name segments:
  `(Kim Ph. D., MD) Min` again reads Min Kim with PhD MD suffixes. Intact
  nickname spans retain their original spaces.
- Surname-first routing also preserves the original spaced credential inside a
  surviving nested nickname: `(Kim [Bob Ph. D., MD] Jr.) Min` keeps
  `Bob Ph. D., Md` as the nickname, without undoing joins for credentials
  that cease to be wrapped after the surname split.
- A dash between spaces is no longer read as a name: `John Smith, MD - Chief` and
  `Smith, -` gave first name `-`, `John - Smith` middle name `-`, and
  `- Smith, John` last name `- Smith`.

### Performance

- `NameComparator` folds each lowercased non-ASCII word, and each such word after
  expanding umlauts for its alternate spelling, by looking up its non-ASCII
  characters individually when that string is at most 20 bytes. Longer
  strings still use the whole Latin folding table.
  On PHP 8.4.27 with CLI OPcache enabled and JIT disabled, comparing eight
  pairs of accented names took 25.29 ms instead of 29.86 ms (-15.3% time;
  median of seven interleaved runs). Four pairs of names in other scripts
  took 9.6% less time. Ordinary ASCII names were unchanged, while two pairs
  of 20-byte words made entirely of accented or Cyrillic letters took 5.4%
  more time. Folded names, agreement and input limits are unchanged.

- `NameComparator` builds split/join candidates only for reachable word-prefix
  states and classifies and concatenates each eligible prefix in one pass.
  Comparing eight generated pairs of compound surnames (unrelated, reordered
  and joined) used 16.7% less CPU; five split-name controls used 19.8% less
  (median paired reductions, nine alternating process pairs, PHP 8.4.28 CLI,
  Linux x86-64, no OPcache). The mixed and short-name controls were noisy.
  Generated 4-, 8-, 16- and 32-word unrelated/late-mismatch/split cases also
  improved; longer exact-match controls showed no reproducible change.
  Agreement, reasons and input limits are unchanged.

- `NameComparator` folds fields made of ASCII letters and digits, or such
  words separated by single spaces, by splitting and lowercasing them
  directly. Empty fields return no words immediately, and the check for
  trailing dotted given-name initials runs only when the given name has more
  than one folded word and the field contains a period. On PHP 8.4.27 with
  CLI OPcache enabled and JIT disabled, comparisons of eight ordinary name
  pairs took 21.89 ms instead of 29.58 ms
  (-26.0% time; median of seven interleaved runs).

- `NameComparator` skips the split/join search when all corresponding folded
  words already match (including alternate spellings). Comparing 180 generated
  multipart name pairs derived from the NPI test contacts used 49.7% less CPU
  time (median paired reduction, 41.0–54.3% across seven alternating process
  pairs on PHP 8.4.28, Linux x86-64), with identical agreement and reasons.
  Unmatched or differently split words retain the existing matching rules.

- For normalized input long enough to exceed the 65,536-token limit,
  parser and confidence preflight count spaces and structural commas without
  materializing token strings. A separator-count upper bound skips the scan
  when exceeding the budget is impossible. Rejecting a generated malformed
  import field containing 65,537 distinct comma-separated record labels
  through standalone `Confidence::assess()` used 3,496 instead of 5,249,832
  bytes of incremental peak PHP memory and 5.06 instead of 16.78 ms of CPU
  time (69.8% less); `Parser::parse()` used 6.73 instead of 28.98 ms (76.8%
  less). PHP 8.4.28, AMD EPYC 9V74 Linux x86-64, medians of seven alternating
  process pairs. Ordinary-name controls showed no reliable change. All token
  limits, name fields and confidence results are unchanged.

- When masking commas with single-byte nickname delimiters, store committed
  offsets in a packed list rather than a position-keyed hash table and a second
  list of its keys. Input copying still happens only after the scan. Parsing
  synthetic malformed import fields containing 16,384 or 32,768 commas in one
  matched nickname used 51–52% less incremental peak PHP memory; a nested
  nickname variant used 60–61% less (PHP 8.4.28, medians of seven alternating
  process pairs). Unmatched wrappers and unshielded commas retain their
  existing behavior.

## [1.9.1] - 2026-12-30

### Changed

- `NameComparator` reports short given names as `Possible` with `Reason::Spelling` when they
  differ by one added letter or by `c`/`k`, `i`/`y` or `s`/`z`: `Jon` and `John`, `Sara` and
  `Sarah`, `Eric` and `Erik` were `Different`. An added final `a` or `e` (`Paul` and `Paula`,
  `Jan` and `Jane`) does not count, and the rule does not apply to surnames.

### Fixed

- `NameComparator` reports a first name and surname that changed places as `Possible` with
  `Reason::WordPlacement` when the two first names are also close in spelling. `Marina Lee, Marian James`
  against `Marian James, Marina Lee` was `Different`.

## [1.9.0] - 2026-12-30

### Added

- Compare two parsed or pre-split person names with `NameComparator`, `NameParts`,
  `Comparison`, `Agreement`, and `Reason` under `Iliaal\NameParser\Comparison`,
  reporting whether two names agree, need review, differ, or could not be compared.

### Fixed

- A name part that ends in an apostrophe and one letter keeps that letter lowercase:
  `Hawai'i`, `Eto'o` and `KING'S` gave `Hawai'I`, `Eto'O` and `King'S`. One letter
  before the apostrophe (`O'b`) or a typed capital (`Te'O`) still gives a capital.
- Ukrainian names keep `я`, `ю`, `є` and `ї` lowercase after an apostrophe:
  `В'ячеслав` and `МАР'ЯНА` gave `В'Ячеслав` and `Мар'Яна`.
- In names without a structural comma, spaced credential normalization keeps
  the words inside name-led matched multi-word nicknames, even before a comma inside
  the nickname: `John (Bob Ph. D., MD) Smith` retains `Ph. D.`. Credentials
  outside the nickname still join. Both parser and standalone confidence use
  the configured delimiters, decide once per matched outer span (including
  nested wrappers), and leave spans consumed by the suffix scan unchanged.
  Credential-led and structural comma-tail readings still use the old joins.
- The Dutch `'t` stays in the surname, also as `van 't`, `van't`, `in 't`, `op 't`,
  `aan 't` and `uit 't`: `Jan van 't Hoff` gave last name `Hoff` and middle name
  `van 'T`, and `J.H. van 't Hoff` gave first name `Van`.
- `'t Hooft Smith, FACS` and `In 't Veld Smith, FACS` read as a surname before the
  comma, as `van Horn Smith, FACS` does; they gave first names `'T` and `In`.
- `'t Hooft, Gerard` renders last name `'t Hooft` instead of `'T Hooft`. A curly
  apostrophe in this particle renders straight.

## [1.8.0] - 2026-12-28

### Changed

- Parsers configured with exactly one built-in English and one built-in German
  language reuse immutable merged suffix, salutation and surname-prefix
  dictionaries, with separate caches for each precedence order. Retaining
  4,096 Name objects from 188 mixed contact fixtures using a fresh parser per
  name lowered incremental peak PHP heap from 45,409,136 to 6,150,456 bytes
  (86% less; AMD EPYC 9V74 Linux x86-64, PHP 8.4.28), with identical
  fields, display and confidence notes in both language orders. Reusing a
  parser showed identical peak heap; custom or other language combinations
  retain their existing merge path. No timing improvement is claimed.

### Performance

- Parsers with exactly one built-in German language reuse the plain-name
  dictionary-word index. Parsing, exporting, rendering and assessing
  confidence for 48 synthetic German contact names with a fresh parser per
  name took 140.98 instead of 187.72 ms of CPU per 19,200 names (24% median
  paired reduction; seven randomized pairs, AMD EPYC 9V74 Linux x86-64,
  PHP 8.4.28). A mixed 64-name contact set with titles, non-ASCII names,
  prefixes and nicknames took 361.03 instead of 449.79 ms per 25,600 names
  (15% median paired reduction). Retaining 2,048 parser/Name pairs reduced
  incremental peak PHP heap from 7,562,128 to 4,825,688 bytes (36% less).
  Retaining only Names and reusing a parser showed no meaningful gain.
  Returned values and other language configurations are unchanged.

- Parsers configured with exactly one built-in English and one built-in
  German language reuse the plain-name fast path's dictionary-word index,
  separately for each precedence order. Parsing, exporting, rendering and
  assessing confidence for 74 plain-path NPI contact fixtures with a fresh
  parser per name used median 345 instead of 1,644 ms of CPU per 18,500
  contacts (79% less; nine randomized pairs, AMD EPYC 9V74 Linux x86-64,
  PHP 8.4.28; noisy timings, median paired reduction 68%). All 180 NPI
  contacts, including names that require mappers, used 1,225 instead of
  1,956 ms per 14,400 contacts (11 pairs). Reusing one parser on the plain
  fixtures showed no reliable gain. Retaining 2,048 plain contact parser
  and Name pairs reduced peak incremental PHP heap from 30,328,392 to
  4,634,912 bytes. Values and custom dictionary handling are unchanged.

- Standalone confidence assessment splits comma-delimited inputs of up to
  4,096 bytes with no protected nickname commas in one pass, keeping the bounded
  tokenizer for longer inputs, protected commas, or a failed split. Assessing
  64 comma-form names from the NPI fixtures 500 times used median 98.64 instead
  of 130.84 ms of CPU per 32,000 assessments (25% less; 11 paired samples,
  AMD EPYC 9V74 Linux x86-64, PHP 8.4.28) with identical confidence notes.
  Parse/export/confidence together showed no reliable improvement.

- Build the compound credential key index only when a mixed or compound
  join cannot continue with an ordinary dictionary component. Indexes for
  exact built-in English or German dictionaries are shared; differing
  custom dictionaries are indexed per call as before. Parsing, exporting
  and assessing confidence for 72 generated contacts (names from the NPI
  fixtures, with three joined credentials appended) used 91.46 instead of
  134.78 ms of CPU per batch of 1,080 names (32% less; AMD EPYC 9V74 Linux
  x86-64, PHP 8.4.28). A generated contact set using keys with internal
  separators and an invalid-join control used 71.42 instead of 104.09 ms
  (31% less). Returned values are unchanged.

### Fixed

- Connectors and following titles inside matched nicknames are preserved
  instead of being dropped or folded into salutations: `John (Rock and Roll) Smith`
  keeps `Rock And Roll`, `John (and) Smith` keeps `And`, and `Mr. (and Dr. Bob) Smith`
  gives salutation `Mr.` and nickname `And Dr. Bob`.
- Titles and leading articles inside matched multi-word nicknames stay nickname
  content instead of splitting the nickname: `(Dr. Bob) Smith` gives nickname
  `Dr. Bob`, `Rt (Hon Bob) Smith` keeps `Hon Bob`, and `setMaxSalutationIndex()`
  skips titles inside nicknames while still matching later titles. Single
  wrapped titles such as `(Dr.)` and `(Dr.);` keep their salutation reading
  only outside larger nicknames. For example, `John (Bob (Dr.) Jones) Smith`
  keeps nickname `Bob (Dr.) Jones` even with `setMaxSalutationIndex(10)`,
  and `Confidence::assess()` no longer flags colliding titles inside matched
  nicknames.
- The surname prefix `St` or `St.` renders as `St.` instead of `st.`: `Mary St. John`
  and `MARY ST JOHN` give last name `St. John`, not `st. John`. The same applies
  inside a middle name, as in `Smith, Mary St. Clair`.
- The English dictionary knows 32 more credentials, for example `CPA`, `DNP`,
  `MPH`, `MSc` and `RN-BC`. `John Smith CPA` gave last name `Cpa` and middle name
  `Smith`; it now gives last name `Smith` and suffix `CPA`.
- Slash-joined credentials now accept dictionary keys that contain a slash,
  such as `OTR/L/PhD` and `MD/OTR/L`, while preserving the credential casing
  and single-character guards for each dictionary key.
- Credentials joined by a hyphen or en dash, such as `MD-PhD` and `PA-C-MBA`,
  are read as a suffix instead of replacing the name: `Jane Doe, MD-PhD` gave
  first name `MD-PhD` and last name `Jane Doe`.
- `Ph. D.`, `Psy. D.`, `Pharm. D.`, `R. Ph.` and `L. Ac.` at the end of a name, or
  before a comma or a credential, are read as one credential: `John Smith, Ph. D.`
  gave first name `Ph.` and last name `John Smith`. `getSource()` returns `Ph.D.`.
- With the default nickname delimiters, `Robert “Bob” Smith` gives nickname
  `Bob` instead of middle name `“Bob”`, as straight quotes already did.
  `getSource()` and confidence notes show the straight quotes.
- With straight double quotes and a custom nickname pair configured,
  directly enclosed curly quotes at token boundaries follow the same
  normalization: `Robert «“Bob”» Smith` gives nickname `Bob` with
  `«` / `»` configured, rather than retaining the curly quotes in the
  nickname. Standalone confidence uses the same reading.
- After a title, `St.` or a lowercase particle before a capitalised one-word surname
  is no longer the first name: `Mr. de Vries` gave first name `De` and last name
  `Vries`, `Dr. St. John` gave `St.` and `John`. `Mr. Van Truong` keeps `Van`.

## [1.7.4] - 2026-12-23

### Changed

- Parsers using a single exact built-in English or German language reuse its
  immutable suffix, salutation and surname-prefix dictionaries instead of
  copying them. Retaining 4,096 Name objects parsed from 180 NPI contact
  fixtures with a fresh English parser per name used 6,114,856 instead of
  45,371,768 bytes of incremental peak PHP heap (87% less; AMD EPYC 9V74
  Linux x86-64, PHP 8.4.28), with identical fields, display and confidence
  notes. Custom and mixed language dictionaries retain their merge path;
  reused-parser control differed by less than 1%. No timing improvement is claimed.
- Built-in parsers using a single exact English language reuse the immutable
  dictionary-word index when the plain-name fast path needs it. Parsing and
  exporting 67 plain-form NPI contacts 90 times with a new parser per name
  took 199.39 ms instead of 384.93 ms (AMD EPYC 9V74 Linux x86-64, PHP
  8.4.28), with identical output. Custom languages and mixed dictionaries
  keep their own indexes. The mixed corpus and reused-parser controls
  showed no reliable improvement.
- New `SalutationMapper` instances reuse the multi-word title index built
  from the same salutation table, and built-in `NicknameMapper` instances
  reuse the opener pattern compiled from the same sanitized delimiter table.
  The last salutation table is kept only when it has at most 1024 entries;
  larger tables are rebuilt and release the cached one. The nickname cache
  is also a single last-seen slot, holding the last sanitized delimiter
  table, and `NicknameMapper` subclasses neither read nor fill it. When a
  new `Parser` is created for each name, CPU per name drops by about 15% on
  the test-suite corpus. A reused `Parser` is unaffected, and a first parse
  that builds each mapper once gains nothing. Parsed results are unchanged.
- Built-in first, middle, last, and nickname parts title-case ASCII
  compounds up to 256 bytes without Unicode conversion when their letter
  runs are lowercase, uppercase, or normally title-cased and separated
  by spaces, apostrophes, or hyphens.
  Parsing and displaying compound contacts took 12.57 µs instead of
  14.93 µs per name (AMD EPYC 9V74 Linux x86-64, PHP 8.4.28), with
  identical output. Mixed-case runs, Unicode, and custom callbacks keep
  their existing handling.
- `Name::getAll()` and string conversion group fields in one pass for built-in names with built-in parts. Exporting 185 already-parsed contacts took 0.290 ms instead of 0.389 ms per batch, and formatting them took 0.265 ms instead of 0.391 ms, on AMD EPYC 9V74 Linux x86-64 (PHP 8.4.28). Output and custom getter dispatch are unchanged.
- `Name::getSalutations()` renders honorific groups without mapping callbacks and avoids a temporary array for single-title groups. On PHP 8.4.28 and AMD EPYC 9V74 Linux x86-64, reading ten already-parsed contact names with single, stacked, or joint honorifics took 292 ns instead of 503 ns per name. Output is unchanged.
- `Name::getFullName()` joins nonempty given and last names directly. Reading 180 already-parsed contacts took 0.152 ms instead of 0.196 ms per batch on AMD EPYC 9V74 Linux x86-64 (PHP 8.4.28). Output is unchanged.
- Do not retain oversized rejected nickname delimiters in the sanitizer cache. Sanitized results are unchanged.
- Reuse each Unicode case conversion while detecting internal case transitions in name parts. Normalized spelling, including mixed-case names, is unchanged.
- Built-in names with only built-in object parts emit populated compact
  fields directly, preserving order, nickname formatting, and custom
  getters. On AMD EPYC 9V74 Linux x86-64 (PHP 8.4.28), compact export of 180
  already-parsed NPI names took 0.421 ms instead of 0.680 ms per batch, and
  string display took 0.421 ms instead of 0.798 ms. Parsing plus display
  showed no reliable improvement.
- Built-in first, middle, last, and nickname parts skip Unicode title-casing for single-word lowercase, uppercase, or title-case ASCII text up to 256 bytes. On Linux x86-64, `parse()->toArray()` fell from 30.44 to 26.53 µs per name on the NPI fixtures, with identical output.
- Building a `Parser` no longer re-validates the same nickname-delimiter table in every mapper and segment parser. When a new `Parser` is created for each name, CPU per name drops by about 15-20% on the test-suite corpus. A reused `Parser` is unaffected. Parsed results are unchanged.
- Reuse the leading salutation mapper and skip scanning non-title starts when a built-in `Parser` is reused with `setSurnameFirst(true)`. On Linux x86-64, `parse()->toArray()` on 167 surname-first names drawn from the NPI fixtures took 28.70 µs instead of 33.43 µs per name with identical output.
- Skip normalization for printable ASCII names with default whitespace and single interior spaces, and use ASCII casing for letter-only tokens. On PHP 8.4 and AMD EPYC 9V74 Linux x86-64, `parse()->toArray()` took 25.09 µs instead of 29.29 µs per name on 180 NPI fixtures. Parsed fields are unchanged.
- When confidence assessment tokenizes a space-delimited name segment, it searches for spaces directly instead of scanning every byte in PHP. Standalone assessment of 144,000 mixed contact names took 269 ms instead of 316 ms on AMD EPYC 9V74 Linux x86-64 with PHP 8.4.28; ambiguity notes are unchanged.
- Confidence assessment shares one token-case analysis pass for uppercase and lowercase uniformity, stopping once neither is possible. Ambiguity notes and parsing behavior are unchanged.
- Confidence assessment skips uniform-case analysis when no token matches an ambiguous credential in the configured suffix dictionary. Ambiguity notes and parsed fields are unchanged.
- Skip nickname scanning in `Confidence::assess()` when normalized input contains commas, the configured nickname delimiters are single-byte, and no opener is present. On an x86-64 Linux sample of comma-formatted NPI names, standalone confidence assessment fell from 7.06 to 3.90 µs per row with identical notes.
- With default whitespace, confidence checks skip normalization and UTF-8 validation for printable ASCII names with single interior spaces and no leading or trailing spaces. On AMD EPYC 9V74 Linux x86-64 (PHP 8.4.28), standalone confidence assessment on 64 comma-formatted NPI rows took 0.206 ms instead of 0.258 ms per batch. Notes are unchanged.
- Non-strict getters on the built-in `Name` class resolve the part type once per call. Exporting 180 already-parsed names with `toArray()` took 0.558 ms instead of 0.833 ms on AMD EPYC 9V74 Linux x86-64 (PHP 8.4.28), with identical fields. Subclass type overrides and strict surname lookup are unchanged.
- `Name::toArray()` groups fields in one pass when the name and all object parts are built-in classes. On AMD EPYC 9V74 Linux x86-64 (PHP 8.4.28), exporting 180 already-parsed NPI names took 0.205 ms instead of 0.538 ms, with identical fields. Custom names and parts retain their getter path.
- `Parser::parse()` builds plain names such as `John Q. Smith` or `Smith, John` directly when no word is in a configured dictionary. With `toArray()`, 74 such NPI names
  took 3.00 µs instead of 18.27 µs each, and all 180 took 14.85 µs instead of 20.46 µs (medians, PHP 8.3.6, Linux x86-64, Intel Xeon 2.30GHz).
  Parsed fields are unchanged. The other 106 names, with a title, credential, particle, or hyphen for example, took 3% longer.

### Fixed

- A comma form whose surname contains a conjunction keeps every surname word: `Ortega and Gasset, Jose` gives last name `Ortega Gasset` instead of `Gasset`, and `Smith & Jones, Bob` gives `Smith Jones` instead of `Jones`. The conjunction itself, and a title right after it, stay out of every getter, so `Mr. Smith and Mrs. Jones, Bob` now gives last name `Smith Jones`.
- Keep dictionary credentials inside closed multi-token nicknames when a suffix scan crosses the nickname. For example, `John (Jay MD Bob) Smith Jr.` keeps `Jay Md Bob` as the nickname and `Jr` as the only suffix.
- Keep placeholder words and punctuation inside closed nicknames during credential cleanup. For example, `Smith, John (Jay unknown), MD` keeps `Jay Unknown` as the nickname and `MD` as the suffix.
- Dictionary credentials joined by slashes are read like a single credential. `Jane Doe, MD/PhD` keeps `Jane` and `Doe` with suffix `MD/PhD`;
  it gave first name `MD/PhD` and last name `Jane Doe`. Combinations of only `Do`, `Vi`, `Ma`, `Ba`, and `Lac`, such as `DO/MA`, parse as before.

## [1.7.3] - 2026-11-11

### Fixed

- `Confidence` no longer flags a comma tail that is a single unknown all-caps word with a vowel or a non-ASCII letter (`Pamela Simon, COTA`), reverting the 1.7.2 note. Over 30,000 NPPES rows every flagged row was a correctly parsed credential, and callers that treat `ambiguous` as a possible lost surname re-split those rows. Parsed fields are unchanged, and the 1.7.2 particle-surname fix (`Van Horn, MARIA`) stays.

## [1.7.2] - 2026-11-11

### Fixed

- A comma form whose surname starts with a particle keeps an all-caps given name: `Van Horn, MARIA` gives first name `Maria` and last name `van Horn` again, instead of first `Van`, last `Horn`, and suffix `MARIA` (a regression since 1.4.1).
- `Confidence` flags a comma tail that is a single unknown all-caps word containing a vowel or a non-ASCII letter after a multi-word name (`Rowan Ellery, NGUYEN`, `John Smith, FACS`). The parser still reads the word as a credential, which is right for most provider data and wrong when the word is a given name. Parsed fields are unchanged. Over 30,000 NPPES rows, 73 are flagged and first and last name accuracy stays at 97.18%.

## [1.7.1] - 2026-11-11

### Changed

- Document in the README that parsed confidence is not an encoding-validity check (`parse()` scrubs malformed UTF-8 first; call `Confidence::assess()` on the raw input or `mb_check_encoding()` when malformed bytes must trigger review), and that editing a parsed `Name` or building one by hand does not change which input `getConfidence()` assesses. Parsing behavior is unchanged.
- Scalar text-case predicates no longer build a full token-analysis array. Uppercase and lowercase checks also skip the opposite case conversion when the requested case already differs; their Unicode casing behavior is unchanged.
- Tab-preserving control stripping no longer invokes a PHP callback for every control character. Empty-whitespace parsing and confidence assessment keep the same normalized output with less per-character overhead.
- Simplify combined-initial detection by removing a redundant lowercase comparison after the uppercase check. Parsing behavior is unchanged.
- Remove the undeclared ctype requirement from surname detection. Trailing punctuation-only and symbol-only tokens are now consistently skipped regardless of the process locale; Unicode letters and numbers are still retained.

### Fixed

- Parsing with an empty whitespace set no longer counts retained interior tabs as token boundaries, avoiding false token-limit errors while preserving the byte and actual-token limits.
- Confidence no longer treats an unattributed configured honorific connector in a comma tail as evidence resolving a title/name collision; parsed fields are unchanged.
- Confidence assessment enforces the byte limit after UTF-8 scrubbing as well as before it, matching parsing when malformed bytes expand through multibyte replacement characters.
- Structural comma shielding now applies the same 128-span nesting limit with multi-character or multibyte nickname delimiters as with single-byte delimiters. An unused multibyte pair no longer changes comma boundaries for deeply nested ASCII spans below the existing 4,096-byte cutoff.

## [1.7.0] - 2026-10-26

### Changed

- Confidence assessment uses the parser's configured honorific connectors, so unattributed German or custom connectors no longer hide title/name ambiguity. Parsed name fields are unchanged.
- Clarify whitespace normalization and the retained interior-tab exception for an empty whitespace set in the README. Keep the tab exception in one place without repeating the older caveat.
- Clarify in the README that invalid UTF-8 is scrubbed with the process-wide `mb_substitute_character()` setting, which the parser does not change, and that a custom `setMappers()` list still applies to unsplit no-comma input under `setSurnameFirst(true)` (`Kim`, `Dr. Kim`). Parsing behavior is unchanged.

### Fixed

- Explicit dot-separated initials no longer become surname particles in mixed-case names: `John D.E. Smith` keeps initials `D E` and surname `Smith`. Undotted particles, uniform-uppercase ambiguity handling, and configured combined-initial limits are unchanged.
- Nickname-delimiter sanitization no longer copies every valid configured pair before keeping the first 32. Large configurations use bounded temporary storage while retaining validation of all entries.
- Surname particles remain attached after given-name initials: `J. van Gogh` now keeps first name `J.` and surname `van Gogh`, rather than promoting `van` to the first name. This also applies with a salutation, nickname, or trailing credential. See the [parser regression cases](tests/InitialSurnamePrefixTest.php).
- Numeric symmetric nickname delimiters now obey token boundaries when splitting names and shield nickname commas during standalone confidence assessment.
- The input byte limit is checked before UTF-8 scrubbing as well as after it, so malformed input cannot bypass the limit when replacement removes or shortens invalid sequences.

## [1.6.0] - 2026-10-16

### Security

- Long runs of single-letter roman suffix tokens no longer cost quadratic CPU. A comma, salutation, comma-credential, or surname-first name followed by many `I`, `V`, or `X` tokens (`Smith, V V V ...`) rescanned every earlier token for each candidate, so a 16 KB row took about 20 s of CPU and a row near the 1 MiB limit could take many minutes. The suffix scan now finds the preceding name token once per pass, and a 16 KB row takes about 0.03 s. Runs of parenthesized `(MA)` credentials were also quadratic, at a lower constant (about 1.5 s for 16 KB), and are fixed too. Earlier notes that described hostile-input parsing as linear did not hold for these shapes.
- `setWhitespace()` now throws `InvalidArgumentException` for a whitespace set that is not valid UTF-8, instead of falling back to byte-level collapsing. With such a set, such as `" \xA0"` written for a no-break space, collapsing split multibyte characters and control stripping was skipped, so escape, bell, and bidi override characters and invalid UTF-8 reached name fields and exports. `parse()`, `Confidence::assess()`, and the `Name` constructor apply the same check, and control stripping now always runs on scrubbed input, so output is always valid UTF-8.
- Normalization strips every Unicode format character (category Cf), not only a fixed list of bidi and zero-width characters, so the soft hyphen, tag characters (which can carry hidden text), and interlinear annotation marks no longer reach name fields. The line and paragraph separators U+2028 and U+2029 become spaces instead of passing through inside a token. Variation selectors are kept.
- An empty whitespace set (`setWhitespace('')`) no longer skips control stripping. C0, C1, and bidi control characters are removed as with any other set; tab is kept in the text.

### Fixed

- With many custom nickname delimiter pairs, a row near the 65,536-token limit no longer exhausts memory. The suffix scan kept one array slot per pair per token (about 75 MB peak for 32 pairs); it now keeps compact state only for pairs that open a span, so the same row peaks at about 19 MB and fits a 64 MB `memory_limit`.
- `Confidence` counts names the way the parse maps them, so a name-colliding title followed by one surname is flagged even when a single-letter suffix follows (`Lord Ashcroft V`), the title is wrapped (`"Lord" Ashcroft`, `(Lord) Ashcroft`), another name-colliding title follows (`Lord Pastor Smith`), or a stray connector trails (`Lord Ashcroft and`). `Lord Junior` is flagged for the same reason, while `"Lord", Smith` still reads `Lord` as the surname and stays unflagged. An honorific run that joins a connector or an unambiguous title (`Lord and Lady Smith`, `Lord Rev. Smith`) shows the lead is a title and is not flagged.
- An internal apostrophe no longer hides a trailing credential: `John D'Angelo MD'` keeps `D'Angelo` as the last name and `MD` as the suffix.
- A single-letter roman token after a given name in a comma segment stays an initial: `Smith, Michelle, I` gives first name `Michelle` and initial `I`.
- Replacement nickname delimiters keep literal quotes in the nickname: with `setNicknameDelimiters(['[' => ']'])`, `John ['Twas] Smith` gives nickname `'Twas`.
- `Name::getConfidence()` tokenizes the way the parser does, so NUL whitespace and nickname-shielded commas no longer split or over-count tokens, and a parsed row with many shielded commas no longer throws `LengthException`.
- Nicknames between surname particles no longer invent a given name: `van (Bob) der Berg` keeps the complete surname `van der Berg`.
- Combined initials no longer split digits, punctuation, or caseless characters out of a token, so `Smith, A1 John` keeps `A1` as the first name.
- Confidence tokenization, delimiter handling, and comma credential tails scan each token a bounded number of times instead of rescanning earlier tokens.
- Nickname delimiters made of Unicode format characters are ignored like whitespace and control delimiters, since normalization strips those characters and the pair could never match.

## [1.5.0] - 2026-09-04

### Added

- `Text::isUniformUpperTokens()` is the single whole-input casing signal shared by the parser, the mappers, and `Confidence`, so caseless scripts and digit-only tokens read the same everywhere (`123` stays a name, never an initial).
- `Text::clearCache()` releases the memoized key transforms for long-running importers; the key cache now evicts oldest-first a quarter at a time instead of dropping wholesale past 4,096 entries, and long tokens get their own memoized table.
- `LastnameMapper::matchesSinglePart()/isSurnameOnly()`, `MiddlenameMapper::mapsWithoutLastname()`, and `SalutationMapper::requiresRemainder()` getters, so promoting `getMappers()` and changing configuration no longer silently resets segment-tuned flags.
- `Name` records the parser's nickname delimiters and whitespace alongside the parse source, so `getConfidence()` on custom-delimiter parses agrees with the parse that produced the name; `getPartner()` now carries the source and confidence tokens too.

### Changed

- Invalid UTF-8 input is scrubbed at the top of `parse()` instead of degrading inconsistently across the `/u` code paths.
- Control characters and bidi/format characters are stripped during normalization, so they can no longer survive into name fields and downstream exports.
- Nickname delimiters containing a comma, NUL, whitespace, or control characters are ignored instead of silently corrupting the structural-comma split.
- The token budget counts the same separator class the parser splits on, and the uniform-uppercase scan is capped, so hostile separator-heavy rows stay within the documented 65,536-token cost.
- Single-byte nickname delimiter configurations use a bounded byte-level structural-comma mask without the 4,096-byte cutoff. Configurations containing any valid multi-character or multibyte delimiter still stop shielding nickname commas above 4,096 bytes; see the README parsing limits.
- `Smith, Jr` reads like `Smith, Junior` (Lastname plus given name) instead of a bare suffix with no given name.
- `Parser` internals are split into `StructuralCommaSplitter`, `CommaCredentialTail`, and `SegmentParserFactory` with `TokenCredentialClass` replacing the credential classifier ints; `Name` dispatches on `::class` constants. No behavior change.

### Fixed

- Two algorithmic-complexity hot spots are linear: the suffix span-tail scan precomputes opener presence, and the confidence structural-comma check scans once instead of re-merging per boundary.
- The comma path no longer re-normalizes, re-masks, and re-tokenizes the surname segment.
- A literal NUL in input no longer collides with the comma-mask placeholder, and masking no longer mixes char-array offsets with byte offsets on invalid UTF-8.
- The credential-tail noise purge is scoped and documented: placeholders drop globally while name-shaped tokens survive beside credentials (existing comma-credential expectations unchanged).
- Mapper unit tests pin dictionary rendering, the golden corpus asserts exact case, and boundary rows (4 KB shield cliff, long-token casing, stray closers, caseless scripts, three-title joints, single-token surname-first tails) are locked. Performance gates prefer CPU time with a fixed-corpus throughput floor.


## [1.4.1] - 2026-08-12

### Fixed

- A comma tail of unrecognized credentials no longer swallows the whole name. Since 1.3.0, `Christina Nemec, LMHP` reported first name `Lmhp` and last name `Christina Nemec`; only dictionary credentials parsed correctly, so `John Smith, MD` worked while `John Smith, XYZ` did not. An all-uppercase tail with at least one token outside the dictionary now reads as a credential run when the left side already has its own given name, including spaced and numbered remainders (`Lori Shelley, PHARM D`, `Leon Ellerb, OTA/L 2838`). First and last accuracy over 30,000 NPPES rows rises from 95.94% to 97.18%.
- The surname-only comma form is unchanged, so `Smith, JOHN, MD` still keeps `John` as the given name, `Hidalgo Castillo, Maria` still keeps the compound surname, and `Nguyen, VI` still reads `VI` the way the dictionary says. Uniform-case input carries no casing signal and is left alone, and a tail of nothing but single letters or digits never promotes on its own (`Samuel Assam, P`).

## [1.4.0] - 2026-08-04

### Added

- Joint salutations parse as one honorific, so `Mr. and Mrs. Brad Smith` keeps `Brad` as the first name instead of reading the connector as one (`Mr. & Mrs.` normalizes to the same value). Any pairing works (`Dr. and Mrs.`, `Ms. & Ms.`), and the connector needs a title on both sides, so `Mr. and Brad Smith` is left alone. Fixes #4.
- `Name::isJoint()` reports a name whose honorific covers two people, for callers importing households. The parsed given and family name belong to the person actually named. Only the title-anchored form is detected: a bare `Brad and Jane Smith` has no honorific to anchor the connector and reports `false`.
- `Name::getSalutations()` returns the honorific split one entry per person addressed, so a contact record with a single prefix field can take the first: `Mr. and Mrs. Brad Smith` gives `['Mr.', 'Mrs.']`, and the partner is that second title plus `getLastname()`. Stacked titles for one person stay in one entry (`Rev. Dr John Doe` gives `['Rev. Dr.']`), and a name with no honorific gives an empty list.
- `Name::getPartner()` returns the second person a joint honorific addresses as a `Name` of her own, so a household import can build the partner contact without assembling strings: `Mr. and Mrs. Brad Smith` gives a partner with salutation `Mrs.` and lastname `Smith`. A particle surname crosses over whole (`van der Berg`); the given name, initials and any credential stay with the person actually named. Returns `null` when the honorific covers one person.
- Irish surname particles `Ó`, `Ní`, `Nic`, `Uí`, `Ua`, and `Mhic`, so `Éamon Ó Cuív` keeps `Ó Cuív` as the surname instead of reading `Ó` as a middle initial. They render capitalised, unlike the continental particles, and the fada survives uniform-caps input (`ÉAMON Ó CUÍV` → `Ó Cuív`). Only the fada-bearing `Ó` counts: anglicised `Eamon O Cuiv` is indistinguishable from a middle initial (`John F Kennedy`), so bare `O` stays an initial.
- English honorifics `Dame`, `Lady`, `Lord`, `Pastor`, `Professor`, `Reverend`, and `Rt Hon` (`Lord Ashcroft` → salutation `Lord`, surname `Ashcroft`). `Rt Hon` also matches its abbreviated and article-led forms (`Rt. Hon. Boris Johnson`, `The Rt Hon Boris Johnson`).

### Changed

- `Confidence::assess()` flags a two-token input led by an honorific that is also a real name (`Lord Ashcroft`, `Pastor Gonzalez`, `Hon Chan`), where the title reading leaves no given name and nothing in the input decides between the two. A comma resolves it structurally (`Lord, Jack`) and a third token leaves a given name either way (`Lady Diana Spencer`), so neither is flagged.
- `parse()` and standalone `Confidence::assess()` now reject inputs over 1,048,576 bytes or 65,536 non-empty tokens with `LengthException` before structural allocation.
- `setMaxCombinedInitials()` now accepts only 0 through 64 and combined-token expansion is capped at 131,072 output parts per parse, preventing hostile configuration from creating an unbounded part list. Nickname delimiter configuration is similarly bounded to 32 pairs of at most 64 bytes each.
- Large runs of combined initials, repeated salutations, and surname-first honorifics now parse in linear time instead of repeatedly reindexing the token array.
- Comma-heavy malformed input no longer retains duplicate segment projections, cutting peak working memory for a 1 MB row from hundreds of megabytes to a linear bound.
- Maximum-size interior tokens no longer materialize an array containing every grapheme, so a valid 1 MB row stays within a 32 MB PHP memory limit.
- Camelcase detection remains linear without PCRE JIT at the 1,024-byte boundary, and maximum-size common-prefix nickname-delimiter configurations no longer multiply the structural-comma scan.
- A pure all-caps unknown-candidate segment with no prior dictionary anchor is kept as a name rather than promoted to a suffix when a later credential appears (`Smith, JOHN, MD` → first `John`, suffix `MD`). Unknown candidates still ride after a known credential (`MD, FACS`) and peel from a mixed segment onto a later dictionary segment (`John FACS, MD`). Prefer `Smith, MD, FACS` when the unknown stands alone before the known credential.
- `getConfidence()` now uses the parser's configured suffixes, salutations, and token boundaries. Standalone `Confidence::assess($string)` retains English defaults.

### Fixed

- A conjunction the honorific cannot absorb is no longer title-cased into a name part: `Andrew and Sally Smith` reports middle name `Sally` instead of `And Sally`, and `Mr. and Brad Smith` reports first name `Brad` instead of `And`. A title right after such a conjunction addresses a second person and is dropped from the getters too (`Mr. Andrew and Mrs Sally Smith` no longer carries `Mrs` as a middle name). Both are marked `Part\Ignored`, which no getter exports but `Name::getParts()` still returns. `isJoint()` and `getPartner()` still need a title on both sides of the conjunction, and the second given name stays where it lands.
- Every word of an unattributed multi-word title is ignored after a conjunction, so `Mr. Andrew and His Honour Sally Smith` keeps only `Sally` as the middle name.
- A leading credential in a comma given-name segment no longer authorizes a later uppercase given name as an unknown credential (`Smith, MD John PAUL` keeps middle name `Paul` and suffix `MD`).
- `Name::isJoint()` now requires two non-empty salutation groups rather than reporting true for a manually constructed orphan connector.
- Invalid-UTF-8 confidence input now enforces the same 65,536-token ceiling before returning its ambiguity note.
- A two-letter surname particle written in caps inside mixed-case input is no longer shredded into initials, so `Jean DE Vries` keeps `de Vries` and `Mary LE Blanc` keeps `le Blanc` instead of reporting initials `D E` and `L E` with the particle dropped. Three-letter particles were never affected (`VON` exceeds the combined-initial limit).
- Decomposed Unicode accents stay attached to their base letter during casing, initial splitting, and short-surname detection.
- Credentials before a trailing nickname are retained in both Western and comma forms.
- German-only and other custom language dictionaries no longer throw when an English ambiguous suffix key is absent.
- Comma-separated credential tails now drop punctuation and `Unknown` placeholders under the same rules as space-separated tails.
- Nickname delimiters ignored by the 32-pair and 64-byte limits no longer shield structural commas.
- Every stock mapper now accepts sparse integer-keyed input under its public array contract.
- Custom `SuffixMapper` subclasses can override the protected uppercase check for ambiguous credentials again.
- Canonical mixed-case credentials such as `LAc` and `L.Ac.` are recognized without making the title-case name `Lac` ambiguous.
- Comma parsing once again dispatches through the protected `parseSplitName()` extension hook.
- Caller-owned mapper objects retain their dictionaries and state after parser configuration changes, and sparse custom mapper output is normalized before the next mapper runs.
- Invalid UTF-8 is reported as ambiguous by `Confidence::assess()`, and repeated ambiguity reasons are emitted once.
- Pure lastname export includes consumer subclasses of `Lastname` without folding `LastnamePrefix` into the value.
- Stacked and joint salutations use the same named-person boundary in comma and surname-first forms; nickname- or credential-only tails do not satisfy that boundary.
- A salutation that is also a real name no longer swallows the comma form's surname segment, so `Lord, Jack` keeps `Lord` as the surname (previously it became a salutation and the surname was dropped entirely). This also covers the pre-existing `Master, John` and `Hon, John`. An unambiguous title is unchanged: `Dr., John` still reads as a salutation.
- A dictionary salutation that follows a real name token stays part of the name rather than being promoted and dropped from the getters, so `John Lord Smith Jr` keeps `Lord` as the middle name and `Blair, Kathleen MASTER OF SOCIAL WOR` no longer reports a `Mr.` salutation. Only a leading article may sit before an honorific (`The Rev. Mark Williams`); an explicit `setMaxSalutationIndex()` still scans past leading name tokens.
- Comma credentials retain source order, and an unknown all-caps candidate cannot cross a preserved name segment to consume a given name.
- Custom unclosed nickname delimiters are removed exactly without `ltrim()` character-mask warnings, and nested delimiters use stack semantics so a mismatched closer cannot terminate an outer nickname span.
- Comma and surname-first subparsers honor custom whitespace, and parsed confidence uses the parser's configured suffix dictionaries.
- Segment sub-parsers inherit nickname delimiters, so a custom multi-character pair shields commas on the left segment when a structural comma follows (`John %%Bob, Jr%% Smith, MD`).
- Surname-side nicknames are extracted when the given segment is a real name (`John (Bob) Smith, Jane`).
- `setWhitespace('')` no longer leaves empty tokens that pollute `getGivenName()` / `full_name` with a stray space on double-spaced input.
- Empty nickname closer strings are dropped with empty openers, so invalid delimiter config degrades to a no-op instead of an unclosable span.
- Uniform-uppercase detection on comma input splits on commas as well as whitespace, so comma-dense rows do not force a full-string Unicode letters scan.
- Comma-separated non-empty segments count toward the parser's 65,536-token ceiling.
- Credential-only comma tails no longer reinterpret a given name that Western parsing preserves: `Della Smith, MD` and `Van Smith, MD` retain `Della` and `Van` as given names. A following surname particle can still cause first-name loss, as in `Della van Berg, MD`; see the README ambiguity notes.
- A quoted nickname whose closing quote immediately precedes a structural comma stays intact.
- Connector-heavy salutation input is validated in linear time, and title-only connector chains no longer create a phantom joint partner.
- Joint honorifics retain a terminal title-colliding shared surname (`Mr. and Mrs. Lord`) while still rejecting multi-word and connector-led title-only chains.
- Promoted stock mapper pipelines refresh surname-particle dictionaries after a mutable language configuration changes.
- Negative `setMaxSalutationIndex()` values now use the same leading-title semantics as the default value `0`.
- Caller-supplied confidence tokens no longer bypass the byte or token ceilings.

### For contributors

- CI now enforces the README punctuation rule, rejects empty PHPUnit suites, deprecations, notices, skipped tests, and incomplete tests, and no longer carries the obsolete mbstring-absence mock dependency.
- `composer analyse` enforces the empty PHPStan baseline before running level 9 analysis, matching CI.

## [1.3.0] - 2026-07-10

### Added

- Dutch honorifics (Dhr., Mevr., Mw.) in the default parser, so "Dhr. Jan de Vries" reads the title as a salutation instead of a first name.
- Legal credential JD, so "King, Michelle JD, LPC" keeps both credentials in the suffix.
- `Name::getSource()` returns the normalized input the name was parsed from (null for a manually constructed Name), the same string `getConfidence()` assesses.

### Changed

- `Name::toArray()['given_name']` is now documented as first, middle, and initials only. Use `full_name` when you need the given name plus surname.
- Custom mapper lists set with `setMappers()` now survive `setMaxCombinedInitials()`, `setMaxSalutationIndex()`, and `setNicknameDelimiters()`. Passing an empty list resets the parser to the default pipeline.
- Hostile inputs (kilobytes of unmatched quotes, 100 KB tokens of any case shape, megabyte rows) now parse in linear time and bounded memory.
- `LanguageInterface` documents the dictionary key format: keys must already be normalized (lowercase, periods removed, no edge punctuation) as `Text::key()` produces, and may be int or string, so a numeric ordinal like the German "2." keys under the bare digit.
- Export is faster on large batches; a full parse-plus-`toArray()` row is net faster than 1.2.0, while raw `parse()` alone is slightly slower from the new credential and comma safeguards.

### Fixed

- Credential-only rows such as "Jane DDS" and initial-plus-credential rows such as "John A. MD" now keep the credential in the suffix instead of rewriting it as the last name.
- All-caps short given names stay intact beside mixed-case salutations or credentials, so "JO ANDERSON PhD" keeps first name Jo.
- Parenthetical credentials such as "Jane Doe (MD)" now parse as suffixes instead of nicknames.
- Comma surname segments with real given names keep non-particle compound surnames and left-side suffixes, so "Hidalgo Castillo, Maria" and "Doe Jr, John" parse as expected.
- Interrupted credential tails keep recognized credentials in the suffix while preserving name-like bridge tokens; placeholder/punctuation noise such as "Unknown" or "-" is stripped from the tail, including immediately before the first credential ("Jane Doe Unknown MD").
- Bare single-letter roman numerals stay part of the name instead of becoming a suffix, so "Malcolm X" keeps X as the last name. Multi-letter forms ("John III") still parse as suffixes.
- A trailing comma with nothing after it ("John Smith MD,") no longer appends a trailing space to the first name.
- Nicknames preserve internal apostrophes, so "John (O'Brien) Smith" keeps O'Brien.
- Single-token salutations such as "Mr" now parse as salutations under the default salutation scan.
- Trailing punctuation no longer blocks credential lookup for tokens such as "MD;" and "MD)".
- Unknown trailing credentials are kept when a known credential anchors the tail, so "John Smith MD FACS" keeps both MD and FACS in the suffix instead of leaking FACS into the name. Uniform all-caps rows still cannot recover an unknown credential (casing carries no signal there).
- A credential-only segment after the given name is pulled out to the suffix, so "Smith, MD, John" keeps first name John and credential MD instead of reading MD as a name. Mixed given-plus-credential tails ("John Smith, MD, FACS") keep all credentials.
- A leading credential run in the given segment maps to the suffix, so "Smith, MD John" keeps first name John and credential MD instead of shredding MD into initials.
- The confidence pass keys punctuation-wrapped tokens the same way the parser does, so "NGUYEN, VI;" is flagged as ambiguous instead of slipping past on the trailing semicolon.
- German ordinal suffixes are recognized, so "Friedrich Wilhelm 2." keeps 2. as the suffix (the ordinal keys under the bare digit).
- Caseless-script names are not split into initials, so "Wang, 李明" keeps 李明 as the first name instead of splitting it into two initials.
- Comma-form initials use the whole input's casing, so "Smith, JM" splits JM into J and initial M (the mixed-case surname proves the signal) while all-caps "SMITH, JM" keeps Jm as a first name.
- Surname-first parsing handles a leading salutation and a credential-only tail, so "Dr. Kim Jong Un" keeps surname Kim (not the title) and "Kim Jong Un, MD" keeps surname Kim with credential MD instead of falling back to Western order.
- A comma inside a delimited nickname no longer bisects the name and survives into the nickname, for bracketed, quoted, and custom multi-character forms alike: "John (Bob, Jr) Doe", "John 'Bob, Jr' Doe", and "John <<Bob, Jr>> Doe" (with `['<<' => '>>']`) keep nickname "Bob, Jr", and the given-side "Smith, John (Jack, Robert)" keeps "Jack, Robert" whole.
- An all-caps token behind a preserved name token stays combined initials, so "John Paul JM Smith MD" keeps initials J M; an unknown credential is only recognized inside the contiguous run at the tail.
- Surname-first input with both a leading salutation and a credential-only comma tail keeps the surname, so "Dr. Kim Jong Un, MD" gives surname Kim, salutation Dr., and credential MD.
- Multibyte custom whitespace (U+3000, NBSP) no longer corrupts unrelated glyphs that share its bytes; the collapse pattern matches whole characters. A whitespace set that is not valid UTF-8 keeps the old bytewise semantics instead of warning on every parse.
- Invalid-UTF-8 nickname delimiter keys are ignored instead of emitting a compile warning per token.
- Nickname delimiters accept multibyte and multi-character opener/closer pairs, and empty-string delimiter keys are ignored instead of emitting a warning per parse.
- An elided surname particle survives instead of being read as an unterminated nickname or an initial, so "'t Hooft" keeps the leading particle.
- Spaced parentheses yield a clean nickname, so "John ( Bob ) Smith" gives nickname Bob without stray spaces, and a delimiter pair that cleans to nothing emits no nickname at all.
- A name part that normalizes to "0" survives `getAll()` and the string cast, so "Jane 0" is not silently dropped.
- `setWhitespace('')` no longer emits a warning per parse; an empty whitespace set simply skips the collapse step.

## [1.2.0] - 2026-06-27

### Added

- Dutch and Spanish surname particles (den, ten, los, las), so "van den Heuvel" and "de los Santos" keep the full surname.
- German (vom, zu, zum, zur) and French (le, des) particles in the default parser, so "vom Bruch" and "le Pen" parse without a language class.
- Portuguese (do, dos, das), Filipino joined (dela, delos, delas), and Italian (lo) surname particles, so "Joao dos Santos", "Maria dela Cruz", and "lo Russo" keep the full surname instead of orphaning the particle into the middle name.
- `setSurnameFirst(true)` reads comma-less names in CJK order (surname first), so "Mao Zedong" gives last "Mao". Opt-in; auto-detection from romanized text is not possible.

### Fixed

- Comma form "Last, First" no longer leaks a leading surname particle into the first name ("van der Berg, Johan" gives last "van der Berg", not first "Van Johan").
- A multi-particle surname with no first name keeps its leading particle ("von der Heide", "Dr. de la Cruz"), instead of reading it as the first name.
- A particle in a compound given name renders lowercase, matching surname prefixes ("Maria del Carmen" gives middle "del Carmen").

## [1.1.0] - 2026-06-24

### Added

- `Name::toArray()` returns every part under a fixed key set (empty string when absent), so unlike `getAll()` it needs no existence checks.
- `Name::getConfidence()` exposes the advisory confidence signal on the parsed result, derived from the same input the parser saw. `Parser::parse()` output is unchanged; the check is opt-in.
- Confidence now flags all-caps tokens that collide with Census surnames (II, III, IV, MBA) in uniform-case input, in addition to the existing name-leaning keys.
- Two-letter given names in all-caps input are kept as names instead of being split into initials; "JO ANDERSON" keeps first name Jo. Mixed-case combined initials like "JM Walker" still split.
- Comma input keeps a middle name after a second comma; "Smith, John, Robert" keeps Robert, while trailing and credential-only segments like "Smith, MD, PhD" still strip to suffixes.

### Changed

- Config setters (`setMaxCombinedInitials`, `setMaxSalutationIndex`, `setNicknameDelimiters`) take effect on a reused parser even when called after the first `parse()`, instead of using configuration cached on that first call.
- `getFullName()` and `toArray()['full_name']` no longer pad with a stray space when the first or last name is absent; "John" alone returns "John", not "John ".

### Fixed

- A lone bracket or quote token no longer crashes `parse()` with a TypeError; inputs like "(" or "Smith, (" return an empty Name instead of aborting the row.
- Multi-word salutation matching no longer accepts a partial tail, so "Smith, Her" keeps Her as the given name instead of reading it as "Her Honour", and no longer reads past the token list when a match shrinks it.

## [1.0.0] - 2026-06-07

### Added

- Casing-aware credential matching: an ALL-CAPS token reads as a credential, title or lower case as a name, so surnames like Do, Vi, Ma, and Ba no longer parse as suffixes.
- Nursing and allied-health credentials from the NPI registry (RN, NP, PharmD, APRN, PA-C, OTR/L, and 30+ more); first/last accuracy on 30k real names rose from 92.8% to 95.3%.
- `Confidence::assess()` flags names whose credential-vs-name split is undecidable from casing, for manual review.
- Expanded base credential and salutation dictionary (DDS, DO, DVM, PsyD, LCSW, Hon., roman numerals VI to X), from the CodeByZach fork.

### Changed

- Namespace is `Iliaal\NameParser` (was `TheIconic\NameParser`).
- Requires PHP 8.3+ and `ext-mbstring`. Tested through PHP 8.5.
- Tooling: PHPUnit 12, PHPStan 2 (level 9), PHP-CS-Fixer, GitHub Actions.

### Fixed

- Unclosed nickname delimiter no longer swallows the surname or leaks a stray bracket; "John (Bob Smith" keeps last name Smith (via tobyberster/name-parser).
- Multibyte initials are no longer corrupted; accented tokens like "É Durand" survive instead of becoming replacement characters.
- Trailing comma-separated credentials are no longer dropped; "Smith, John, MD, PhD" keeps both.
- Empty nickname no longer renders as "()" in the string cast of a name.
- `setWhitespace()` now trims the configured characters from the edges of the input.
- `setMaxSalutationIndex()` larger than the token count no longer emits undefined-array-key warnings.

[Unreleased]: https://github.com/iliaal/nameparser/compare/1.9.1...HEAD
[1.9.1]: https://github.com/iliaal/nameparser/compare/1.9.0...1.9.1
[1.9.0]: https://github.com/iliaal/nameparser/compare/1.8.0...1.9.0
[1.8.0]: https://github.com/iliaal/nameparser/compare/1.7.4...1.8.0
[1.7.4]: https://github.com/iliaal/nameparser/compare/1.7.3...1.7.4
[1.7.3]: https://github.com/iliaal/nameparser/compare/1.7.2...1.7.3
[1.7.2]: https://github.com/iliaal/nameparser/compare/1.7.1...1.7.2
[1.7.1]: https://github.com/iliaal/nameparser/compare/1.7.0...1.7.1
[1.7.0]: https://github.com/iliaal/nameparser/compare/1.6.0...1.7.0
[1.6.0]: https://github.com/iliaal/nameparser/compare/1.5.0...1.6.0
[1.5.0]: https://github.com/iliaal/nameparser/compare/1.4.1...1.5.0
[1.4.1]: https://github.com/iliaal/nameparser/compare/1.4.0...1.4.1
[1.4.0]: https://github.com/iliaal/nameparser/compare/v1.3.0...1.4.0
[1.3.0]: https://github.com/iliaal/nameparser/compare/v1.2.0...v1.3.0
[1.2.0]: https://github.com/iliaal/nameparser/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/iliaal/nameparser/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/iliaal/nameparser/releases/tag/v1.0.0
