<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RobustnessTest extends TestCase
{
    public function testUnicodeInitialIsNotCorrupted(): void
    {
        $name = (new Parser())->parse("\u{00C9} Durand");

        $this->assertSame('Durand', $name->getLastname());
        $combined = $name->getFirstname() . $name->getInitials();
        $this->assertStringContainsString("\u{00C9}", $combined);
        $this->assertStringNotContainsString("\u{FFFD}", $combined, 'no replacement char');
    }

    public function testShortUnicodeLastnameDoesNotAbsorbMiddleName(): void
    {
        $name = (new Parser())->parse("Mary Jo \u{00C9}");

        $this->assertSame('Mary', $name->getFirstname());
        $this->assertSame('Jo', $name->getMiddlename());
        $this->assertSame("\u{00C9}", $name->getLastname());
    }

    public function testDecomposedShortLastnameDoesNotAbsorbMiddleName(): void
    {
        $lastname = "E\u{0301}";
        $name = (new Parser())->parse('Mary Jo ' . $lastname);

        $this->assertSame('Mary', $name->getFirstname());
        $this->assertSame('Jo', $name->getMiddlename());
        $this->assertSame($lastname, $name->getLastname());
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function caselessScriptProvider(): array
    {
        // Input surname, caseless given name, expected suffix.
        return [
            'han' => ['Wang', "\u{674E}\u{660E}", ''],
            'hebrew' => ['Cohen', "\u{05DC}\u{05D9}", ''],
            'arabic' => ['Haddad', "\u{0645}\u{062D}\u{0645}\u{062F}", ''],
            'thai' => ['Somsak', "\u{0E2D}\u{0E32}\u{0E17}\u{0E34}\u{0E15}\u{0E22}\u{0E4C}", ''],
            'hiragana' => ['Tanaka', "\u{3042}\u{304D}\u{3089}", ''],
            'han with credential' => ['Wang', "\u{674E}\u{660E}", 'MD'],
        ];
    }

    #[DataProvider('caselessScriptProvider')]
    public function testCaselessScriptGivenNameIsNotSplitIntoInitials(string $last, string $given, string $suffix): void
    {
        $input = $suffix === '' ? "{$last}, {$given}" : "{$last}, {$given} {$suffix}";
        $name = (new Parser())->parse($input);

        $this->assertSame($given, $name->getFirstname(), "firstname for '$input'");
        $this->assertSame($last, $name->getLastname(), "lastname for '$input'");
        $this->assertSame('', $name->getInitials(), "initials for '$input'");
        $this->assertSame($suffix, $name->getSuffix(), "suffix for '$input'");
    }

    public function testLoneCaselessGivenCharIsFirstNameNotInitial(): void
    {
        $name = (new Parser())->parse("Wang, \u{674E}");

        $this->assertSame("\u{674E}", $name->getFirstname());
        $this->assertSame('Wang', $name->getLastname());
        $this->assertSame('', $name->getInitials());
    }

    public function testTrailingCommaCredentialsAreNotDropped(): void
    {
        $name = (new Parser())->parse('Smith, John, MD, PhD');

        $this->assertSame('John', $name->getFirstname());
        $this->assertSame('Smith', $name->getLastname());
        $this->assertSame('MD PhD', $name->getSuffix());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function trailingPunctuationCredentialProvider(): array
    {
        return [
            'semicolon' => ['John Smith MD;', 'MD'],
            'paren' => ['John Smith MD)', 'MD'],
            'comma' => ['John Smith MD,', 'MD'],
        ];
    }

    #[DataProvider('trailingPunctuationCredentialProvider')]
    public function testTrailingPunctuationDoesNotBlockCredentialLookup(string $input, string $suffix): void
    {
        $name = (new Parser())->parse($input);

        $this->assertSame('John', $name->getFirstname());
        $this->assertSame('Smith', $name->getLastname());
        $this->assertSame($suffix, $name->getSuffix());
    }

    public function testTrailingCommaWithEmptyGivenSegmentKeepsSurnameSemantics(): void
    {
        $name = (new Parser())->parse('Smith,');

        $this->assertSame('', $name->getFirstname());
        $this->assertSame('Smith', $name->getLastname());
        $this->assertSame('Smith', $name->getFullName());
    }

    public function testToStringOmitsEmptyNicknameParentheses(): void
    {
        $this->assertSame('John Smith', (string) (new Parser())->parse('John Smith'));
        $this->assertSame('Bob', (new Parser())->parse('John (Bob) Smith')->getNickname());
    }

    public function testSpacedNicknameParenthesesYieldCleanNickname(): void
    {
        $name = (new Parser())->parse('John ( Bob ) Smith');

        $this->assertSame('John', $name->getFirstname());
        $this->assertSame('Smith', $name->getLastname());
        $this->assertSame('Bob', $name->getNickname());
    }

    public function testElidedDutchParticleIsNotTreatedAsNickname(): void
    {
        $name = (new Parser())->parse("Gerard 't Hooft");

        $this->assertSame('Gerard', $name->getFirstname());
        $this->assertSame("'t Hooft", $name->getLastname());
        $this->assertSame('', $name->getNickname());
        $this->assertSame('', $name->getInitials());
        $this->assertSame('', $name->getMiddlename());
    }

    public function testSymmetricQuoteNicknameStillExtracted(): void
    {
        $name = (new Parser())->parse("John 'Bob' Smith");

        $this->assertSame('John', $name->getFirstname());
        $this->assertSame('Smith', $name->getLastname());
        $this->assertSame('Bob', $name->getNickname());
    }

    public function testMultibyteWhitespaceDoesNotCorruptSharedByteGlyphs(): void
    {
        // U+3000 shares bytes with other glyphs; a bytewise class would corrupt them.
        $parser = (new Parser())->setWhitespace("\u{3000}");
        $name = $parser->parse("\u{7530}\u{4E2D}\u{3000}Smith\u{3002}X");

        $this->assertSame("\u{7530}\u{4E2D}", $name->getFirstname());
        $this->assertSame("Smith\u{3002}X", $name->getLastname());
        $this->assertTrue(mb_check_encoding($name->getLastname(), 'UTF-8'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidUtf8WhitespaceProvider(): array
    {
        return [
            'lone 0xFF' => ["\xFF"],
            'raw NBSP byte after space' => [" \xA0"],
            'raw NBSP byte before space' => ["\xA0 "],
            'truncated multibyte' => [" \t\xC3"],
        ];
    }

    #[DataProvider('invalidUtf8WhitespaceProvider')]
    public function testInvalidUtf8WhitespaceIsRejectedWithoutWarnings(string $whitespace): void
    {
        $parser = new Parser();

        try {
            $parser->setWhitespace($whitespace);
            $this->fail('setWhitespace accepted ' . bin2hex($whitespace));
        } catch (\InvalidArgumentException $e) {
            $this->assertSame('Whitespace characters must be valid UTF-8.', $e->getMessage());
        }

        $this->assertSame(" \r\n\t", $parser->getWhitespace());
        $name = $parser->parse('John Smith');
        $this->assertSame('John', $name->getFirstname());
        $this->assertSame('Smith', $name->getLastname());
    }

    public function testSubclassInvalidWhitespaceIsRejectedAtParse(): void
    {
        $property = new class extends Parser {
            protected string $whitespace = " \xA0";
        };
        $getter = new class extends Parser {
            public function getWhitespace(): string
            {
                return " \xA0";
            }
        };

        foreach ([$property, $getter] as $parser) {
            try {
                $parser->parse("Andr\u{00E0}\x1B Smith");
                $this->fail('parse accepted invalid UTF-8 whitespace');
            } catch (\InvalidArgumentException $e) {
                $this->assertSame('Whitespace characters must be valid UTF-8.', $e->getMessage());
            }
        }
    }

    public function testNormalizeScrubsInsteadOfReturningUnstrippedInvalidInput(): void
    {
        $parser = new class extends Parser {
            public function normalizeRaw(string $name): string
            {
                return $this->normalize($name);
            }
        };

        $this->assertSame('John ? Smith', $parser->normalizeRaw("John \x1B\xFF\x07 Sm\u{202E}ith"));

        $parser->setWhitespace('');
        $this->assertSame("Jo\tJohn ?", $parser->normalizeRaw("Jo\tJohn \x1B\xFF\u{202E}"));
    }

    public function testDirectNormalizeCollapsesLikeParseOnInvalidInput(): void
    {
        $parser = new class extends Parser {
            public function normalizeRaw(string $name): string
            {
                return $this->normalize($name);
            }
        };
        $parser->setWhitespace(" \u{00A0}");
        $input = "John\u{00A0}Smith\xFF\u{00A0}\x00Jr";

        $this->assertSame('John Smith? Jr', $parser->normalizeRaw($input));
        $this->assertSame('John Smith? Jr', $parser->parse($input)->getSource());
    }

    /**
     * @return array<string, array{?string, string, string, string, string}>
     */
    public static function controlsUnderAcceptedWhitespaceProvider(): array
    {
        // Whitespace, input, expected firstname, lastname, source.
        return [
            'default' => [null, "\x1BAndr\u{00E0}\x07 Sm\u{202E}\u{00E0}th", "Andr\u{00E0}", "Sm\u{00E0}th", "Andr\u{00E0} Sm\u{00E0}th"],
            'default, invalid byte' => [null, "\x1BAndr\u{00E0}\x07 Sm\u{202E}\u{00E0}th \xFF", "Andr\u{00E0}", "Sm\u{00E0}th", "Andr\u{00E0} Sm\u{00E0}th ?"],
            'NBSP set' => [" \u{00A0}", "\x1BAndr\u{00E0}\x07\u{00A0}Sm\u{202E}\u{00E0}th", "Andr\u{00E0}", "Sm\u{00E0}th", "Andr\u{00E0} Sm\u{00E0}th"],
            'NBSP set, invalid byte' => [" \u{00A0}", "\x1BAndr\u{00E0}\x07\u{00A0}Sm\u{202E}\u{00E0}th\u{00A0}\xFF", "Andr\u{00E0}", "Sm\u{00E0}th", "Andr\u{00E0} Sm\u{00E0}th ?"],
            'NBSP set, comma form' => [" \u{00A0}", "Sm\u{202E}\u{00E0}th,\u{00A0}\x1BAndr\u{00E0}\x07", "Andr\u{00E0}", "Sm\u{00E0}th", "Sm\u{00E0}th, Andr\u{00E0}"],
        ];
    }

    #[DataProvider('controlsUnderAcceptedWhitespaceProvider')]
    public function testControlsNeverSurviveAcceptedWhitespace(
        ?string $whitespace,
        string $input,
        string $first,
        string $last,
        string $source,
    ): void {
        $parser = new Parser();
        if ($whitespace !== null) {
            $parser->setWhitespace($whitespace);
        }
        $name = $parser->parse($input);

        $this->assertSame($first, $name->getFirstname());
        $this->assertSame($last, $name->getLastname());
        $this->assertSame($source, $name->getSource());
        $this->assertSame("{$first} {$last}", $name->getFullName());
        $this->assertSame("{$first} {$last}", (string) $name);

        $exports = array_merge(
            [$name->getFirstname(), $name->getLastname(), $name->getFullName(), (string) $name, (string) $name->getSource()],
            array_values($name->toArray()),
        );
        foreach ($exports as $value) {
            $this->assertTrue(mb_check_encoding($value, 'UTF-8'), 'invalid UTF-8: ' . bin2hex($value));
            $this->assertSame(0, preg_match('/[\p{Cc}\x{202A}-\x{202E}]/u', $value), 'control in ' . bin2hex($value));
        }
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function invalidUtf8BodyProvider(): array
    {
        // Input, expected firstname, expected lastname with substitution explicitly set to '?'.
        return [
            'invalid byte in comma given name' => ["Smith, J\xFFhn", 'J?Hn', 'Smith'],
            'invalid byte leading the given name' => ["J\xFFhn Smith", 'J?Hn', 'Smith'],
            'invalid byte trailing into surname' => ["Smith J\xFFhn", 'Smith', 'J?Hn'],
            'lone invalid byte as given name' => ["\xFF Smith", '?', 'Smith'],
        ];
    }

    #[DataProvider('invalidUtf8BodyProvider')]
    public function testInvalidUtf8BodyIsScrubbedUnderDefaultConfig(string $input, string $first, string $last): void
    {
        $substitute = mb_substitute_character();
        mb_substitute_character(63);

        try {
            $name = (new Parser())->parse($input);

            $this->assertSame($first, $name->getFirstname(), 'firstname for ' . bin2hex($input));
            $this->assertSame($last, $name->getLastname(), 'lastname for ' . bin2hex($input));
            $this->assertTrue(mb_check_encoding($name->getFirstname() . $name->getLastname(), 'UTF-8'), 'scrubbed output is valid UTF-8');
        } finally {
            mb_substitute_character($substitute);
        }
    }

    /**
     * @return array<string, array{int|string, string, string, string}>
     */
    public static function invalidUtf8SubstitutionProvider(): array
    {
        return [
            'question mark' => [63, 'John?Smith', 'John?Smith', ''],
            'long mode' => ['long', 'John?Smith', 'John?Smith', ''],
            'entity mode' => ['entity', 'John?Smith', 'John?Smith', ''],
            'replacement character' => [0xFFFD, "John\u{FFFD}Smith", "John\u{FFFD}Smith", ''],
            'removed byte' => ['none', 'JohnSmith', 'JohnSmith', ''],
            'space creates boundary' => [32, 'John Smith', 'John', 'Smith'],
        ];
    }

    #[DataProvider('invalidUtf8SubstitutionProvider')]
    public function testInvalidUtf8UsesAmbientSubstitutionWithoutChangingIt(
        int|string $substitute,
        string $source,
        string $first,
        string $last,
    ): void {
        $original = mb_substitute_character();
        mb_substitute_character($substitute);

        try {
            $parser = new Parser();
            $name = $parser->parse("John\xFFSmith");
            $this->assertSame($source, $name->getSource());
            $this->assertSame($first, $name->getFirstname());
            $this->assertSame($last, $name->getLastname());
            $this->assertSame($substitute, mb_substitute_character());
            $this->assertSame('John Smith', $parser->parse('John Smith')->getFullName());
            $this->assertSame($substitute, mb_substitute_character());
        } finally {
            mb_substitute_character($original);
        }
    }

    public function testInvalidUtf8NicknameDelimiterIsIgnoredWithoutWarnings(): void
    {
        $parser = (new Parser())->setNicknameDelimiters(["\xC3" => "\xC3"]);
        $name = $parser->parse('John Smith');

        $this->assertSame('John', $name->getFirstname());
        $this->assertSame('Smith', $name->getLastname());
    }

    public function testOversizedNicknameDelimiterIsIgnoredWithoutWarnings(): void
    {
        $opener = str_repeat('a', 65);
        $parser = (new Parser())->setNicknameDelimiters([
            $opener => ']',
        ]);
        $name = $parser->parse($opener . 'Bob] Smith');

        $this->assertSame('Smith', $name->getLastname());
        $this->assertSame('', $name->getNickname());
    }

    public function testOversizedNicknameDelimiterDoesNotShieldStructuralComma(): void
    {
        $opener = str_repeat('x', 65);
        $input = "John {$opener}Nick, Jr>> Smith, MD";

        $overLimit = (new Parser())->setNicknameDelimiters([$opener => '>>'])->parse($input);
        $ignored = (new Parser())->setNicknameDelimiters(['nope' => '>>'])->parse($input);

        $this->assertSame($ignored->toArray(), $overLimit->toArray());
    }

    public function testNicknameDelimiterBeyondPairLimitDoesNotShieldStructuralComma(): void
    {
        $delimiters = [];
        for ($i = 0; $i < 32; $i++) {
            $delimiters["q{$i}["] = "]{$i}";
        }

        $accepted = $delimiters;
        $delimiters['target['] = ']';
        $input = 'John target[Nick, Jr] Smith, MD';

        $overLimit = (new Parser())->setNicknameDelimiters($delimiters)->parse($input);
        $ignored = (new Parser())->setNicknameDelimiters($accepted)->parse($input);

        $this->assertSame($ignored->toArray(), $overLimit->toArray());
    }

    public function testEmptyNicknameCloserIsIgnoredWithoutWarnings(): void
    {
        $parser = (new Parser())->setNicknameDelimiters(['(' => '']);
        $name = $parser->parse('John (Bob) Smith');

        $this->assertSame('John', $name->getFirstname());
        $this->assertSame('Smith', $name->getLastname());
        $this->assertSame('', $name->getNickname());
    }

    public function testCustomWhitespaceTrimsEdges(): void
    {
        $parser = new Parser();
        $parser->setWhitespace('_');
        $name = $parser->parse('_John_Smith_');

        $this->assertSame('John', $name->getFirstname());
        $this->assertSame('Smith', $name->getLastname());
    }

    public function testMaxSalutationIndexBeyondPartsDoesNotWarn(): void
    {
        $parser = new Parser();
        $parser->setMaxSalutationIndex(10);
        $name = $parser->parse('Mr');

        $this->assertSame('Mr.', $name->getSalutation());
    }

    public function testUnclosedDelimiterDoesNotLeakIntoName(): void
    {
        $this->assertSame('Jones', (new Parser())->parse('Bob Jones (')->getLastname());
        $this->assertSame('Smith', (new Parser())->parse('John (Bob Smith')->getLastname());
    }

    #[DataProvider('loneDelimiterProvider')]
    public function testLoneDelimiterTokenDoesNotCrash(string $input): void
    {
        $name = (new Parser())->parse($input);

        $this->assertSame('', $name->getFirstname());
        $this->assertSame('', $name->getLastname());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function loneDelimiterProvider(): array
    {
        return [
            'open paren'   => ['('],
            'open brace'   => ['{'],
            'open bracket' => ['['],
            'open angle'   => ['<'],
            'double quote' => ['"'],
            'single quote' => ["'"],
        ];
    }

    #[DataProvider('degenerateInputProvider')]
    public function testDegenerateInputYieldsAllEmptyName(string $input): void
    {
        $name = (new Parser())->parse($input);

        $expected = [
            'salutation' => '',
            'firstname' => '',
            'initials' => '',
            'middlename' => '',
            'lastname_prefix' => '',
            'lastname' => '',
            'suffix' => '',
            'nickname' => '',
            'given_name' => '',
            'full_name' => '',
        ];

        $this->assertSame($expected, $name->toArray(), "toArray for '$input'");
    }

    /**
     * @return array<string, array{string}>
     */
    public static function degenerateInputProvider(): array
    {
        return [
            'empty'        => [''],
            'spaces only'  => ['   '],
            'bare comma'   => [','],
            'spaced comma' => [' , '],
            'double comma' => [',,'],
        ];
    }

    public function testCommaSegmentWithLoneDelimiterKeepsSurname(): void
    {
        $name = (new Parser())->parse('Smith, (');

        $this->assertSame('Smith', $name->getLastname());
        $this->assertSame('', $name->getFirstname());
    }

    public function testPartialMultiWordSalutationIsNotMatched(): void
    {
        $parser = new Parser();
        $parser->setMaxSalutationIndex(10);

        $name = $parser->parse('Smith, Her');
        $this->assertSame('', $name->getSalutation());
        $this->assertSame('Her', $name->getFirstname());
        $this->assertSame('Smith', $name->getLastname());

        $full = $parser->parse('Her Honour Mary Smith');
        $this->assertSame('Her Honour', $full->getSalutation());
    }

    public function testEmptyWhitespaceSetDoesNotWarn(): void
    {
        $name = (new Parser())->setWhitespace('')->parse('John Smith');

        $this->assertSame('John', $name->getFirstname());
        $this->assertSame('Smith', $name->getLastname());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function emptyWhitespaceControlProvider(): array
    {
        return [
            'C0' => ["Jo\x01hn Smith", 'John Smith'],
            'C1 NEL' => ["John Smi\u{0085}th", 'John Smith'],
            'C1 CSI' => ["John Smi\u{009B}th", 'John Smith'],
            'bidi override' => ["John \u{202E}Smith", 'John Smith'],
            'NUL' => ["Jo\x00hn Smith", 'John Smith'],
        ];
    }

    #[DataProvider('emptyWhitespaceControlProvider')]
    public function testEmptyWhitespaceStillStripsControlCharacters(string $input, string $expected): void
    {
        $name = (new Parser())->setWhitespace('')->parse($input);

        $this->assertSame($expected, $name->getSource());
        $this->assertSame($expected, $name->getFullName());
        $this->assertSame($expected, $name->__toString());
        $this->assertSame($expected, $name->toArray()['full_name']);
    }

    public function testDefaultWhitespaceStillStripsControlCharacters(): void
    {
        $name = (new Parser())->parse("Jo\x01hn\tSm\u{0085}ith");

        $this->assertSame('John Smith', $name->getSource());
        $this->assertSame('John Smith', $name->getFullName());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invisibleFormatCharacterProvider(): array
    {
        return [
            'soft hyphen' => ["Jo\u{00AD}hn Smith"],
            'tag characters' => ["John Sm\u{E0001}\u{E0041}\u{E007F}ith"],
            'interlinear annotation' => ["John \u{FFF9}Sm\u{FFFB}ith"],
            'arabic number sign' => ["John \u{0600}Smith"],
            'zero-width joiner' => ["Jo\u{200D}hn Smith"],
        ];
    }

    #[DataProvider('invisibleFormatCharacterProvider')]
    public function testInvisibleFormatCharactersAreStripped(string $input): void
    {
        foreach ([new Parser(), (new Parser())->setWhitespace('')] as $parser) {
            $name = $parser->parse($input);

            $this->assertSame('John Smith', $name->getSource());
            $this->assertSame('John', $name->getFirstname());
            $this->assertSame('Smith', $name->getLastname());
            $this->assertSame(0, preg_match('/\p{Cf}/u', implode('', $name->toArray())));
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function edgeFormatCharacterProvider(): array
    {
        return [
            'trailing soft hyphen' => ["John Smith \u{00AD}"],
            'leading zero-width space' => ["\u{200B} John Smith"],
            'tag run at both edges' => ["\u{E0001} John Smith \u{E007F}"],
            'format character shielding edge tabs' => ["\u{200B}\tJohn Smith\t\u{200B}"],
        ];
    }

    #[DataProvider('edgeFormatCharacterProvider')]
    public function testEdgeFormatCharactersLeaveNoEdgeSpace(string $input): void
    {
        foreach ([new Parser(), (new Parser())->setWhitespace('')] as $parser) {
            $this->assertSame('John Smith', $parser->parse($input)->getSource());
        }
    }

    public function testVariationSelectorsSurviveFormatStripping(): void
    {
        $name = (new Parser())->parse("葛\u{E0100}飾 北斎");

        $this->assertSame("葛\u{E0100}飾", $name->getFirstname());
        $this->assertSame('北斎', $name->getLastname());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function lineSeparatorProvider(): array
    {
        return [
            'line separator' => ["John\u{2028}Smith"],
            'paragraph separator run' => ["John\u{2029}\u{2029}Smith"],
            'edge separators' => ["\u{2028}John Smith\u{2029}"],
        ];
    }

    #[DataProvider('lineSeparatorProvider')]
    public function testLineSeparatorsSeparateTokens(string $input): void
    {
        $name = (new Parser())->parse($input);

        $this->assertSame('John Smith', $name->getSource());
        $this->assertSame('John', $name->getFirstname());
        $this->assertSame('Smith', $name->getLastname());
        $this->assertSame([], $name->getConfidence()['notes']);
    }

    public function testEmptyWhitespacePreservesIntentionalTab(): void
    {
        $name = (new Parser())->setWhitespace('')->parse("Jo\tJohn Smith");

        $this->assertSame("Jo\tJohn Smith", $name->getSource());
        $this->assertSame("Jo\tJohn", $name->getFirstname());
    }

    public function testEmptyWhitespaceSanitizesCommaSegments(): void
    {
        $name = (new Parser())->setWhitespace('')->parse("Sm\x01ith, Jo\u{202E}hn");

        $this->assertSame('Smith, John', $name->getSource());
        $this->assertSame('John', $name->getFirstname());
        $this->assertSame('Smith', $name->getLastname());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function gluedCloserPunctuationProvider(): array
    {
        return [
            'semicolon after closer' => ['John Smith (Bob);', 'Smith'],
            'period after closer'    => ['John Smith (Bob).', 'Smith'],
            'closer mid-name'        => ['John (Bob); Smith', 'Smith'],
        ];
    }

    #[DataProvider('gluedCloserPunctuationProvider')]
    public function testCloserWithGluedPunctuationClosesSpan(string $input, string $last): void
    {
        $name = (new Parser())->parse($input);

        $this->assertSame('John', $name->getFirstname());
        $this->assertSame($last, $name->getLastname());
        $this->assertSame('Bob', $name->getNickname());
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function suffixCollidingSpanTailProvider(): array
    {
        return [
            'paren span ending Jr'   => ['John Doe (Bob Jr)', 'Doe', 'Bob Jr'],
            'quote span ending Jr'   => ["John Doe 'Bob, Jr'", 'Doe', 'Bob, Jr'],
        ];
    }

    #[DataProvider('suffixCollidingSpanTailProvider')]
    public function testTrailingSpanEndingInSuffixCollidingWordStaysNickname(
        string $input,
        string $last,
        string $nickname,
    ): void {
        $name = (new Parser())->parse($input);

        $this->assertSame('John', $name->getFirstname());
        $this->assertSame($last, $name->getLastname());
        $this->assertSame($nickname, $name->getNickname());
        $this->assertSame('', $name->getSuffix());
    }

    public function testSelfBalancedQuotedTokenDoesNotCloseElidedParticle(): void
    {
        // 'Genius' closes itself, not the apostrophe in 't.
        $name = (new Parser())->parse("'t Hooft, Gerard 'Genius'");

        $this->assertSame('Gerard', $name->getFirstname());
        $this->assertSame("'t Hooft", $name->getLastname());
        $this->assertSame('Genius', $name->getNickname());

        $spaceForm = (new Parser())->parse("Gerard 't Hooft 'Genius'");

        $this->assertSame('Gerard', $spaceForm->getFirstname());
        $this->assertSame("'t Hooft", $spaceForm->getLastname());
        $this->assertSame('', $spaceForm->getMiddlename());
        $this->assertSame('Genius', $spaceForm->getNickname());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function trailingPlaceholderProvider(): array
    {
        return [
            'dash'      => ['John Smith -'],
            'semicolon' => ['John Smith ;'],
        ];
    }

    #[DataProvider('trailingPlaceholderProvider')]
    public function testTrailingLetterlessPlaceholderIsNotASurname(string $input): void
    {
        $name = (new Parser())->parse($input);

        $this->assertSame('John', $name->getFirstname());
        $this->assertSame('Smith', $name->getLastname());
    }

    public function testInteriorLetterlessTokenKeepsOldSeparatorReading(): void
    {
        $name = (new Parser())->parse('John - Smith');

        $this->assertSame('John', $name->getFirstname());
        $this->assertSame('Smith', $name->getLastname());
    }
}
