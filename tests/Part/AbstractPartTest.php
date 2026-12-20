<?php

namespace Tests\Iliaal\NameParser\Part;

use Iliaal\NameParser\Part\AbstractPart;
use Iliaal\NameParser\Part\Firstname;
use Iliaal\NameParser\Part\Lastname;
use Iliaal\NameParser\Part\Middlename;
use Iliaal\NameParser\Part\Nickname;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AbstractPartTest extends TestCase
{
    public function testCamelcaseCacheIsInvalidatedOnSetValue(): void
    {
        $part = new Lastname('mcdonald');
        $this->assertSame('Mcdonald', $part->normalize());

        $part->setValue('van der berg');
        $this->assertSame('Van Der Berg', $part->normalize());
    }

    public function testNormalize(): void
    {
        $part = new class ('abc') extends AbstractPart {};
        $this->assertSame('abc', $part->normalize());
    }

    public function testSetValueUnwraps(): void
    {
        $part = new class ('abc') extends AbstractPart {};
        $this->assertSame('abc', $part->getValue());

        $wrapped = new class ($part) extends AbstractPart {};
        $this->assertSame('abc', $wrapped->getValue());
    }

    public function testCamelcaseIsKeyedByWordNotFirstCall(): void
    {
        $part = new class ('irrelevant') extends Lastname {
            /**
             * @return list<string>
             */
            public function camelcaseBoth(): array
            {
                return [$this->camelcase('alpha'), $this->camelcase('beta')];
            }
        };

        $this->assertSame(['Alpha', 'Beta'], $part->camelcaseBoth());
    }

    public function testCompoundKeepsSubclassCallbackDispatch(): void
    {
        $part = new class ("O'BRIEN-SMITH") extends Lastname {
            #[\Override]
            protected function camelcaseReplace(array $matches): string
            {
                return '[' . $matches[0] . ']';
            }
        };

        $this->assertSame("[O]'[BRIEN]-[SMITH]", $part->normalize());
    }

    #[DataProvider('camelcaseProvider')]
    public function testCamelcaseDetection(string $input, string $expected): void
    {
        foreach ([Firstname::class, Lastname::class, Middlename::class, Nickname::class] as $class) {
            $this->assertSame($expected, (new $class($input))->normalize(), $class);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function camelcaseProvider(): iterable
    {
        yield 'standard title case' => ['Macdonald', 'Macdonald'];
        yield 'lowercase' => ['macdonald', 'Macdonald'];
        yield 'uppercase' => ['MACDONALD', 'Macdonald'];
        yield 'uncased script' => ['山田', '山田'];
        yield 'uncased prefix with internal transition' => ['山田aB', '山田aB'];
        yield 'combining accent with internal transition' => ["McDo\u{0301}nald", "McDo\u{0301}nald"];
        yield 'ASCII punctuation' => ['ANNE-MARIE', 'Anne-Marie'];
        yield 'ASCII apostrophe' => ["O'BRIEN", "O'Brien"];
        yield 'ASCII mixed runs and spaces' => ["de la O'NEILL-SMITH", "De La O'Neill-Smith"];
        yield 'preserve repeated separators' => ["jean--luc  o'brien", "Jean--Luc  O'Brien"];
        yield 'mixed case keeps the whole compound spelling' => ["McDonald-o'brien", "McDonald-o'brien"];
        yield 'Unicode compound' => ['élodie-anne', 'Élodie-Anne'];
        yield 'non-ASCII uppercase' => ['ÉLOÏSE', 'Éloïse'];
        yield 'punctuation only' => ['---', '---'];
        yield 'empty' => ['', ''];
        yield 'two-letter initial transition' => ['mA', 'Ma'];
        yield 'lower-upper-lower' => ['iPhone', 'iPhone'];
        yield 'upper-lower-upper' => ['McDonald', 'McDonald'];
        yield 'upper-upper-lower' => ['ABc', 'ABc'];
        yield 'upper-lower-upper ending' => ['AbC', 'AbC'];
        yield 'lower-upper-lower ending' => ['aBc', 'aBc'];
        yield 'lowercase to uppercase tail' => ['macDONALD', 'macDONALD'];
        yield 'single initial transition only' => ['jOHN', 'John'];
    }
}
