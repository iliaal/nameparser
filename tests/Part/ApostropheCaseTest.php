<?php

namespace Tests\Iliaal\NameParser\Part;

use Iliaal\NameParser\Parser;
use Iliaal\NameParser\Part\Firstname;
use Iliaal\NameParser\Part\Lastname;
use Iliaal\NameParser\Part\Middlename;
use Iliaal\NameParser\Part\Nickname;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ApostropheCaseTest extends TestCase
{
    #[DataProvider('lowercaseProvider')]
    #[DataProvider('capitalProvider')]
    public function testCaseAfterAnApostrophe(string $input, string $expected): void
    {
        foreach ([Firstname::class, Middlename::class, Lastname::class, Nickname::class] as $class) {
            self::assertSame($expected, (new $class($input))->normalize(), $class);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function lowercaseProvider(): iterable
    {
        yield 'last letter' => ["Hawai'i", "Hawai'i"];
        yield 'last letter of an uppercase word' => ["KING'S", "King's"];
        yield 'last letter of a lowercase word' => ["don't", "Don't"];
        // The typed case is the only sign that "Dall'O" needs its capital.
        yield 'Italian surname, uppercase' => ["DALL'O", "Dall'o"];
        yield 'Italian surname, lowercase' => ["dall'o", "Dall'o"];
        yield 'before a hyphen' => ["Eto'o-Smith", "Eto'o-Smith"];
        yield 'before a space' => ["DON'T STOP", "Don't Stop"];
        foreach (["'", '‘', '’'] as $quote) {
            yield "last letter after {$quote}" => ["Eto{$quote}o", "Eto{$quote}o"];
            yield "combining mark before {$quote}" => ["Andre\u{301}{$quote}s", "Andre\u{301}{$quote}s"];
            yield "Cyrillic after {$quote}" => ["Лук{$quote}янов", "Лук{$quote}янов"];
        }
        yield 'accented letter before' => ["Andr\u{E9}'s", "Andr\u{E9}'s"];
        yield 'uppercase combining mark before' => ["ANDRE\u{301}'S", "Andre\u{301}'s"];
        yield 'combining mark on the last letter' => ["Eto'o\u{301}", "Eto'o\u{301}"];
        yield 'Cyrillic typed' => ["Мар'яна", "Мар'яна"];
        yield 'Cyrillic uppercase' => ["МАР'ЯНА", "Мар'яна"];
        yield 'Cyrillic lowercase' => ['дем’янюк', 'Дем’янюк'];
        yield 'one Cyrillic letter before' => ["В'ячеслав", "В'ячеслав"];
        yield 'one Cyrillic letter before, uppercase' => ["В'ЯЧЕСЛАВ", "В'ячеслав"];
        foreach (['я', 'ю', 'є', 'ї', 'ё'] as $letter) {
            yield "Cyrillic {$letter}" => ["Б'{$letter}н", "Б'{$letter}н"];
            yield "Cyrillic {$letter} uppercase" => [mb_strtoupper("Б'{$letter}н"), "Б'{$letter}н"];
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function capitalProvider(): iterable
    {
        yield 'one letter before' => ["O'b", "O'B"];
        yield 'one letter with a combining mark before' => ["O\u{301}'b", "O\u{301}'B"];
        yield 'other Cyrillic letter' => ["Д'артаньян", "Д'Артаньян"];
        yield 'Latin letter before a Cyrillic one' => ["O'янг", "O'Янг"];
        foreach (["'", '‘', '’'] as $quote) {
            yield "typed capital after {$quote}" => ["Te{$quote}O", "Te{$quote}O"];
            yield "typed capital after a combining mark and {$quote}" => ["Te\u{301}{$quote}O", "Te\u{301}{$quote}O"];
        }
        yield 'Italian surname, typed' => ["Dall'O", "Dall'O"];
        yield 'typed Cyrillic capital' => ["Мар'Яна", "Мар'Яна"];
        yield 'typed Cyrillic capital after one letter' => ["Д'Юма", "Д'Юма"];
        yield 'more letters after' => ["De'andre", "De'Andre"];
        yield 'more letters after a combining mark' => ["De'a\u{301}ndre", "De'A\u{301}ndre"];
        yield 'digit after' => ["Sa'a2", "Sa'A2"];
    }

    public function testParsedNameKeepsTheLastLetterLowercase(): void
    {
        $name = (new Parser())->parse("Amar'e (King's) Eto'o");

        self::assertSame(["Amar'e", "King's", "Eto'o"], [$name->getFirstname(), $name->getNickname(), $name->getLastname()]);
    }

    public function testSubclassCallbackStillSeesTheLastLetter(): void
    {
        $part = new class ("Eto'o") extends Lastname {
            #[\Override]
            protected function camelcaseReplace(array $matches): string
            {
                return '[' . $matches[0] . ']';
            }
        };

        self::assertSame("[Eto]'[o]", $part->normalize());
    }
}
