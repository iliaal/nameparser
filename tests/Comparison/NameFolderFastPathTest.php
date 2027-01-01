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

    public function testOnlyTheGeneralInputsAndEligibleInitialsUseExpensiveFolding(): void
    {
        $code = <<<'PHP_CODE'
            namespace Iliaal\NameParser\Comparison;

            function recordFoldingCall(string $name): void
            {
                $GLOBALS['foldingCalls'][$name] = ($GLOBALS['foldingCalls'][$name] ?? 0) + 1;
            }

            /**
             * @param mixed ...$args
             */
            function mb_strtolower(mixed ...$args): string
            {
                recordFoldingCall('general');
                /** @var string $result */
                $result = \mb_strtolower(...$args);

                return $result;
            }

            function preg_match(string $pattern, string $subject, mixed &$matches = null, int $flags = 0, int $offset = 0): int|false
            {
                if (str_contains($pattern, '\\p{L}\\.\\s*\\p{L}')) {
                    recordFoldingCall('initials');
                }

                return \preg_match($pattern, $subject, $matches, $flags, $offset);
            }

            spl_autoload_register(static function (string $class): void {
                $prefix = 'Iliaal\\NameParser\\';
                if (str_starts_with($class, $prefix)) {
                    require 'src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
                }
            });

            $words = [
                '',
                'ABC',
                'abc',
                '0123456789',
                'Mary JANE Watson 09',
                ' John',
                'John ',
                'John  Smith',
                "John\tSmith",
                "John\nSmith",
                'Anne-Marie',
                'José',
            ];
            $names = [
                [new NameParts('John', 'Smith', 'Jane', 'MD')],
                [new NameParts('J.R.', 'Smith', '', 'MD')],
                [new NameParts('John JR', 'Smith', '', 'MD')],
                [new NameParts('John J.R.', 'Smith', '', 'MD')],
                [new NameParts('John', 'Smith', 'J.R.', 'MD')],
                [new NameParts('John', 'Smith', 'JR', 'MD')],
            ];

            $results = ['words' => [], 'initials' => []];
            foreach ($words as $word) {
                $GLOBALS['foldingCalls'] = [];
                NameFolder::foldWords($word);
                $results['words'][] = $GLOBALS['foldingCalls']['general'] ?? 0;
            }
            foreach ($names as [$name]) {
                $GLOBALS['foldingCalls'] = [];
                NameFolder::foldName($name);
                $results['initials'][] = $GLOBALS['foldingCalls']['initials'] ?? 0;
            }
            echo json_encode($results, JSON_THROW_ON_ERROR);
            PHP_CODE;

        $process = proc_open(
            [PHP_BINARY, '-d', 'error_reporting=E_ALL', '-r', $code],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            dirname(__DIR__, 2),
        );
        if (! is_resource($process)) {
            self::fail('Unable to start the folding instrumentation process.');
        }
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);

        self::assertSame('', $stderr);
        self::assertSame(0, $status, $stdout);
        self::assertSame(
            json_encode([
                'words' => [0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 1, 1],
                'initials' => [0, 0, 0, 1, 1, 0],
            ], JSON_THROW_ON_ERROR),
            $stdout,
        );
    }

    public function testEveryByteMatchesTheGeneralFoldingPath(): void
    {
        // A trailing comma forces the Unicode folding path without adding a word.
        for ($byte = 0; $byte < 256; ++$byte) {
            $c = chr($byte);
            foreach ([$c, 'Ab' . $c, $c . 'Ab', 'Ab' . $c . 'Cd', 'Ab ' . $c . ' 09'] as $text) {
                self::assertEquals(
                    NameFolder::foldWords($text . ','),
                    NameFolder::foldWords($text),
                    'byte ' . $byte,
                );
            }
        }
    }
}
