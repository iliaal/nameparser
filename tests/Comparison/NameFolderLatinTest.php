<?php

namespace Tests\Iliaal\NameParser\Comparison;

use Iliaal\NameParser\Comparison\FoldedWord;
use Iliaal\NameParser\Comparison\LatinFold;
use Iliaal\NameParser\Comparison\NameFolder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NameFolderLatinTest extends TestCase
{
    /**
     * @return array<string, array{string, list<array{0: string, 1: string}>}>
     */
    public static function wordsProvider(): array
    {
        return [
            'leading accent' => ['Élodie', [['elodie', 'elodie']]],
            'middle accent' => ['François', [['francois', 'francois']]],
            'trailing accent' => ['José', [['jose', 'jose']]],
            'single accent' => ['é', [['e', 'e']]],
            'adjacent mapped characters' => ['ßæœé', [['ssaeoee', 'ssaeoee']]],
            'separated mapped characters' => ['Ábcød', [['abcod', 'abcoed']]],
            'umlaut' => ['Müller', [['muller', 'mueller']]],
            'multiple umlauts' => ['Åströmé', [['astrome', 'aastroeme']]],
            'nordic' => ['Søren-Åsa', [['soren', 'soeren'], ['asa', 'aasa']]],
            'three-byte mapped character' => ['Việt', [['viet', 'viet']]],
            'three-byte unmapped character' => ['下é中ệ', [['下e中e', '下e中e']]],
            'three-byte at end' => ['é下', [['e下', 'e下']]],
            'four-byte character' => ["\u{10428}é\u{10429}ệ\u{1042A}", [["\u{10428}e\u{10429}e\u{1042A}", "\u{10428}e\u{10429}e\u{1042A}"]]],
            'four-byte character at end' => ["é\u{10428}", [["e\u{10428}", "e\u{10428}"]]],
            'non-latin' => ['Иван', [['иван', 'иван']]],
            'mixed non-latin' => ['Иванé', [['иванe', 'иванe']]],
            'decomposed' => ["a\u{0308}b", [['ab', 'aeb']]],
            'only combining marks' => ["\u{0301}", [["\u{0301}", "\u{0301}"]]],
            'combining mark after accent' => ["é\u{0308}x", [['ex', 'ex']]],
            '19 bytes' => [str_repeat('a', 17) . 'é', [[str_repeat('a', 17) . 'e', str_repeat('a', 17) . 'e']]],
            '20 bytes' => [str_repeat('a', 18) . 'é', [[str_repeat('a', 18) . 'e', str_repeat('a', 18) . 'e']]],
            '21 bytes' => [str_repeat('a', 19) . 'é', [[str_repeat('a', 19) . 'e', str_repeat('a', 19) . 'e']]],
            'long alternate' => [str_repeat('a', 19) . 'üé', [[str_repeat('a', 19) . 'ue', str_repeat('a', 19) . 'uee']]],
            'plain ascii' => ['John Smith', [['john', 'john'], ['smith', 'smith']]],
            'invalid utf-8' => ["José\xFF", [['jose', 'jose']]],
            'truncated utf-8' => ["José\xC3", [['jose', 'jose']]],
        ];
    }

    /**
     * @param list<array{0: string, 1: string}> $expected
     */
    #[DataProvider('wordsProvider')]
    public function testFoldsUnicodeWords(string $text, array $expected): void
    {
        $actual = array_map(
            static fn(FoldedWord $word): array => [$word->primary, $word->alternate],
            NameFolder::foldWords($text),
        );

        self::assertSame($expected, $actual);
    }

    public function testEveryLatinMappingIsFoldedInsideShortAndLongWords(): void
    {
        self::assertNotEmpty(LatinFold::MAP);
        foreach (LatinFold::MAP as $char => $replacement) {
            self::assertSame(1, mb_strlen($char, 'UTF-8'));
            foreach (['', 'x', str_repeat('y', 21)] as $prefix) {
                $words = NameFolder::foldWords($prefix . $char . 'é');
                self::assertCount(1, $words);
                self::assertSame($prefix . $replacement . 'e', $words[0]->primary);
            }
            $expansion = ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ø' => 'oe', 'å' => 'aa'];
            $words = NameFolder::foldWords('ü' . $char);
            self::assertCount(1, $words);
            self::assertSame('ue' . ($expansion[$char] ?? $replacement), $words[0]->alternate);
        }
    }

    public function testOnlyLongerUnicodeWordsUseTheWholeTranslationTable(): void
    {
        $code = <<<'PHP_CODE'
            namespace Iliaal\NameParser\Comparison;

            /**
             * @param array<string, string> $from
             */
            function strtr(string $string, array $from): string
            {
                if ($from === LatinFold::MAP) {
                    $GLOBALS['latinTableCalls'][] = $string;
                }

                return \strtr($string, $from);
            }

            spl_autoload_register(static function (string $class): void {
                $prefix = 'Iliaal\\NameParser\\';
                if (str_starts_with($class, $prefix)) {
                    require 'src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
                }
            });

            $words = [
                '',
                'John',
                'Anne-Marie',
                'José',
                'Müller',
                'Иван',
                str_repeat('a', 17) . 'é',
                str_repeat('a', 18) . 'é',
                str_repeat('a', 19) . 'é',
                str_repeat('a', 19) . 'ü',
                "José\xFF",
            ];
            $results = [];
            foreach ($words as $word) {
                $GLOBALS['latinTableCalls'] = [];
                NameFolder::foldWords($word);
                $results[] = $GLOBALS['latinTableCalls'];
            }
            echo json_encode($results, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            PHP_CODE;

        $process = proc_open(
            [PHP_BINARY, '-d', 'error_reporting=E_ALL', '-r', $code],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            dirname(__DIR__, 2),
        );
        if (! is_resource($process)) {
            self::fail('Unable to start the Latin folding instrumentation process.');
        }
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);

        self::assertSame('', $stderr);
        self::assertSame(0, $status, $stdout === false ? '' : $stdout);
        self::assertSame(
            json_encode([
                [],
                [],
                [],
                [],
                [],
                [],
                [],
                [],
                [str_repeat('a', 19) . 'é'],
                [str_repeat('a', 19) . 'ü', str_repeat('a', 19) . 'ue'],
                [],
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            $stdout,
        );
    }
}
