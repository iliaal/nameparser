<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Confidence;
use Iliaal\NameParser\Mapper\FirstnameMapper;
use Iliaal\NameParser\Mapper\LastnameMapper;
use Iliaal\NameParser\Mapper\NicknameMapper;
use Iliaal\NameParser\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CurlyQuotedNicknameTest extends TestCase
{
    /**
     * @return array<string, array{string, array<string, string>}>
     */
    public static function quotedNicknames(): array
    {
        $bob = ['firstname' => 'Robert', 'nickname' => 'Bob', 'lastname' => 'Smith'];

        return [
            'English pair' => ['Robert “Bob” Smith', $bob],
            'German pair' => ['Robert „Bob“ Smith', $bob],
            'same closing quote twice' => ['Robert ”Bob” Smith', $bob],
            'reversed opener' => ['Robert ‟Bob” Smith', $bob],
            'at the start' => ['“Bob” Smith', ['nickname' => 'Bob', 'lastname' => 'Smith']],
            'at the end' => ['Smith, Robert “Bob”', $bob],
            'directly after a comma' => ['Smith,“Bob” Robert', $bob],
            'two words' => ['Robert “Billy Bob” Smith', ['firstname' => 'Robert', 'nickname' => 'Billy Bob', 'lastname' => 'Smith']],
            'apostrophe inside' => ['Patrick “O’Brien” Smith', ['firstname' => 'Patrick', 'nickname' => 'O’Brien', 'lastname' => 'Smith']],
            'two nicknames' => ['Robert “Bob” “Rob” Smith', ['firstname' => 'Robert', 'nickname' => 'Bob Rob', 'lastname' => 'Smith']],
            'comma inside' => ['Smith, Robert “Bob, Jr”, MD', ['firstname' => 'Robert', 'nickname' => 'Bob, Jr', 'lastname' => 'Smith', 'suffix' => 'MD']],
            'credential inside' => ['Robert “MD” Smith', ['firstname' => 'Robert', 'nickname' => 'Md', 'lastname' => 'Smith']],
            'before a comma' => ['Robert Smith “Bob”, MD', ['firstname' => 'Robert', 'nickname' => 'Bob', 'lastname' => 'Smith', 'suffix' => 'MD']],
            'in ()' => ['Robert (“Bob”) Smith', $bob],
            'in []' => ['Robert [“Bob”] Smith', $bob],
            'in {}' => ['Robert {“Bob”} Smith', $bob],
            'in <>' => ['Robert <“Bob”> Smith', $bob],
            'in single quotes' => ["Robert '“Bob”' Smith", $bob],
            'empty pair' => ['Robert “” Smith', ['firstname' => 'Robert', 'lastname' => 'Smith']],
        ];
    }

    /**
     * @param  array<string, string>  $expected
     */
    #[DataProvider('quotedNicknames')]
    public function testReadsLikeStraightQuotes(string $input, array $expected): void
    {
        $straight = strtr($input, ['“' => '"', '”' => '"', '„' => '"', '‟' => '"']);
        $name = (new Parser())->parse($input);

        $this->assertSame($expected, $name->getAll());
        $this->assertSame($straight, $name->getSource());
        $this->assertSame((new Parser())->parse($straight)->getAll(), $name->getAll());
    }

    /**
     * @return array<string, array{string, array<string, string>}>
     */
    public static function otherQuotes(): array
    {
        return [
            'opener only' => ['Robert “Bob Smith', ['firstname' => 'Robert', 'middlename' => '“Bob', 'lastname' => 'Smith']],
            'closer only' => ['Robert Bob” Smith', ['firstname' => 'Robert', 'middlename' => 'Bob”', 'lastname' => 'Smith']],
            'inside a word' => ['Robert Bo“B”Y Smith', ['firstname' => 'Robert', 'middlename' => 'Bo“B”Y', 'lastname' => 'Smith']],
            'text after the closer' => ['Robert “Bob”By Smith', ['firstname' => 'Robert', 'middlename' => '“Bob”By', 'lastname' => 'Smith']],
            'text before the opener' => ['Robert B“Ob” Smith', ['firstname' => 'Robert', 'middlename' => 'B“Ob”', 'lastname' => 'Smith']],
            'straight quote inside' => ['Robert “B"B” Smith', ['firstname' => 'Robert', 'middlename' => '“B"B”', 'lastname' => 'Smith']],
            'single quotes' => ['Robert ‘Bob’ Smith', ['firstname' => 'Robert', 'middlename' => '‘Bob’', 'lastname' => 'Smith']],
            'Hebrew abbreviation' => ['ד”ר כהן', ['firstname' => 'ד”ר', 'lastname' => 'כהן']],
        ];
    }

    /**
     * @param  array<string, string>  $expected
     */
    #[DataProvider('otherQuotes')]
    public function testKeepsOtherQuotesAsTyped(string $input, array $expected): void
    {
        $name = (new Parser())->parse($input);

        $this->assertSame($expected, $name->getAll());
        $this->assertSame($input, $name->getSource());
    }

    public function testFollowsTheConfiguredDelimiters(): void
    {
        $input = 'Robert “Bob” Smith';
        $asTyped = ['firstname' => 'Robert', 'middlename' => '“Bob”', 'lastname' => 'Smith'];
        $nickname = ['firstname' => 'Robert', 'nickname' => 'Bob', 'lastname' => 'Smith'];

        // No straight pair, or a straight opener with another closer.
        foreach ([['(' => ')'], ['"' => ')']] as $delimiters) {
            $this->assertSame($asTyped, (new Parser())->setNicknameDelimiters($delimiters)->parse($input)->getAll());
        }

        // A curly pair of the caller's own reads the text as typed.
        $name = (new Parser())->setNicknameDelimiters(['"' => '"', '“' => '”'])->parse($input);
        $this->assertSame($nickname, $name->getAll());
        $this->assertSame($input, $name->getSource());

        // One curly side is enough.
        $name = (new Parser())->setNicknameDelimiters(['"' => '"', '<<' => '”'])->parse('Robert “Bob” <<Rob” Smith');
        $this->assertSame('“Bob”', $name->getMiddlename());
        $this->assertSame('Rob', $name->getNickname());

        $name = (new Parser())->setNicknameDelimiters(['"' => '"', '“' => '>>'])->parse('Robert ”Bob” “Rob>> Smith');
        $this->assertSame('”Bob”', $name->getMiddlename());
        $this->assertSame('Rob', $name->getNickname());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function customWrappers(): array
    {
        return [
            'Unicode wrapper' => ['«', '»'],
            'symmetric wrapper' => ['|', '|'],
            'multi-character wrapper' => ['BEGIN', 'END'],
            'regex punctuation' => ['<@', '@>'],
        ];
    }

    #[DataProvider('customWrappers')]
    public function testCurlyPairInsideCustomWrapperMatchesStraightQuotes(string $open, string $close): void
    {
        $delimiters = ['"' => '"', $open => $close];
        $parser = (new Parser())->setNicknameDelimiters($delimiters);
        foreach ([
            ['Robert ', 'Bob', ' Smith'],
            ['Smith, Robert ', 'Bob, Jr', ', MD'],
            ['Lord ', 'Doc, Jay', ' Smith'],
            ['Robert ', 'Bob', '; Smith'],
        ] as [$prefix, $nickname, $suffix]) {
            $curly = $prefix . $open . '“' . $nickname . '”' . $close . $suffix;
            $straight = $prefix . $open . '"' . $nickname . '"' . $close . $suffix;
            $want = $parser->parse($straight);
            $actual = $parser->parse($curly);
            $this->assertSame($want->getAll(), $actual->getAll());
            $this->assertSame($straight, $actual->getSource());
            $this->assertSame($want->getConfidence(), $actual->getConfidence());
            $this->assertSame(
                Confidence::assess($straight, nicknameDelimiters: $delimiters),
                Confidence::assess($curly, nicknameDelimiters: $delimiters),
            );
        }
    }

    #[DataProvider('customWrappers')]
    public function testCustomWrapperRequiresCompleteTokenBoundary(string $open, string $close): void
    {
        $parser = (new Parser())->setNicknameDelimiters(['"' => '"', $open => $close]);
        foreach ([
            'Robert X' . $open . '“Bob”' . $close . ' Smith',
            'Robert ' . $open . '“Bob”' . $close . 'Y Smith',
            'Robert ' . $open . '“Bob” Smith',
            'Robert ' . $open . '“B"B”' . $close . ' Smith',
        ] as $input) {
            $this->assertSame($input, $parser->parse($input)->getSource());
        }
    }

    public function testDefaultAndExplicitCurlyDelimiterPreserveTheirExistingReading(): void
    {
        $input = 'Robert "“Bob”" Smith';
        $this->assertSame($input, (new Parser())->parse($input)->getSource());

        $input = 'Robert «“Bob”» Smith';
        foreach ([
            ['«' => '»'],
            ['"' => '"', '«' => '»', '“' => '”'],
        ] as $delimiters) {
            $this->assertSame($input, (new Parser())->setNicknameDelimiters($delimiters)->parse($input)->getSource());
        }
    }

    public function testCustomMappersGetTheTextAsTyped(): void
    {
        $input = 'Robert “Bob” Smith';
        $custom = (new Parser())->setMappers([new NicknameMapper(['“' => '”']), new LastnameMapper([]), new FirstnameMapper()]);

        $this->assertSame('Bob', $custom->parse($input)->getNickname());
        $this->assertSame($input, $custom->parse($input)->getSource());

        // Setting a parser's own mappers back keeps the default reading.
        $parser = new Parser();
        $this->assertSame('Bob', $parser->setMappers($parser->getMappers())->parse($input)->getNickname());
    }

    public function testCommaIsShieldedInLongInput(): void
    {
        $name = (new Parser())->parse('Smith, Robert “Bob, ' . str_repeat('x', 5000) . '”');

        $this->assertSame('Smith', $name->getLastname());
        $this->assertSame('Robert', $name->getFirstname());
        $this->assertStringStartsWith('Bob, X', $name->getNickname());
    }

    public function testConfidenceAgreesWithTheParse(): void
    {
        // The comma belongs to the nickname, so it does not settle title or name.
        $curly = 'Lord “Doc, Jay” Smith';
        $straight = 'Lord "Doc, Jay" Smith';
        $expected = Confidence::assess($straight);

        $this->assertTrue($expected['ambiguous']);
        $this->assertSame($expected, Confidence::assess($curly));
        $this->assertSame($expected, (new Parser())->parse($curly)->getConfidence());

        // Without the straight pair the quoted credential keeps its curly quotes and gets no note.
        $credential = 'Jane “do” Smith';
        $this->assertTrue(Confidence::assess($credential)['ambiguous']);
        $this->assertFalse(Confidence::assess($credential, nicknameDelimiters: ['(' => ')'])['ambiguous']);
    }

    public function testConfidenceKeepsTheCustomMapperReading(): void
    {
        // These mappers split at the comma, which decides that "Lord" is a title.
        $custom = (new Parser())->setMappers([new NicknameMapper(['“' => '”']), new LastnameMapper([]), new FirstnameMapper()]);
        $name = $custom->parse('Lord “Doc, Jay” Smith');

        $this->assertSame('Lord', $name->getSalutation());
        $this->assertSame('“Doc', $name->getLastname());
        $this->assertFalse($name->getConfidence()['ambiguous']);

        // The source must be read like its tokens, which keep “Smith” as a name after the comma.
        $this->assertFalse($custom->parse('Lord, “Smith”')->getConfidence()['ambiguous']);
    }
}
