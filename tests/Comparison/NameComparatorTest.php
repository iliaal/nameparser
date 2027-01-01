<?php

namespace Tests\Iliaal\NameParser\Comparison;

use Iliaal\NameParser\Comparison\Agreement;
use Iliaal\NameParser\Comparison\LatinFold;
use Iliaal\NameParser\Comparison\NameComparator;
use Iliaal\NameParser\Comparison\NameParts;
use Iliaal\NameParser\Comparison\Reason;
use Iliaal\NameParser\Language\German;
use Iliaal\NameParser\Name;
use Iliaal\NameParser\Parser;
use Iliaal\NameParser\Part\Initial;
use Iliaal\NameParser\Part\Lastname;
use Iliaal\NameParser\Part\Middlename;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class NameComparatorTest extends TestCase
{
    /**
     * @var list<array{string, string}>
     */
    private const array NICKNAMES = [
        ['Bob', 'Robert'],
        ['Bert', 'Albert'],
        ['Bert', 'Herbert'],
        ['Bill', 'William'],
        ['Jürgen', 'Jogi'],
    ];

    /**
     * @return array<string, array{NameParts, NameParts, Agreement, list<Reason>}>
     */
    public static function ruleProvider(): array
    {
        $parser = new Parser();
        $germanParser = new Parser([new German()]);

        return [
            // Unknown: Unreadable
            'invalid utf-8 in given' => [
                new NameParts("Arthur\xFF", 'Brooks'),
                new NameParts('Arthur', 'Brooks'),
                Agreement::Unknown,
                [Reason::Unreadable],
            ],
            'invalid utf-8 in surname' => [
                new NameParts('Arthur', "Brooks\x80"),
                new NameParts('Arthur', 'Brooks'),
                Agreement::Unknown,
                [Reason::Unreadable],
            ],
            'invalid utf-8 in middle' => [
                new NameParts('Arthur', 'Brooks', "Lee\xC0\xAF"),
                new NameParts('Arthur', 'Brooks'),
                Agreement::Unknown,
                [Reason::Unreadable],
            ],
            'invalid utf-8 in suffix' => [
                new NameParts('Arthur', 'Brooks', '', "\xED\xA0\x80"),
                new NameParts('Arthur', 'Brooks'),
                Agreement::Unknown,
                [Reason::Unreadable],
            ],
            'invalid utf-8 in nickname' => [
                new NameParts('Arthur', 'Brooks', '', '', "Art\xFE"),
                new NameParts('Arthur', 'Brooks'),
                Agreement::Unknown,
                [Reason::Unreadable],
            ],
            'part longer than 1024 bytes' => [
                new NameParts(str_repeat('a', 1025), 'Brooks'),
                new NameParts('Arthur', 'Brooks'),
                Agreement::Unknown,
                [Reason::Unreadable],
            ],
            'part of exactly 1024 bytes is readable' => [
                new NameParts(str_repeat('a', 1024), 'Brooks'),
                new NameParts(str_repeat('a', 1024), 'Brooks'),
                Agreement::Same,
                [],
            ],
            'unreadable takes priority over missing part' => [
                new NameParts("Arthur\xFF", ''),
                new NameParts('', 'Brooks'),
                Agreement::Unknown,
                [Reason::Unreadable],
            ],

            // Unknown: MissingPart
            'missing given name' => [
                new NameParts('', 'Brooks'),
                new NameParts('Arthur', 'Brooks'),
                Agreement::Unknown,
                [Reason::MissingPart],
            ],
            'missing surname' => [
                new NameParts('Arthur', ''),
                new NameParts('Arthur', 'Brooks'),
                Agreement::Unknown,
                [Reason::MissingPart],
            ],
            'punctuation-only given name' => [
                new NameParts('...---', 'Brooks'),
                new NameParts('Arthur', 'Brooks'),
                Agreement::Unknown,
                [Reason::MissingPart],
            ],
            'empty given with middle name still misses first name' => [
                new NameParts('', 'Brooks', 'Lee'),
                new NameParts('Lee', 'Brooks'),
                Agreement::Unknown,
                [Reason::MissingPart],
            ],

            // Unknown: DifferentScripts
            'cyrillic against latin' => [
                new NameParts('Иван', 'Петров'),
                new NameParts('Ivan', 'Petrov'),
                Agreement::Unknown,
                [Reason::DifferentScripts],
            ],
            'greek against latin' => [
                new NameParts('Νίκος', 'Πετρίδης'),
                new NameParts('Nikos', 'Petridis'),
                Agreement::Unknown,
                [Reason::DifferentScripts],
            ],
            'arabic against latin' => [
                new NameParts('أمين', 'حداد'),
                new NameParts('Amin', 'Haddad'),
                Agreement::Unknown,
                [Reason::DifferentScripts],
            ],
            'han against latin' => [
                new NameParts('太郎', '佐藤'),
                new NameParts('Taro', 'Sato'),
                Agreement::Unknown,
                [Reason::DifferentScripts],
            ],
            'cyrillic with latin suffix against latin still different scripts' => [
                new NameParts('Иван', 'Петров', '', 'Jr'),
                new NameParts('Ivan', 'Petrov'),
                Agreement::Unknown,
                [Reason::DifferentScripts],
            ],
            'same cyrillic script compares normally' => [
                new NameParts('Иван', 'Петров'),
                new NameParts('ИВАН', 'ПЕТРОВ'),
                Agreement::Same,
                [],
            ],
            'shared script compares normally' => [
                new NameParts('Иван', 'Brooks'),
                new NameParts('Ivan', 'Brooks'),
                Agreement::Different,
                [Reason::FirstName],
            ],

            // Folding: case, diacritics, special Latin letters, combining marks
            'case folding' => [
                new NameParts('Elena', 'Morales'),
                new NameParts('ELENA', 'MORALES'),
                Agreement::Same,
                [],
            ],
            'latin diacritics and special letters' => [
                new NameParts('Łukasz', 'Muñoz'),
                new NameParts('LUKASZ', 'MUNOZ'),
                Agreement::Same,
                [],
            ],
            'nordic stroke o and sharp s' => [
                new NameParts('Søren', 'Groß'),
                new NameParts('SOREN', 'GROSS'),
                Agreement::Same,
                [],
            ],
            'capital sharp s' => [
                new NameParts('Lukas', 'STRAẞE'),
                new NameParts('Lukas', 'Strasse'),
                Agreement::Same,
                [],
            ],
            'ligatures ae oe and thorn eth d-stroke dotless i' => [
                new NameParts('Ærlind Œster Þórin', 'Ðorđe ıbrahim'),
                new NameParts('Aerlind Oester Thorin', 'Dorde Ibrahim'),
                Agreement::Same,
                [],
            ],
            'turkish dotted capital I' => [
                new NameParts('İbrahim', 'Kaya'),
                new NameParts('Ibrahim', 'Kaya'),
                Agreement::Same,
                [],
            ],
            'decomposed combining marks after latin letter dropped' => [
                new NameParts("Re\u{0301}ne\u{0301}", "Mun\u{0303}oz"),
                new NameParts('Rene', 'Munoz'),
                Agreement::Same,
                [],
            ],
            'combining marks in non-latin script stay' => [
                new NameParts("И\u{0306}осиф", 'Петров'),
                new NameParts('Иосиф', 'Петров'),
                Agreement::Possible,
                [Reason::Spelling],
            ],
            'short non-latin mark difference stays different' => [
                new NameParts("И\u{0306}он", 'Петров'),
                new NameParts('Ион', 'Петров'),
                Agreement::Different,
                [Reason::FirstName],
            ],

            // Folding: umlaut / Nordic dual forms
            'umlaut matches expanded ue' => [
                new NameParts('Lukas', 'Müller'),
                new NameParts('Lukas', 'Mueller'),
                Agreement::Same,
                [],
            ],
            'umlaut matches stripped plain u' => [
                new NameParts('Lukas', 'Müller'),
                new NameParts('Lukas', 'MULLER'),
                Agreement::Same,
                [],
            ],
            'decomposed umlaut matches expanded ue' => [
                new NameParts('Lukas', "Mu\u{0308}ller"),
                new NameParts('Lukas', 'Mueller'),
                Agreement::Same,
                [],
            ],
            'all five dual-form letters a-umlaut o-umlaut u-umlaut o-stroke a-ring' => [
                new NameParts('Bärbel', 'Böhm Sørensen Åström'),
                new NameParts('Baerbel', 'Boehm Soerensen Aastroem'),
                Agreement::Same,
                [],
            ],
            'mueller against muller without umlaut is spelling not same' => [
                new NameParts('Lukas', 'Mueller'),
                new NameParts('Lukas', 'Muller'),
                Agreement::Possible,
                [Reason::Spelling],
            ],
            'short aake against ake without ring is spelling not same' => [
                new NameParts('Aake', 'Lindholm'),
                new NameParts('Ake', 'Lindholm'),
                Agreement::Possible,
                [Reason::Spelling],
            ],
            'short a-ring matches both aake and ake' => [
                new NameParts('Åke', 'Lindholm'),
                new NameParts('Aake', 'Lindholm'),
                Agreement::Same,
                [],
            ],

            // Folding: apostrophes, periods, separators
            'all apostrophe kinds disappear' => [
                new NameParts('Liam', "O'Neil O\u{2019}Neil O\u{2018}Neil O\u{02BC}Neil O`Neil"),
                new NameParts('Liam', 'ONEIL ONEIL ONEIL ONEIL ONEIL'),
                Agreement::Same,
                [],
            ],
            'periods disappear and punctuation separates words' => [
                new NameParts('Claire', 'St. John-Vega'),
                new NameParts('Claire', 'ST JOHN VEGA'),
                Agreement::Same,
                [],
            ],

            // Folding: generational suffixes & given holding middle names
            'embedded suffix at end of given' => [
                new NameParts('Arthur Jr', 'Brooks'),
                new NameParts('Arthur', 'Brooks', '', 'Jr.'),
                Agreement::Same,
                [],
            ],
            'embedded suffix at end of surname' => [
                new NameParts('Arthur', 'Brooks, Jr.'),
                new NameParts('Arthur', 'Brooks', '', 'Junior'),
                Agreement::Same,
                [],
            ],
            'embedded suffix at end of middle' => [
                new NameParts('Arthur', 'Brooks', 'Lee III'),
                new NameParts('Arthur', 'Brooks', 'Lee', '3rd'),
                Agreement::Same,
                [],
            ],
            'embedded suffix not stripped if nothing remains in given' => [
                new NameParts('Jr', 'Brooks'),
                new NameParts('Jr.', 'Brooks'),
                Agreement::Same,
                [],
            ],
            'embedded suffix not stripped if nothing remains in surname' => [
                new NameParts('Arthur', 'Jr'),
                new NameParts('Arthur', 'Jr.'),
                Agreement::Same,
                [],
            ],
            'embedded suffix vii in surname matches field 7th' => [
                new NameParts('Arthur', 'Brooks VII'),
                new NameParts('Arthur', 'Brooks', '', '7th'),
                Agreement::Same,
                [],
            ],
            'embedded suffix viii in middle contradicts field vii' => [
                new NameParts('Arthur', 'Brooks', 'Lee VIII'),
                new NameParts('Arthur', 'Brooks', 'Lee', 'VII'),
                Agreement::Different,
                [Reason::Suffix],
            ],
            'non-embedded generational word I stays middle initial' => [
                new NameParts('Arthur I', 'Brooks'),
                new NameParts('Arthur', 'Brooks', '', 'I'),
                Agreement::Same,
                [Reason::MiddleMissing, Reason::SuffixMissing],
            ],
            'non-embedded generational word V stays middle initial' => [
                new NameParts('Arthur V', 'Brooks'),
                new NameParts('Arthur', 'Brooks', '', 'V'),
                Agreement::Same,
                [Reason::MiddleMissing, Reason::SuffixMissing],
            ],
            'non-embedded generational word VI stays middle name' => [
                new NameParts('Arthur Vi', 'Brooks'),
                new NameParts('Arthur', 'Brooks', '', 'VI'),
                Agreement::Same,
                [Reason::MiddleMissing, Reason::SuffixMissing],
            ],
            'non-embedded generational word IX stays middle name' => [
                new NameParts('Arthur Ix', 'Brooks'),
                new NameParts('Arthur', 'Brooks', '', 'IX'),
                Agreement::Same,
                [Reason::MiddleMissing, Reason::SuffixMissing],
            ],
            'non-embedded generational word X stays middle initial' => [
                new NameParts('Arthur X', 'Brooks'),
                new NameParts('Arthur', 'Brooks', '', 'X'),
                Agreement::Same,
                [Reason::MiddleMissing, Reason::SuffixMissing],
            ],
            'non-generational suffix credentials ignored' => [
                new NameParts('Claire', 'Bennett', '', 'MD RN'),
                new NameParts('Claire', 'Bennett', '', 'PhD'),
                Agreement::Same,
                [],
            ],
            'generational suffix mixed with credentials in suffix field' => [
                new NameParts('Arthur', 'Brooks', '', 'MD, 4th'),
                new NameParts('Arthur', 'Brooks', '', 'IV, RN'),
                Agreement::Same,
                [],
            ],
            'given field holding middle names precedes middle field' => [
                new NameParts('Robert Lee', 'Miller', 'Alan'),
                new NameParts('Robert', 'Miller', 'Lee Alan'),
                Agreement::Same,
                [],
            ],

            // Surname rules
            'surname same ordered words with alternate forms' => [
                new NameParts('Elena', 'Müller Vega'),
                new NameParts('Elena', 'Mueller Vega'),
                Agreement::Same,
                [],
            ],
            'surname same number of words with different join boundaries' => [
                new NameParts('Elena', 'De La CruzGarcia'),
                new NameParts('Elena', 'Dela Cruz Garcia'),
                Agreement::Same,
                [],
            ],
            'surname same number of words without a valid join' => [
                new NameParts('Elena', 'De La CruzGarcia'),
                new NameParts('Elena', 'Dela Cruz Rivera'),
                Agreement::Different,
                [Reason::Surname],
            ],
            'surname equal when written together' => [
                new NameParts('Elena', 'De La Cruz'),
                new NameParts('Elena', 'Delacruz'),
                Agreement::Same,
                [],
            ],
            'surname leading single letter joins in O Brien against OBrien' => [
                new NameParts('Arthur', 'O Brien'),
                new NameParts('Arthur', 'OBrien'),
                Agreement::Same,
                [],
            ],
            'surname leading single letter joins in D Angelo against DAngelo' => [
                new NameParts('Arthur', 'D Angelo'),
                new NameParts('Arthur', 'DAngelo'),
                Agreement::Same,
                [],
            ],
            'surname trailing single letter does not join as same' => [
                new NameParts('Arthur', 'Lee E'),
                new NameParts('Arthur', 'Leee'),
                Agreement::Different,
                [Reason::Surname],
            ],
            'surname trailing single letter on longer name falls back to spelling not same' => [
                new NameParts('Arthur', 'Brien O'),
                new NameParts('Arthur', 'Brieno'),
                Agreement::Possible,
                [Reason::Spelling],
            ],
            'surname two leading single letters do not join multi-letter word as same' => [
                new NameParts('Arthur', 'O D Brien'),
                new NameParts('Arthur', 'ODBrien'),
                Agreement::Possible,
                [Reason::Spelling],
            ],
            'surname umlaut single letter opens join' => [
                new NameParts('Arthur', 'Ø Brien'),
                new NameParts('Arthur', 'OEBrien'),
                Agreement::Same,
                [],
            ],
            'surname same words in another order' => [
                new NameParts('Elena', 'Morales Vega'),
                new NameParts('Elena', 'Vega Morales'),
                Agreement::Same,
                [Reason::SurnameOrder],
            ],
            'surname order respects word multiplicity' => [
                new NameParts('Elena', 'Vega Vega Morales'),
                new NameParts('Elena', 'Vega Morales Morales'),
                Agreement::Possible,
                [Reason::SurnamePart],
            ],
            'surname order with dual-form umlauts' => [
                new NameParts('Lukas', 'Müller Weber'),
                new NameParts('Lukas', 'Weber Mueller'),
                Agreement::Same,
                [Reason::SurnameOrder],
            ],
            'surname subset hyphenated' => [
                new NameParts('Elena', 'Ibarrola'),
                new NameParts('Elena', 'Ibarrola-Sandovar'),
                Agreement::Possible,
                [Reason::SurnamePart],
            ],
            'surname subset with particle' => [
                new NameParts('Claire', 'Horn'),
                new NameParts('Claire', 'Van Horn'),
                Agreement::Possible,
                [Reason::SurnamePart],
            ],
            'surname near spelling' => [
                new NameParts('Claire', 'Bennett'),
                new NameParts('Claire', 'Bennet'),
                Agreement::Possible,
                [Reason::Spelling],
            ],
            'compound surname near spelling' => [
                new NameParts('Claire', 'Van Horn'),
                new NameParts('Claire', 'Von Horn'),
                Agreement::Possible,
                [Reason::Spelling],
            ],
            'surname order dual-form bipartite matching succeeds' => [
                new NameParts('Lukas', 'Müller Muller'),
                new NameParts('Lukas', 'Muller Mueller'),
                Agreement::Same,
                [Reason::SurnameOrder],
            ],
            'surname order dual-form bipartite matching rejects impossible pairing' => [
                new NameParts('Lukas', 'Müller Muller'),
                new NameParts('Lukas', 'Mueller Mueller'),
                Agreement::Possible,
                [Reason::SurnamePart],
            ],
            'surname different' => [
                new NameParts('Claire', 'Bennett'),
                new NameParts('Claire', 'Novak'),
                Agreement::Different,
                [Reason::Surname],
            ],

            // First name rules
            'all given words equal written together' => [
                new NameParts('Mary Ann', 'Carter'),
                new NameParts('Maryann', 'Carter'),
                Agreement::Same,
                [],
            ],
            'given two-letter words join in Jo Ann against Joann' => [
                new NameParts('Jo Ann', 'Carter'),
                new NameParts('Joann', 'Carter'),
                Agreement::Same,
                [],
            ],
            'given multi-word step join in Mary Ann Lee against Maryann Lee' => [
                new NameParts('Mary Ann Lee', 'Carter'),
                new NameParts('Maryann Lee', 'Carter'),
                Agreement::Same,
                [],
            ],
            'given all single-letter initials join in J R against JR' => [
                new NameParts('J. R.', 'Carter'),
                new NameParts('JR', 'Carter'),
                Agreement::Same,
                [],
            ],
            'given join of 8 words succeeds' => [
                new NameParts('Aa Bb Cc Dd Ee Ff Gg Hh', 'Carter'),
                new NameParts('Aabbccddeeffgghh', 'Carter'),
                Agreement::Same,
                [],
            ],
            'given join of 9 words does not join' => [
                new NameParts('Aa Bb Cc Dd Ee Ff Gg Hh Ii', 'Carter'),
                new NameParts('Aabbccddeeffgghhii', 'Carter'),
                Agreement::Different,
                [Reason::FirstName],
            ],
            'given same word count with different join boundaries' => [
                new NameParts('Mary Anne BobJones', 'Carter'),
                new NameParts('MaryAnne Bob Jones', 'Carter'),
                Agreement::Same,
                [],
            ],
            'given joined words Jo Ann against Joan N is different' => [
                new NameParts('Jo Ann', 'Carter'),
                new NameParts('Joan N.', 'Carter'),
                Agreement::Different,
                [Reason::FirstName],
            ],
            'given joined words Joan N against Joann is spelling not same' => [
                new NameParts('Joan N.', 'Carter'),
                new NameParts('Joann', 'Carter'),
                Agreement::Possible,
                [Reason::MiddleMissing, Reason::Spelling],
            ],
            'given joined words Mary E against Marye is different' => [
                new NameParts('Mary E.', 'Carter'),
                new NameParts('Marye', 'Carter'),
                Agreement::Different,
                [Reason::FirstName],
            ],
            'given leading single letter does not join into word' => [
                new NameParts('A. Ron', 'Carter'),
                new NameParts('Aron', 'Carter'),
                Agreement::Possible,
                [Reason::FirstInitial, Reason::MiddleMissing],
            ],
            'given umlaut dual form join then match succeeds in both orders' => [
                new NameParts('Åå Bb', 'Brooks'),
                new NameParts('Aa Aa Bb', 'Brooks'),
                Agreement::Same,
                [],
            ],
            'given umlaut dual form match then join succeeds in both orders' => [
                new NameParts('Åå Aabb', 'Brooks'),
                new NameParts('Aa Aa Bb', 'Brooks'),
                Agreement::Same,
                [],
            ],
            'given umlaut single letter does not close join' => [
                new NameParts('Mary Ö.', 'Carter'),
                new NameParts('Maryoe', 'Carter'),
                Agreement::Different,
                [Reason::FirstName],
            ],
            'listed nickname pair' => [
                new NameParts('Bob', 'Miller'),
                new NameParts('Robert', 'Miller'),
                Agreement::Same,
                [Reason::Nickname],
            ],
            'listed nickname pair with umlaut' => [
                new NameParts('Juergen', 'Weber'),
                new NameParts('Jogi', 'Weber'),
                Agreement::Same,
                [Reason::Nickname],
            ],
            'nickname field equals other first name' => [
                new NameParts('Thomas', 'Carter', '', '', 'Tom'),
                new NameParts('Tom', 'Carter'),
                Agreement::Same,
                [Reason::Nickname],
            ],
            'nickname field with valid multi-word join matches first' => [
                new NameParts('Thomas', 'Carter', '', '', 'Mary Ann'),
                new NameParts('Maryann', 'Carter'),
                Agreement::Same,
                [Reason::Nickname],
            ],
            'nickname field with all-initial join matches first' => [
                new NameParts('Thomas', 'Carter', '', '', 'J. R.'),
                new NameParts('JR', 'Carter'),
                Agreement::Same,
                [Reason::Nickname],
            ],
            'nickname field with trailing single letter does not join to match first' => [
                new NameParts('Thomas', 'Carter', '', '', 'Joan N.'),
                new NameParts('Joann', 'Carter'),
                Agreement::Different,
                [Reason::FirstName],
            ],
            'equal first names ignore nickname field' => [
                new NameParts('Thomas', 'Carter', '', '', 'Tom'),
                new NameParts('Thomas', 'Carter'),
                Agreement::Same,
                [],
            ],
            'nicknames are never chained' => [
                new NameParts('Albert', 'Carter'),
                new NameParts('Herbert', 'Carter'),
                Agreement::Different,
                [Reason::FirstName],
            ],
            'same nickname field with different first names is different' => [
                new NameParts('Thomas', 'Carter', '', '', 'Skip'),
                new NameParts('Martin', 'Carter', '', '', 'Skip'),
                Agreement::Different,
                [Reason::FirstName],
            ],
            'first initial' => [
                new NameParts('R.', 'Miller'),
                new NameParts('Robert', 'Miller'),
                Agreement::Possible,
                [Reason::FirstInitial],
            ],
            'cyrillic first initial' => [
                new NameParts('И.', 'Петров'),
                new NameParts('Иван', 'Петров'),
                Agreement::Possible,
                [Reason::FirstInitial],
            ],
            'decomposed non-latin base letter is not initial of marked letter' => [
                new NameParts('И.', 'Петров'),
                new NameParts("И\u{0306}осиф", 'Петров'),
                Agreement::Different,
                [Reason::FirstName],
            ],
            'digit is not an initial' => [
                new NameParts('1', 'Brooks'),
                new NameParts('123', 'Brooks'),
                Agreement::Different,
                [Reason::FirstName],
            ],
            'initial of listed nickname partner is different' => [
                new NameParts('B.', 'Miller'),
                new NameParts('Robert', 'Miller'),
                Agreement::Different,
                [Reason::FirstName],
            ],
            'known by middle name' => [
                new NameParts('Dana', 'Brooks'),
                new NameParts('Robert Dana', 'Brooks'),
                Agreement::Possible,
                [Reason::KnownByMiddleName],
            ],
            'known by middle name after initial' => [
                new NameParts('R. Dana', 'Brooks'),
                new NameParts('Dana', 'Brooks'),
                Agreement::Possible,
                [Reason::KnownByMiddleName],
            ],
            'known by middle name with matching remaining middle' => [
                new NameParts('Dana', 'Brooks', 'Lee'),
                new NameParts('Robert', 'Brooks', 'Dana Lee'),
                Agreement::Possible,
                [Reason::KnownByMiddleName],
            ],
            'known by middle name with conflicting remaining middle' => [
                new NameParts('Dana', 'Brooks', 'Marie'),
                new NameParts('Robert', 'Brooks', 'Dana Lee'),
                Agreement::Different,
                [Reason::MiddleName],
            ],
            'known by middle name mutually swapped first and middle' => [
                new NameParts('Robert', 'Brooks', 'Dana'),
                new NameParts('Dana', 'Brooks', 'Robert'),
                Agreement::Possible,
                [Reason::KnownByMiddleName],
            ],
            'known by middle name with extra missing middle' => [
                new NameParts('Robert', 'Brooks', 'Alan Dana'),
                new NameParts('Dana', 'Brooks'),
                Agreement::Possible,
                [Reason::MiddleMissing, Reason::KnownByMiddleName],
            ],
            'first name spelling' => [
                new NameParts('Stephen', 'Brooks'),
                new NameParts('Stephan', 'Brooks'),
                Agreement::Possible,
                [Reason::Spelling],
            ],
            'first name different skips middle comparison' => [
                new NameParts('Arthur', 'Brooks', 'A.'),
                new NameParts('Martin', 'Brooks', 'B.'),
                Agreement::Different,
                [Reason::FirstName],
            ],

            // Middle name rules
            'middle missing on one side' => [
                new NameParts('Robert', 'Miller'),
                new NameParts('Robert', 'Miller', 'Lee'),
                Agreement::Same,
                [Reason::MiddleMissing],
            ],
            'middle initial fits full middle name' => [
                new NameParts('Robert', 'Miller', 'A.'),
                new NameParts('Robert', 'Miller', 'Alan'),
                Agreement::Same,
                [Reason::MiddleInitial],
            ],
            'middle nickname fits' => [
                new NameParts('Arthur', 'Brooks', 'Bob'),
                new NameParts('Arthur', 'Brooks', 'Robert'),
                Agreement::Same,
                [Reason::Nickname],
            ],
            'shorter middle list fits into longer in order with leftovers' => [
                new NameParts('Arthur', 'Brooks', 'A. Lee'),
                new NameParts('Arthur', 'Brooks', 'Alan James Lee'),
                Agreement::Same,
                [Reason::MiddleInitial, Reason::MiddleMissing],
            ],
            'middle combines nickname initial and missing in enum order' => [
                new NameParts('Arthur', 'Brooks', 'A. Bob'),
                new NameParts('Arthur', 'Brooks', 'Alan James Robert'),
                Agreement::Same,
                [Reason::Nickname, Reason::MiddleInitial, Reason::MiddleMissing],
            ],
            'middle combines spelling and initial' => [
                new NameParts('Arthur', 'Brooks', 'Robret A.'),
                new NameParts('Arthur', 'Brooks', 'Robert Alan'),
                Agreement::Possible,
                [Reason::MiddleInitial, Reason::Spelling],
            ],
            'middle alignment prefers exact over initial' => [
                new NameParts('Arthur', 'Brooks', 'Alan'),
                new NameParts('Arthur', 'Brooks', 'A. Alan'),
                Agreement::Same,
                [Reason::MiddleMissing],
            ],
            'middle alignment prefers exact over spelling' => [
                new NameParts('Arthur', 'Brooks', 'Robert'),
                new NameParts('Arthur', 'Brooks', 'Robret Robert'),
                Agreement::Same,
                [Reason::MiddleMissing],
            ],
            'middle near word is possible spelling' => [
                new NameParts('Arthur', 'Brooks', 'Robret'),
                new NameParts('Arthur', 'Brooks', 'Robert'),
                Agreement::Possible,
                [Reason::Spelling],
            ],
            'middle name contradiction' => [
                new NameParts('Arthur', 'Brooks', 'A.'),
                new NameParts('Arthur', 'Brooks', 'B.'),
                Agreement::Different,
                [Reason::MiddleName],
            ],
            'middle names out of order contradict' => [
                new NameParts('Arthur', 'Brooks', 'Alan Lee'),
                new NameParts('Arthur', 'Brooks', 'Lee Alan'),
                Agreement::Different,
                [Reason::MiddleName],
            ],
            'middle compared when first name is possible' => [
                new NameParts('R.', 'Miller', 'A.'),
                new NameParts('Robert', 'Miller', 'B.'),
                Agreement::Different,
                [Reason::MiddleName],
            ],

            // Suffix rules
            'suffix missing on one side' => [
                new NameParts('Arthur', 'Brooks', '', 'Jr'),
                new NameParts('Arthur', 'Brooks'),
                Agreement::Same,
                [Reason::SuffixMissing],
            ],
            'suffix synonyms senior and sr' => [
                new NameParts('Arthur', 'Brooks', '', 'Senior'),
                new NameParts('Arthur', 'Brooks', '', 'Sr.'),
                Agreement::Same,
                [],
            ],
            'suffix synonyms 2nd and ii' => [
                new NameParts('Arthur', 'Brooks', '', '2nd'),
                new NameParts('Arthur', 'Brooks', '', 'II'),
                Agreement::Same,
                [],
            ],
            'suffix synonyms 5th and v' => [
                new NameParts('Arthur', 'Brooks', '', '5th'),
                new NameParts('Arthur', 'Brooks', '', 'V'),
                Agreement::Same,
                [],
            ],
            'suffix vi matches vi' => [
                new NameParts('Arthur', 'Brooks', '', 'VI'),
                new NameParts('Arthur', 'Brooks', '', 'vi'),
                Agreement::Same,
                [],
            ],
            'suffix jr against ii is possible' => [
                new NameParts('Arthur', 'Brooks', '', 'Jr'),
                new NameParts('Arthur', 'Brooks', '', 'II'),
                Agreement::Possible,
                [Reason::Suffix],
            ],
            'suffix junior against 2nd is possible' => [
                new NameParts('Arthur', 'Brooks', '', 'Junior'),
                new NameParts('Arthur', 'Brooks', '', '2nd'),
                Agreement::Possible,
                [Reason::Suffix],
            ],
            'suffix jr against sr is different' => [
                new NameParts('Arthur', 'Brooks', '', 'Jr'),
                new NameParts('Arthur', 'Brooks', '', 'Sr'),
                Agreement::Different,
                [Reason::Suffix],
            ],
            'suffix i against 1st is same' => [
                new NameParts('Arthur', 'Brooks', '', 'I'),
                new NameParts('Arthur', 'Brooks', '', '1st'),
                Agreement::Same,
                [],
            ],
            'suffix 6th against vi is same' => [
                new NameParts('Arthur', 'Brooks', '', '6th'),
                new NameParts('Arthur', 'Brooks', '', 'VI'),
                Agreement::Same,
                [],
            ],
            'suffix 7th against vii is same' => [
                new NameParts('Arthur', 'Brooks', '', '7th'),
                new NameParts('Arthur', 'Brooks', '', 'VII'),
                Agreement::Same,
                [],
            ],
            'suffix 8th against viii is same' => [
                new NameParts('Arthur', 'Brooks', '', '8th'),
                new NameParts('Arthur', 'Brooks', '', 'VIII'),
                Agreement::Same,
                [],
            ],
            'suffix 9th against ix is same' => [
                new NameParts('Arthur', 'Brooks', '', '9th'),
                new NameParts('Arthur', 'Brooks', '', 'IX'),
                Agreement::Same,
                [],
            ],
            'suffix 10th against x is same' => [
                new NameParts('Arthur', 'Brooks', '', '10th'),
                new NameParts('Arthur', 'Brooks', '', 'X'),
                Agreement::Same,
                [],
            ],
            'suffix i against ii is different' => [
                new NameParts('Arthur', 'Brooks', '', 'I'),
                new NameParts('Arthur', 'Brooks', '', 'II'),
                Agreement::Different,
                [Reason::Suffix],
            ],
            'suffix v against vi is different' => [
                new NameParts('Arthur', 'Brooks', '', 'V'),
                new NameParts('Arthur', 'Brooks', '', 'VI'),
                Agreement::Different,
                [Reason::Suffix],
            ],
            'suffix vi against vii is different' => [
                new NameParts('Arthur', 'Brooks', '', 'VI'),
                new NameParts('Arthur', 'Brooks', '', 'VII'),
                Agreement::Different,
                [Reason::Suffix],
            ],
            'suffix vii against viii is different' => [
                new NameParts('Arthur', 'Brooks', '', 'VII'),
                new NameParts('Arthur', 'Brooks', '', 'VIII'),
                Agreement::Different,
                [Reason::Suffix],
            ],
            'suffix ix against x is different' => [
                new NameParts('Arthur', 'Brooks', '', 'IX'),
                new NameParts('Arthur', 'Brooks', '', 'X'),
                Agreement::Different,
                [Reason::Suffix],
            ],
            'suffix 1st against 10th is different' => [
                new NameParts('Arthur', 'Brooks', '', '1st'),
                new NameParts('Arthur', 'Brooks', '', '10th'),
                Agreement::Different,
                [Reason::Suffix],
            ],
            'uppercase dotted middle initials J.R. against J.S. differ' => [
                new NameParts('JOHN', 'SMITH', 'J.R.'),
                new NameParts('JOHN', 'SMITH', 'J.S.'),
                Agreement::Different,
                [Reason::MiddleName],
            ],
            'dotted middle initials J.R. match spaced initials' => [
                new NameParts('John', 'Smith', 'J.R.'),
                new NameParts('John', 'Smith', 'J R'),
                Agreement::Same,
                [],
            ],
            'dotted initials followed by junior keep the suffix' => [
                new NameParts('John', 'Smith', 'J.R. Jr.'),
                new NameParts('John', 'Smith', 'J.R.', 'Sr'),
                Agreement::Different,
                [Reason::Suffix],
            ],
            'dotted given initials followed by a punctuation-only middle remain initials' => [
                new NameParts('John J.R.', 'Smith', '()'),
                new NameParts('John J.S.', 'Smith'),
                Agreement::Different,
                [Reason::MiddleName],
            ],
            'dotted given initials followed by Unicode whitespace remain initials' => [
                new NameParts('John I.I.', 'Smith', "\u{00A0}"),
                new NameParts('John I.J.', 'Smith'),
                Agreement::Different,
                [Reason::MiddleName],
            ],
            'dotted middle initials before trailing punctuation remain initials' => [
                new NameParts('John', 'Smith', 'J.R. ()'),
                new NameParts('John', 'Smith', 'J.S.'),
                Agreement::Different,
                [Reason::MiddleName],
            ],
            'dotted given initials before trailing punctuation remain initials' => [
                new NameParts('John V.I.I. -', 'Smith'),
                new NameParts('John V.I.J.', 'Smith'),
                Agreement::Different,
                [Reason::MiddleName],
            ],
            'nested wrappers around dotted initials do not turn them into suffixes' => [
                new NameParts('John', 'Smith', '([J.R.])'),
                new NameParts('John', 'Smith', 'J.S.'),
                Agreement::Different,
                [Reason::MiddleName],
            ],
            'plain junior before ignored middle still compares as a suffix' => [
                new NameParts('John JR', 'Smith', '()'),
                new NameParts('John', 'Smith', '', 'Sr'),
                Agreement::Different,
                [Reason::Suffix],
            ],
            'plain junior in middle before trailing punctuation still compares as a suffix' => [
                new NameParts('John', 'Smith', 'Jr. ()'),
                new NameParts('John', 'Smith', '', 'Sr'),
                Agreement::Different,
                [Reason::Suffix],
            ],
            'real middle words still decide whether a trailing suffix is embedded' => [
                new NameParts('John J.R.', 'Smith', 'Lee Jr.'),
                new NameParts('John J.R. Lee', 'Smith', '', 'Sr'),
                Agreement::Different,
                [Reason::Suffix],
            ],
            'suffix jnr against snr is different' => [
                new NameParts('John', 'Smith', '', 'JNR'),
                new NameParts('John', 'Smith', '', 'SNR'),
                Agreement::Different,
                [Reason::Suffix],
            ],
            'suffix jnr against junior is same' => [
                new NameParts('John', 'Smith', '', 'Jnr'),
                new NameParts('John', 'Smith', '', 'Junior'),
                Agreement::Same,
                [],
            ],
            'suffix x against xi is different' => [
                new NameParts('John', 'Smith', '', 'X'),
                new NameParts('John', 'Smith', '', 'XI'),
                Agreement::Different,
                [Reason::Suffix],
            ],
            'suffix xii against 12th is same' => [
                new NameParts('John', 'Smith', '', 'XII'),
                new NameParts('John', 'Smith', '', '12th'),
                Agreement::Same,
                [],
            ],
            'suffix jr iii against jr iv is possible' => [
                new NameParts('John', 'Smith', '', 'Jr III'),
                new NameParts('John', 'Smith', '', 'Jr IV'),
                Agreement::Possible,
                [Reason::Suffix],
            ],
            'parsed jnr and snr before the surname still count beside iii' => [
                NameParts::fromName($parser->parse('John Jnr Smith III')),
                NameParts::fromName($parser->parse('John Snr Smith III')),
                Agreement::Possible,
                [Reason::Suffix],
            ],
            'parsed suffix vi against vii is different' => [
                NameParts::fromName($parser->parse('Arthur Brooks VI')),
                NameParts::fromName($parser->parse('Arthur Brooks VII')),
                Agreement::Different,
                [Reason::Suffix],
            ],
            'parsed suffix vii against viii is different' => [
                NameParts::fromName($parser->parse('Arthur Brooks VII')),
                NameParts::fromName($parser->parse('Arthur Brooks VIII')),
                Agreement::Different,
                [Reason::Suffix],
            ],
            'parsed german ordinal 1. against 2. is different' => [
                NameParts::fromName($germanParser->parse('Karl Schmidt 1.')),
                NameParts::fromName($germanParser->parse('Karl Schmidt 2.')),
                Agreement::Different,
                [Reason::Suffix],
            ],
            'parsed german ordinal 1. against i is same' => [
                NameParts::fromName($germanParser->parse('Karl Schmidt 1.')),
                NameParts::fromName($germanParser->parse('Karl Schmidt I')),
                Agreement::Same,
                [],
            ],
            'german ordinal 2. against ii is same' => [
                new NameParts('Karl', 'Schmidt', '', '2.'),
                new NameParts('Karl', 'Schmidt', '', 'II'),
                Agreement::Same,
                [],
            ],
            'german ordinal 3. against iii is same' => [
                new NameParts('Karl', 'Schmidt', '', '3.'),
                new NameParts('Karl', 'Schmidt', '', 'III'),
                Agreement::Same,
                [],
            ],
            'german ordinal 4. against iv is same' => [
                new NameParts('Karl', 'Schmidt', '', '4.'),
                new NameParts('Karl', 'Schmidt', '', 'IV'),
                Agreement::Same,
                [],
            ],
            'german ordinal 5. against v is same' => [
                new NameParts('Karl', 'Schmidt', '', '5.'),
                new NameParts('Karl', 'Schmidt', '', 'V'),
                Agreement::Same,
                [],
            ],
            'german ordinal 2. against jr is possible' => [
                new NameParts('Karl', 'Schmidt', '', '2.'),
                new NameParts('Karl', 'Schmidt', '', 'Jr'),
                Agreement::Possible,
                [Reason::Suffix],
            ],
            'parsed leading initial J Robert Miller against Robert James Miller' => [
                NameParts::fromName($parser->parse('J. Robert Miller')),
                NameParts::fromName($parser->parse('Robert James Miller')),
                Agreement::Possible,
                [Reason::MiddleMissing, Reason::KnownByMiddleName],
            ],
            'parsed leading initial J Robert Miller against Robert Miller' => [
                NameParts::fromName($parser->parse('J. Robert Miller')),
                NameParts::fromName($parser->parse('Robert Miller')),
                Agreement::Possible,
                [Reason::KnownByMiddleName],
            ],
            'parsed leading initial J Robert Miller against James Robert Miller' => [
                NameParts::fromName($parser->parse('J. Robert Miller')),
                NameParts::fromName($parser->parse('James Robert Miller')),
                Agreement::Possible,
                [Reason::FirstInitial],
            ],

            // WordPlacement rules
            'word placement swapped given and surname' => [
                new NameParts('Brooks', 'Arthur'),
                new NameParts('Arthur', 'Brooks'),
                Agreement::Possible,
                [Reason::WordPlacement],
            ],
            'word placement shifted middle into surname' => [
                new NameParts('Mary Ann', 'Carter'),
                new NameParts('Mary', 'Ann Carter'),
                Agreement::Possible,
                [Reason::WordPlacement],
            ],
            'word placement with dual-form umlaut' => [
                new NameParts('Müller', 'Lukas'),
                new NameParts('Lukas', 'Mueller'),
                Agreement::Possible,
                [Reason::WordPlacement],
            ],
            'word placement with suffix missing' => [
                new NameParts('Brooks', 'Arthur', '', 'Jr'),
                new NameParts('Arthur', 'Brooks'),
                Agreement::Possible,
                [Reason::WordPlacement, Reason::SuffixMissing],
            ],
            'word placement does not override suffix contradiction' => [
                new NameParts('Brooks', 'Arthur', '', 'Jr'),
                new NameParts('Arthur', 'Brooks', '', 'Sr'),
                Agreement::Different,
                [Reason::Suffix],
            ],
            'word placement does not override middle contradiction' => [
                new NameParts('Arthur', 'Brooks', 'A B C'),
                new NameParts('Arthur', 'A Brooks', 'C B'),
                Agreement::Different,
                [Reason::MiddleName],
            ],

            // Different lists only contradicting reasons
            'different drops non-contradicting nickname and suffix missing' => [
                new NameParts('Bob', 'Miller', '', 'Jr'),
                new NameParts('Robert', 'Carter'),
                Agreement::Different,
                [Reason::Surname],
            ],
            'different drops possible suffix jr vs ii when middle contradicts' => [
                new NameParts('R.', 'Miller', 'A.', 'Jr'),
                new NameParts('Robert', 'Miller', 'B.', 'II'),
                Agreement::Different,
                [Reason::MiddleName],
            ],
            'different keeps multiple contradicting reasons in enum order' => [
                new NameParts('Arthur', 'Brooks', '', 'Jr'),
                new NameParts('Martin', 'Carter', '', 'Sr'),
                Agreement::Different,
                [Reason::FirstName, Reason::Surname, Reason::Suffix],
            ],
            'duplicate spelling reason from first and surname appears once' => [
                new NameParts('Robret', 'Smyth'),
                new NameParts('Robert', 'Smith'),
                Agreement::Possible,
                [Reason::Spelling],
            ],

            // near() exact boundaries
            'short given name with one added letter is spelling' => [
                new NameParts('Alan', 'Brooks'),
                new NameParts('Allan', 'Brooks'),
                Agreement::Possible,
                [Reason::Spelling],
            ],
            'swapped fields with close first names are word placement' => [
                new NameParts('Bryan', 'Ryan Lee', 'James'),
                new NameParts('Ryan', 'Bryan James', 'Lee'),
                Agreement::Possible,
                [Reason::WordPlacement],
            ],
            'short given name with added digit stays different' => [
                new NameParts('Jon', 'Miller'),
                new NameParts('Jon2', 'Miller'),
                Agreement::Different,
                [Reason::FirstName],
            ],
            'short given names Jon and John are spelling' => [
                new NameParts('Jon', 'Miller'),
                new NameParts('John', 'Miller'),
                Agreement::Possible,
                [Reason::Spelling],
            ],
            'short given names Eric and Erik are spelling' => [
                new NameParts('Eric', 'Miller'),
                new NameParts('Erik', 'Miller'),
                Agreement::Possible,
                [Reason::Spelling],
            ],
            'short given names with another letter stay different' => [
                new NameParts('Mark', 'Miller'),
                new NameParts('Mary', 'Miller'),
                Agreement::Different,
                [Reason::FirstName],
            ],
            'short given name with added final a stays different' => [
                new NameParts('Paul', 'Miller'),
                new NameParts('Paula', 'Miller'),
                Agreement::Different,
                [Reason::FirstName],
            ],
            'short given name with added final e stays different' => [
                new NameParts('Jan', 'Miller'),
                new NameParts('Jane', 'Miller'),
                Agreement::Different,
                [Reason::FirstName],
            ],
            'two-letter given names stay different' => [
                new NameParts('Al', 'Miller'),
                new NameParts('Ali', 'Miller'),
                Agreement::Different,
                [Reason::FirstName],
            ],
            'short surnames with one added letter stay different' => [
                new NameParts('Robert', 'Chan'),
                new NameParts('Robert', 'Chang'),
                Agreement::Different,
                [Reason::Surname],
            ],
            'near accepts 5-char word with adjacent swap' => [
                new NameParts('Brian', 'Brooks'),
                new NameParts('Birna', 'Brooks'),
                Agreement::Different,
                [Reason::FirstName],
            ],
            'near accepts 5-char word with single transposition' => [
                new NameParts('Brian', 'Brooks'),
                new NameParts('Biran', 'Brooks'),
                Agreement::Possible,
                [Reason::Spelling],
            ],
            'near rejects 8-char word with distance 2' => [
                new NameParts('Jonathan', 'Brooks'),
                new NameParts('Jonothon', 'Brooks'),
                Agreement::Different,
                [Reason::FirstName],
            ],
            'near accepts 9-char word with distance 2' => [
                new NameParts('Alexandra', 'Brooks'),
                new NameParts('Aleksandra', 'Brooks'),
                Agreement::Possible,
                [Reason::Spelling],
            ],
            'near rejects 9-char word with distance 3' => [
                new NameParts('Alexandra', 'Brooks'),
                new NameParts('Elaksandro', 'Brooks'),
                Agreement::Different,
                [Reason::FirstName],
            ],
            'near uses osa not unrestricted damerau-levenshtein' => [
                new NameParts('Caeee', 'Brooks'),
                new NameParts('Abceee', 'Brooks'),
                Agreement::Different,
                [Reason::FirstName],
            ],
            'near counts characters not bytes for short cyrillic' => [
                new NameParts('Иван', 'Петров'),
                new NameParts('Ивна', 'Петров'),
                Agreement::Different,
                [Reason::FirstName],
            ],
            'near counts characters not bytes for 6-char cyrillic swap' => [
                new NameParts('Иван', 'Петров'),
                new NameParts('Иван', 'Птеров'),
                Agreement::Possible,
                [Reason::Spelling],
            ],
            'near accepts 64-char word with distance 2' => [
                new NameParts(str_repeat('a', 64), 'Brooks'),
                new NameParts(str_repeat('a', 62) . 'bc', 'Brooks'),
                Agreement::Possible,
                [Reason::Spelling],
            ],
            'near rejects 65-char word with distance 1' => [
                new NameParts(str_repeat('a', 65), 'Brooks'),
                new NameParts(str_repeat('a', 64) . 'b', 'Brooks'),
                Agreement::Different,
                [Reason::FirstName],
            ],
        ];
    }

    /**
     * @param  list<Reason>  $reasons
     */
    #[DataProvider('ruleProvider')]
    public function testRulesInBothArgumentOrders(NameParts $a, NameParts $b, Agreement $agreement, array $reasons): void
    {
        $comparator = new NameComparator(self::NICKNAMES);
        $ab = $comparator->compare($a, $b);
        $ba = $comparator->compare($b, $a);

        $this->assertSame($agreement, $ab->agreement);
        $this->assertSame($reasons, $ab->reasons);
        $this->assertSame($ab->agreement, $ba->agreement, 'Agreement must be symmetric');
        $this->assertSame($ab->reasons, $ba->reasons, 'Reasons must be symmetric');

        foreach (Reason::cases() as $reason) {
            $this->assertSame(in_array($reason, $reasons, true), $ab->has($reason));
        }
    }

    public function testConstructorAcceptsIterableAndShipsNoBuiltInNicknames(): void
    {
        $noNicknames = new NameComparator();
        $res = $noNicknames->compare(new NameParts('Bob', 'Miller'), new NameParts('Robert', 'Miller'));
        $this->assertSame(Agreement::Different, $res->agreement);
        $this->assertSame([Reason::FirstName], $res->reasons);

        $generator = (static function (): \Generator {
            yield ['Bob', 'Robert'];
        })();
        $fromIterable = new NameComparator($generator);
        $matched = $fromIterable->compare(new NameParts('Bob', 'Miller'), new NameParts('Robert', 'Miller'));
        $this->assertSame(Agreement::Same, $matched->agreement);
        $this->assertSame([Reason::Nickname], $matched->reasons);

        $multiWordNicknames = new NameComparator([
            ['Joan N.', 'Joanie'],
            ['Mary Ann', 'Molly'],
            ['Aa Bb Cc Dd Ee Ff Gg Hh Ii', 'Nineword'],
        ]);
        $rejected = $multiWordNicknames->compare(new NameParts('Joann', 'Carter'), new NameParts('Joanie', 'Carter'));
        $rejectedRev = $multiWordNicknames->compare(new NameParts('Joanie', 'Carter'), new NameParts('Joann', 'Carter'));
        $this->assertSame(Agreement::Different, $rejected->agreement);
        $this->assertSame([Reason::FirstName], $rejected->reasons);
        $this->assertSame($rejected->agreement, $rejectedRev->agreement);
        $this->assertSame($rejected->reasons, $rejectedRev->reasons);

        $accepted = $multiWordNicknames->compare(new NameParts('Maryann', 'Carter'), new NameParts('Molly', 'Carter'));
        $acceptedRev = $multiWordNicknames->compare(new NameParts('Molly', 'Carter'), new NameParts('Maryann', 'Carter'));
        $this->assertSame(Agreement::Same, $accepted->agreement);
        $this->assertSame([Reason::Nickname], $accepted->reasons);
        $this->assertSame($accepted->agreement, $acceptedRev->agreement);
        $this->assertSame($accepted->reasons, $acceptedRev->reasons);

        $tooMany = $multiWordNicknames->compare(new NameParts('Aabbccddeeffgghhii', 'Carter'), new NameParts('Nineword', 'Carter'));
        $tooManyRev = $multiWordNicknames->compare(new NameParts('Nineword', 'Carter'), new NameParts('Aabbccddeeffgghhii', 'Carter'));
        $this->assertSame(Agreement::Different, $tooMany->agreement);
        $this->assertSame([Reason::FirstName], $tooMany->reasons);
        $this->assertSame($tooMany->agreement, $tooManyRev->agreement);
        $this->assertSame($tooMany->reasons, $tooManyRev->reasons);
    }

    public function testFromNameMapsParsedPartsAndPreservesMiddleOrder(): void
    {
        $parser = new Parser();

        $a = NameParts::fromName($parser->parse('Bob Miller'));
        $b = NameParts::fromName($parser->parse('MILLER, ROBERT LEE'));
        $res = (new NameComparator(self::NICKNAMES))->compare($a, $b);
        $this->assertSame(Agreement::Same, $res->agreement);
        $this->assertSame([Reason::Nickname, Reason::MiddleMissing], $res->reasons);

        $initialThenMiddle = NameParts::fromName($parser->parse('Arthur A. Lee Brooks'));
        $this->assertSame('Arthur', $initialThenMiddle->given);
        $this->assertSame('A. Lee', $initialThenMiddle->middle);
        $this->assertSame('Brooks', $initialThenMiddle->surname);

        $middleThenInitial = NameParts::fromName($parser->parse('Arthur Lee A. Brooks'));
        $this->assertSame('Lee A.', $middleThenInitial->middle);

        $prefixed = NameParts::fromName($parser->parse('De La Cruz, Elena'));
        $this->assertSame('Elena', $prefixed->given);
        $this->assertSame('de la Cruz', $prefixed->surname);

        $dutch = NameParts::fromName($parser->parse("Bram van 't Veld"));
        $this->assertSame("van 't Veld", $dutch->surname);

        $initialOnly = NameParts::fromName($parser->parse('Brooks, J.'));
        $this->assertSame('J.', $initialOnly->given);
        $this->assertSame('', $initialOnly->middle);
        $this->assertSame('Brooks', $initialOnly->surname);

        $leadingInitial = NameParts::fromName($parser->parse('J. Robert Miller'));
        $this->assertSame('J.', $leadingInitial->given);
        $this->assertSame('Robert', $leadingInitial->middle);
        $this->assertSame('Miller', $leadingInitial->surname);

        $manualNoFirst = NameParts::fromName(new Name([new Initial('J.'), new Initial('R.'), new Middlename('Lee'), new Lastname('Brooks')]));
        $this->assertSame('J.', $manualNoFirst->given);
        $this->assertSame('R. Lee', $manualNoFirst->middle);

        $manualMiddleFirst = NameParts::fromName(new Name([new Middlename('Lee'), new Initial('R.'), new Lastname('Brooks')]));
        $this->assertSame('Lee', $manualMiddleFirst->given);
        $this->assertSame('R.', $manualMiddleFirst->middle);

        $withNickAndSuffix = NameParts::fromName($parser->parse('Robert "Bob" Miller Jr.'));
        $this->assertSame('Bob', $withNickAndSuffix->nickname);
        $this->assertSame('Jr', $withNickAndSuffix->suffix);
    }

    public function testReflexivityForReadableCompleteNames(): void
    {
        $comparator = new NameComparator(self::NICKNAMES);
        $names = [
            new NameParts('Elena', 'Morales'),
            new NameParts('Łukasz', 'Müller-Sørensen', 'Åke', 'Jr.', 'Luki'),
            new NameParts("Mu\u{0308}ller", "Mun\u{0303}oz"),
            new NameParts('Иван', 'Петров', 'Сергеевич'),
            new NameParts('أمين', 'حداد'),
            new NameParts('太郎', '佐藤'),
            new NameParts('123', '456'),
            new NameParts('A', 'B'),
            new NameParts('Jr', 'Jr'),
            new NameParts('Arthur', 'Brooks', '', 'MD'),
            new NameParts('ᚠᚢᚦ', 'ᚨᚱᚲ'),
            new NameParts(str_repeat('a', 1024), str_repeat('b', 1024), str_repeat('c', 1024), str_repeat('d', 1024), str_repeat('e', 1024)),
        ];

        foreach ($names as $name) {
            $res = $comparator->compare($name, $name);
            $this->assertSame(Agreement::Same, $res->agreement);
            $this->assertSame([], $res->reasons);
        }
    }

    public function testReasonsAreUniqueAndInEnumOrder(): void
    {
        $order = array_flip(array_map(static fn(Reason $r): string => $r->value, Reason::cases()));
        $comparator = new NameComparator(self::NICKNAMES);

        foreach (self::ruleProvider() as $label => [$a, $b]) {
            $res = $comparator->compare($a, $b);
            $values = array_map(static fn(Reason $r): string => $r->value, $res->reasons);
            $this->assertSame(array_values(array_unique($values)), $values, "Duplicate reason in {$label}");

            $prev = -1;
            foreach ($values as $value) {
                $this->assertGreaterThan($prev, $order[$value], "Out-of-order reason in {$label}");
                $prev = $order[$value];
            }
        }
    }

    #[RunInSeparateProcess]
    public function testResultDoesNotDependOnExtIntlOrLocale(): void
    {
        $files = glob(dirname(__DIR__, 2) . '/src/Comparison/*.php') ?: [];
        $this->assertNotEmpty($files);
        foreach ($files as $file) {
            $code = (string) file_get_contents($file);
            $this->assertDoesNotMatchRegularExpression('/\b(Transliterator|Normalizer|IntlChar|Collator|intl_|ctype_)\b/', $code);
        }

        $comparator = new NameComparator(self::NICKNAMES);
        $pairs = [
            [new NameParts('İbrahim', 'Sørensen'), new NameParts('ibrahim', 'SOERENSEN')],
            [new NameParts('Lukas', 'Müller'), new NameParts('LUKAS', 'Mueller')],
            [new NameParts('Bob', 'Brooks', '', 'Jr'), new NameParts('Robert', 'Brooks', 'Lee', 'II')],
        ];
        $baseline = array_map(static fn(array $p) => $comparator->compare($p[0], $p[1]), $pairs);

        $categories = [LC_CTYPE, LC_COLLATE, LC_NUMERIC, LC_TIME, LC_MONETARY];
        $saved = [];
        foreach ($categories as $category) {
            $saved[$category] = setlocale($category, '0');
        }

        try {
            foreach (['C', 'POSIX', 'C.UTF-8', 'de_DE.utf8', 'tr_TR.UTF-8'] as $locale) {
                if (setlocale(LC_ALL, $locale) === false) {
                    continue;
                }
                foreach ($pairs as $i => [$a, $b]) {
                    $actual = $comparator->compare($a, $b);
                    $this->assertSame($baseline[$i]->agreement, $actual->agreement, "Locale {$locale}");
                    $this->assertSame($baseline[$i]->reasons, $actual->reasons, "Locale {$locale}");
                }
            }
        } finally {
            foreach ($saved as $category => $locale) {
                if (is_string($locale)) {
                    setlocale($category, $locale);
                }
            }
        }
    }

    public function testCompareNeverWarnsOrThrowsForArbitraryStringInput(): void
    {
        $warnings = [];
        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            $warnings[] = $severity . ': ' . $message;

            return true;
        });

        try {
            $comparator = new NameComparator([
                ["Bad\xFF", 'Good'],
                ['', 'Empty'],
                [str_repeat('x', 2000), 'Long'],
                ['Bob', 'Robert'],
            ]);
            $weird = [
                '',
                ' ',
                "\x00\x01\x02",
                "\xFF\xFE\x80",
                "\xC0\xAF",
                "\xED\xA0\x80",
                "a\xFFb",
                str_repeat('x', 1025),
                str_repeat('ä', 600),
                "\u{0301}\u{0308}",
                "😀🔥\u{200D}🎉",
                "'''...---///",
                "John\x00Smith",
            ];

            foreach ($weird as $s) {
                $res = $comparator->compare(
                    new NameParts($s, $s, $s, $s, $s),
                    new NameParts('Arthur', 'Brooks', $s, $s, $s),
                );
                $this->assertInstanceOf(Agreement::class, $res->agreement);
            }
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $warnings);
    }

    public function testMaxLengthInputsFinishUnder50Ms(): void
    {
        $comparator = new NameComparator(self::NICKNAMES);
        $mid512a = substr(str_repeat('a ', 512), 0, 1024);
        $giv511a = substr('Arthur ' . str_repeat('a ', 512), 0, 1024);
        $mid512ab = substr(str_repeat('ab ', 400), 0, 1024);
        $giv511ab = substr('Arthur ' . str_repeat('ab ', 400), 0, 1024);

        $cases = [
            'single-word 1024B' => [
                new NameParts(str_repeat('a', 1024), str_repeat('b', 1024), str_repeat('c', 1024), str_repeat('d', 1024), str_repeat('e', 1024)),
                new NameParts(str_repeat('a', 1024), str_repeat('b', 1023) . 'x', str_repeat('c', 1024), str_repeat('d', 1024), str_repeat('e', 1024)),
            ],
            '512x1023 exact middle' => [
                new NameParts('Arthur', 'Brooks', $mid512a),
                new NameParts($giv511a, 'Brooks', $mid512a),
            ],
            '512x680 initial middle' => [
                new NameParts('Arthur', 'Brooks', $mid512a),
                new NameParts($giv511ab, 'Brooks', $mid512ab),
            ],
            '16x32 63-char near middle' => [
                new NameParts('Arthur', 'Brooks', substr(str_repeat(str_repeat('a', 63) . ' ', 16), 0, 1024)),
                new NameParts(substr('Arthur ' . str_repeat(str_repeat('a', 62) . 'b ', 16), 0, 1024), 'Brooks', substr(str_repeat(str_repeat('a', 62) . 'b ', 16), 0, 1024)),
            ],
            '340-word umlaut multiset' => [
                new NameParts('Arthur', substr(str_repeat('ä ', 170) . str_repeat('ae ', 170), 0, 1024)),
                new NameParts('Arthur', substr(str_repeat('ä ', 170) . str_repeat('a ', 170), 0, 1024)),
            ],
            '1024B umlaut words' => [
                new NameParts(str_repeat('ä', 512), str_repeat('ö', 512), str_repeat('ü', 512), str_repeat('ø', 512), str_repeat('å', 512)),
                new NameParts(str_repeat('ae', 512), str_repeat('oe', 512), str_repeat('ue', 512), str_repeat('oe', 512), str_repeat('aa', 512)),
            ],
            '680x a-ring dual-form join mismatch' => [
                new NameParts(substr(str_repeat('å ', 340), 0, 1024), 'Brooks', substr(str_repeat('å ', 338) . 'b c å', 0, 1024)),
                new NameParts(substr(str_repeat('å ', 340), 0, 1024), 'Brooks', substr(str_repeat('å ', 338) . 'c b å', 0, 1024)),
            ],
            '16x long words against 680x a-ring join' => [
                new NameParts(
                    implode(' ', array_map(static fn(int $k): string => str_repeat('a', $k), range(61, 68))),
                    'Brooks',
                    implode(' ', array_map(static fn(int $k): string => str_repeat('a', $k), range(69, 76))),
                ),
                new NameParts(substr(str_repeat('å ', 340), 0, 1024), 'Brooks', substr(str_repeat('å ', 340), 0, 1024)),
            ],
            '512 single letters on both sides' => [
                new NameParts(substr(str_repeat('a ', 511) . 'b', 0, 1024), substr(str_repeat('a ', 511) . 'b', 0, 1024)),
                new NameParts(substr(str_repeat('a ', 511) . 'c', 0, 1024), substr(str_repeat('a ', 511) . 'c', 0, 1024)),
            ],
            'equal words repeated mismatch' => [
                new NameParts(substr(str_repeat('ab ', 340) . 'x', 0, 1024), substr(str_repeat('ab ', 340) . 'x', 0, 1024)),
                new NameParts(substr(str_repeat('ab ', 340) . 'y', 0, 1024), substr(str_repeat('ab ', 340) . 'y', 0, 1024)),
            ],
        ];

        // Warm up autoloading and PCRE JIT before timing.
        $comparator->compare(new NameParts('Arthur', 'Brooks'), new NameParts('Arthur', 'Brooks'));

        foreach ($cases as $label => [$a, $b]) {
            $start = hrtime(true);
            $comparator->compare($a, $b);
            $elapsedMs = (hrtime(true) - $start) / 1e6;
            $this->assertLessThan(50.0, $elapsedMs, sprintf('%s took %.2f ms', $label, $elapsedMs));
        }
    }

    public function testFoldingTableMatchesLatinAsciiTransliteratorExceptIntendedExceptions(): void
    {
        if (! extension_loaded('intl') || ! class_exists(\Transliterator::class)) {
            $this->markTestSkipped('ext-intl is not loaded.');
        }

        $transliterator = \Transliterator::create('Latin-ASCII');
        $this->assertNotNull($transliterator);

        $intendedExceptions = [
            0x00D7 => "\u{00D7}", // multiplication sign (separator, not *)
            0x00F7 => "\u{00F7}", // division sign (separator, not /)
            0x0149 => 'n',        // apostrophe is stripped ('n -> n)
            0x01A6 => 'r',        // uppercase YR folds like lowercase U+0280
            0x01F6 => 'hv',       // uppercase HWAIR folds like lowercase U+0195
            0x0220 => 'n',        // uppercase N WITH LONG RIGHT LEG folds like lowercase U+019E
        ];

        foreach ([[0x00C0, 0x024F], [0x1E00, 0x1EFF]] as [$start, $end]) {
            for ($cp = $start; $cp <= $end; ++$cp) {
                $ch = mb_chr($cp, 'UTF-8');
                $folded = preg_replace('/(?<=\p{Latin})\p{M}+/u', '', strtr(mb_strtolower($ch, 'UTF-8'), LatinFold::MAP));
                $this->assertIsString($folded);
                $transliterated = $transliterator->transliterate($ch);
                $this->assertIsString($transliterated);
                $expected = mb_strtolower($transliterated, 'UTF-8');

                if (isset($intendedExceptions[$cp])) {
                    $this->assertSame($intendedExceptions[$cp], $folded, sprintf('Unexpected exception value for U+%04X', $cp));
                    $this->assertNotSame($expected, $folded, sprintf('U+%04X no longer differs from Latin-ASCII', $cp));
                } else {
                    $this->assertSame($expected, $folded, sprintf('Mismatch at U+%04X (%s)', $cp, $ch));
                }
            }
        }
    }
}
