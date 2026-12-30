<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Confidence;
use Iliaal\NameParser\Parser;
use Iliaal\NameParser\Text;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StructuralTokenBudgetTest extends TestCase
{
    /**
     * @param  array<string, string>  $delimiters
     */
    #[DataProvider('boundaryInputs')]
    public function testConfidenceCountsOnlyStructuralSeparators(string $prefix, int $prefixTokens, string $separator, string $whitespace, array $delimiters): void
    {
        $atLimit = $prefix . $separator . str_repeat('tag' . $separator, Text::MAX_INPUT_TOKENS - $prefixTokens - 1) . 'tag';
        $report = Confidence::assess($atLimit, tokens: ['John', 'Smith'], nicknameDelimiters: $delimiters, whitespace: $whitespace);
        $this->assertSame(['ambiguous' => false, 'notes' => []], $report);

        foreach ([false, true] as $supplied) {
            try {
                Confidence::assess(
                    $atLimit . $separator . 'tag',
                    tokens: $supplied ? ['John', 'Smith'] : null,
                    nicknameDelimiters: $delimiters,
                    whitespace: $whitespace
                );
                $this->fail('Accepted too many tokens');
            } catch (\LengthException $e) {
                $this->assertSame('Name input exceeds the 65536-token limit.', $e->getMessage());
            }
        }

        $parser = (new Parser())->setNicknameDelimiters($delimiters)->setWhitespace($whitespace);
        $this->expectException(\LengthException::class);
        $this->expectExceptionMessage('Name input exceeds the 65536-token limit.');
        $parser->parse($atLimit . $separator . 'tag');
    }

    /**
     * @return iterable<string, array{string, int, string, string, array<string, string>}>
     */
    public static function boundaryInputs(): iterable
    {
        yield 'nested masked commas' => ['John (Bob [A,B], D.O.) Smith', 5, ' ', " \r\n\t", ['(' => ')', '[' => ']']];
        yield 'unclosed wrapper leaves commas structural' => ['John (A,B', 3, ',', " \r\n\t", ['(' => ')']];
        yield 'retained tabs are content' => ["John\tSmith", 1, ',', '', ['(' => ')']];
        yield 'custom single byte delimiters' => ['JOHN {MD,FACS} SMITH', 3, ' ', ' ', ['{' => '}']];
        yield 'large mixed delimiter config cannot mask' => ['John «MD,FACS» Smith', 4, ',', ' ', ['«' => '»']];
    }

    public function testRejectedOversizedInputDoesNotMaterializeAllWords(): void
    {
        // Malformed bulk-import field; distinct noninterned tokens expose
        // the temporary token strings and growing array of the old budget pass.
        $words = [];
        for ($i = 0; $i <= Text::MAX_INPUT_TOKENS; $i++) {
            $words[] = 'record' . $i;
        }
        $input = implode(',', $words);
        unset($words);
        Confidence::assess('John Smith');
        memory_reset_peak_usage();
        $before = memory_get_usage();

        try {
            Confidence::assess($input);
            $this->fail('Accepted too many tokens');
        } catch (\LengthException $e) {
            $peak = memory_get_peak_usage() - $before;
            $this->assertSame('Name input exceeds the 65536-token limit.', $e->getMessage());
            $this->assertLessThan(2 * 1024 * 1024, $peak, 'Preflight built a full temporary token list');
        }
    }
}
