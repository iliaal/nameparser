<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Mapper\NicknameMapper;
use Iliaal\NameParser\Parser;
use Iliaal\NameParser\StructuralCommaSplitter;
use PHPUnit\Framework\TestCase;

class CommaMaskMemoryTest extends TestCase
{
    public function testOnlyClosedSpansCommitTheirCommas(): void
    {
        $input = 'Smith, John (outer, [inner, MD] rest, "Bob, Jr" tail,';
        $expected = 'Smith, John (outer, [inner' . "\x00" . ' MD] rest, "Bob' . "\x00" . ' Jr" tail,';
        $this->assertSame($expected, StructuralCommaSplitter::mask($input, NicknameMapper::DEFAULT_DELIMITERS));
        $this->assertSame(['Smith', ' John (outer', ' [inner, MD] rest', ' "Bob, Jr" tail', ''], StructuralCommaSplitter::split($input, NicknameMapper::DEFAULT_DELIMITERS));
    }

    public function testCommaBudgetStillCountsUnclosedSpans(): void
    {
        $input = '(' . str_repeat('a,', 65535) . '[b,c] d,e) (f,g)';
        $expected = '(' . str_repeat("a\x00", 65535) . '[b' . "\x00" . 'c] d,e) (f,g)';
        $this->assertSame($expected, StructuralCommaSplitter::mask($input, NicknameMapper::DEFAULT_DELIMITERS));

        $input = '(' . str_repeat('a,', 65536) . '[b,c]';
        $this->assertSame($input, StructuralCommaSplitter::mask($input, NicknameMapper::DEFAULT_DELIMITERS));
    }

    public function testSparseMaskDoesNotCopyInputWhileLaterSpansAreOpen(): void
    {
        $tail = str_repeat('(', 128) . str_repeat('a', 32768) . str_repeat(')', 128) . ' Smith';
        $input = 'John (Bob, Jr) ' . $tail;
        $expected = 'John (Bob' . "\x00" . ' Jr) ' . $tail;
        $delimiters = NicknameMapper::DEFAULT_DELIMITERS;
        StructuralCommaSplitter::mask($input, $delimiters);
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $masked = StructuralCommaSplitter::mask($input, $delimiters);
        $peak = memory_get_peak_usage() - $before;

        $this->assertSame($expected, $masked);
        $this->assertLessThan(60 * 1024, $peak);
    }

    public function testLargeWrappedFieldDoesNotBuildSparseOffsetMap(): void
    {
        $input = 'John (' . str_repeat('MD,FACP,', 16384) . 'RN) Smith';
        $parser = new Parser();
        $parser->parse($input);
        memory_reset_peak_usage();
        $before = memory_get_usage();

        $name = $parser->parse($input);
        $peak = memory_get_peak_usage() - $before;

        $this->assertSame('John', $name->getFirstname());
        $this->assertSame('Smith', $name->getLastname());
        $this->assertSame(32768, substr_count($name->getNickname(), ','));
        $this->assertLessThan(2 * 1024 * 1024, $peak);
    }
}
