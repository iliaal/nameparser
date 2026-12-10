<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Parser;
use Iliaal\NameParser\Text;
use PHPUnit\Framework\TestCase;

final class AsciiCaseFastPathTest extends TestCase
{
    public function testAsciiAndUnicodeTokenCaseSignals(): void
    {
        foreach ([
            ['ALICE', 'ALICE', true, false, true],
            ['alice', 'alice', false, true, true],
            ['Alice', 'Alice', false, false, true],
            ['Md', 'Md', false, false, true],
            ['M.D.', 'MD', true, false, true],
            ['123', '', false, false, false],
            ['', '', false, false, false],
            ['ÉLODIE', 'ÉLODIE', true, false, true],
            ["E\u{0301}lodie", "E\u{0301}lodie", false, false, true],
            ['李', '李', false, false, false],
        ] as [$token, $letters, $upper, $lower, $cased]) {
            self::assertSame(compact('letters', 'upper', 'lower', 'cased'), Text::analyzeToken($token));
            self::assertSame($upper, Text::isUpperCase($token), $token);
            self::assertSame($lower, Text::isLowerCase($token), $token);
            self::assertSame($cased, Text::isCased($token), $token);
        }
    }

    public function testDefaultAndCustomWhitespaceRemainDistinct(): void
    {
        $parser = new Parser();
        $plain = $parser->parse('Dr. Ana Silva, MD')->toArray();

        self::assertSame($plain, $parser->parse(" Dr.\tAna  Silva, MD\n")->toArray());
        self::assertSame('Ana', $plain['firstname']);
        self::assertSame('Silva', $plain['lastname']);

        $parser->setWhitespace(' _');
        self::assertSame('Ana', $parser->parse('Ana_Silva')->getFirstname());
        self::assertSame('Silva', $parser->parse('Ana_Silva')->getLastname());
    }
}
