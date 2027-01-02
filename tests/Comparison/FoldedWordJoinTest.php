<?php

namespace Tests\Iliaal\NameParser\Comparison;

use Iliaal\NameParser\Comparison\FoldedWord;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FoldedWordJoinTest extends TestCase
{
    /**
     * @param  list<string>  $words
     * @return list<FoldedWord>
     */
    private static function words(array $words): array
    {
        return array_map(static fn(string $word): FoldedWord => new FoldedWord($word, $word), $words);
    }

    /**
     * @return iterable<string, array{list<string>, list<string>, bool, bool}>
     */
    public static function sequenceProvider(): iterable
    {
        yield 'initials' => [['a', 'b', 'c'], ['abc'], false, true];
        yield 'leading initial not allowed' => [['a', 'beta'], ['abeta'], false, false];
        yield 'leading initial allowed' => [['a', 'beta'], ['abeta'], true, true];
        yield 'trailing initial not allowed' => [['alpha', 'b'], ['alphab'], true, false];
        yield 'mixed tail not allowed' => [['a', 'beta', 'c'], ['abetac'], true, false];
        yield 'class zero' => [['12', '34'], ['1234'], true, false];
        yield 'split middle' => [['alpha', 'beta', 'gamma'], ['alphabeta', 'gamma'], false, true];
        yield 'multiple reachable states' => [['a', 'a', 'aa'], ['aa', 'a', 'a'], false, true];
        yield 'split late' => [['alpha', 'beta', 'gamma'], ['alpha', 'betagamma'], false, true];
        yield 'different prefix cannot be recovered' => [['alpha', 'beta', 'gamma'], ['delta', 'betagamma'], false, false];
        yield 'different tail after reachable prefix' => [['alpha', 'beta', 'gamma'], ['alphabeta', 'delta'], false, false];
        yield 'single letter combining mark' => [["α\u{0301}", 'β'], ["α\u{0301}β"], false, true];
        yield 'eight word join' => [array_fill(0, 8, 'ab'), [str_repeat('ab', 8)], false, true];
        yield 'nine word join rejected' => [array_fill(0, 9, 'ab'), [str_repeat('ab', 9)], false, false];
        yield '32 word split allowed' => [array_fill(0, 32, 'ab'), array_fill(0, 16, 'abab'), false, true];
        yield '33 word split rejected' => [array_fill(0, 33, 'ab'), [...array_fill(0, 16, 'abab'), 'ab'], false, false];
        yield '33 equal words remain equal' => [array_fill(0, 33, 'ab'), array_fill(0, 33, 'ab'), false, true];
    }

    /**
     * @param  list<string>  $left
     * @param  list<string>  $right
     */
    #[DataProvider('sequenceProvider')]
    public function testSequenceTransitions(array $left, array $right, bool $leading, bool $expected): void
    {
        $a = self::words($left);
        $b = self::words($right);
        self::assertSame($expected, FoldedWord::sequencesEqual($a, $b, $leading));
        self::assertSame($expected, FoldedWord::sequencesEqual($b, $a, $leading));
    }

    public function testJoinedAlternateAndStandaloneClassRules(): void
    {
        $words = [new FoldedWord('muller', 'mueller'), new FoldedWord('schmidt', 'schmidt')];
        self::assertTrue(FoldedWord::sequencesEqual($words, self::words(['muellerschmidt'])));
        self::assertTrue(FoldedWord::sequencesEqual(self::words(['mullerschmidt']), $words));
        self::assertFalse(FoldedWord::sequencesEqual($words, self::words(['muellersmith'])));
        $words = [new FoldedWord('schmidt', 'schmidt'), new FoldedWord('muller', 'mueller')];
        self::assertTrue(FoldedWord::sequencesEqual($words, self::words(['schmidtmueller'])));
        self::assertTrue(FoldedWord::sequencesEqual(self::words(['schmidtmuller']), $words));

        self::assertFalse(FoldedWord::canJoinAsWord([]));
        self::assertTrue(FoldedWord::canJoinAsWord(self::words(['123'])));
        self::assertFalse(FoldedWord::canJoinAsWord(self::words(['a', 'beta'])));
        self::assertTrue(FoldedWord::canJoinAsWord(self::words(['a', 'beta']), true));
        self::assertFalse(FoldedWord::canJoinAsWord(self::words(['a', 'beta', 'c']), true));
        self::assertTrue(FoldedWord::canJoinAsWord(self::words(array_fill(0, 8, 'ab'))));
        self::assertFalse(FoldedWord::canJoinAsWord(self::words(array_fill(0, 9, 'ab'))));
    }
}
