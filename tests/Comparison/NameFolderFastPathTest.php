<?php

namespace Tests\Iliaal\NameParser\Comparison;

use Iliaal\NameParser\Comparison\FoldedWord;
use Iliaal\NameParser\Comparison\NameFolder;
use Iliaal\NameParser\Comparison\NameParts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NameFolderFastPathTest extends TestCase
{
    /**
     * Each pair is [primary, alternate].
     *
     * @return array<string, array{string, list<array{0: string, 1: string}>}>
     */
    public static function wordsProvider(): array
    {
        return [
            'empty' => ['', []],
            'single letter' => ['A', [['a', 'a']]],
            'zero' => ['0', [['0', '0']]],
            'digits and letters' => ['Az09 Z9', [['az09', 'az09'], ['z9', 'z9']]],
            'several words' => ['Mary JANE Watson', [['mary', 'mary'], ['jane', 'jane'], ['watson', 'watson']]],
            'leading space' => [' John Smith', [['john', 'john'], ['smith', 'smith']]],
            'trailing space' => ['John Smith ', [['john', 'john'], ['smith', 'smith']]],
            'repeated spaces' => ['John  Smith', [['john', 'john'], ['smith', 'smith']]],
            'trailing newline' => ["John Smith\n", [['john', 'john'], ['smith', 'smith']]],
            'other separators' => ["John\tSmith_Jr-X", [['john', 'john'], ['smith', 'smith'], ['jr', 'jr'], ['x', 'x']]],
            'joined punctuation' => ["O'Connor J.R.", [['oconnor', 'oconnor'], ['jr', 'jr']]],
            'umlaut' => ['Müller', [['muller', 'mueller']]],
            'combining mark' => ["Jose\u{0301} Garcia", [['jose', 'jose'], ['garcia', 'garcia']]],
            'kelvin sign' => ["\u{212A}ELVIN", [['kelvin', 'kelvin']]],
            'non-latin' => ['ИВАН', [['иван', 'иван']]],
            'invalid utf-8' => ["John\xFFSmith", [['john', 'john'], ['smith', 'smith']]],
            'nul byte' => ["John\0Smith", [['john', 'john'], ['smith', 'smith']]],
        ];
    }

    /**
     * @param list<array{0: string, 1: string}> $expected
     */
    #[DataProvider('wordsProvider')]
    public function testFoldsWords(string $text, array $expected): void
    {
        $actual = array_map(
            static fn(FoldedWord $word): array => [$word->primary, $word->alternate],
            NameFolder::foldWords($text),
        );

        self::assertSame($expected, $actual);
    }

    /**
     * @return array<string, array{NameParts, list<string>, list<string>}>
     */
    public static function initialsProvider(): array
    {
        return [
            'plain suffix' => [new NameParts('John JR', 'Smith'), ['john'], ['jr']],
            'dotted initials' => [new NameParts('John J.R.', 'Smith'), ['john', 'jr'], []],
            'dotted initials and ignored punctuation' => [
                new NameParts('John J.R., ', 'Smith'), ['john', 'jr'], [],
            ],
            'dotted initials in middle' => [
                new NameParts('John', 'Smith', 'J.R.'), ['john', 'jr'], [],
            ],
            'suffix in middle' => [
                new NameParts('John', 'Smith', 'JR'), ['john'], ['jr'],
            ],
            'earlier dot does not preserve a suffix' => [
                new NameParts('J. John JR', 'Smith'), ['j', 'john'], ['jr'],
            ],
            'single word suffix' => [new NameParts('JR', 'Smith'), ['jr'], []],
            'single dotted word' => [new NameParts('J.R.', 'Smith'), ['jr'], []],
            'missing given name' => [new NameParts('...', 'Smith'), [], []],
        ];
    }

    /**
     * @param list<string> $given
     * @param list<string> $suffix
     */
    #[DataProvider('initialsProvider')]
    public function testDistinguishesSuffixesFromDottedInitials(NameParts $parts, array $given, array $suffix): void
    {
        $folded = NameFolder::foldName($parts);
        if ($given === []) {
            self::assertNull($folded);

            return;
        }

        self::assertNotNull($folded);
        self::assertSame(
            $given,
            array_map(static fn(FoldedWord $word): string => $word->primary, $folded->given),
        );
        self::assertSame($suffix, $folded->suffix);
    }

    public function testEveryByteMatchesTheGeneralFoldingPath(): void
    {
        // A trailing comma forces the Unicode folding path without adding a word.
        for ($byte = 0; $byte < 256; ++$byte) {
            $c = chr($byte);
            foreach ([$c, 'Ab' . $c, $c . 'Ab', 'Ab ' . $c . ' 09'] as $text) {
                self::assertEquals(
                    NameFolder::foldWords($text . ','),
                    NameFolder::foldWords($text),
                    'byte ' . $byte,
                );
            }
        }
    }
}
