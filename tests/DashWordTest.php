<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Confidence;
use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Language\German;
use Iliaal\NameParser\Mapper\FirstnameMapper;
use Iliaal\NameParser\Parser;
use Iliaal\NameParser\Part\AbstractPart;
use Iliaal\NameParser\Part\Firstname;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DashWordTest extends TestCase
{
    /**
     * @return array<string, array{string, array<string, string>}>
     */
    public static function dashProvider(): array
    {
        $john = ['firstname' => 'John', 'lastname' => 'Smith'];
        $smith = ['lastname' => 'Smith'];

        return [
            'after MD'                         => ['John Smith, MD - Chief', ['firstname' => 'Chief', 'lastname' => 'John Smith', 'suffix' => 'MD']],
            'between two names'                => ['John - Smith', $john],
            'en dash'                          => ['John – Smith', $john],
            'two dashes'                       => ['John -- Smith', $john],
            'em dash'                          => ['John — Smith', $john],
            'minus sign'                       => ["John \u{2212} Smith", $john],
            'first word'                       => ['- John Smith', $john],
            'after a title'                    => ['Dr. - John Smith', ['salutation' => 'Dr.'] + $john],
            'before a title'                   => ['- Dr. John Smith', ['salutation' => 'Dr.'] + $john],
            'before a title, comma form'       => ['Smith, - Dr. John', ['salutation' => 'Dr.'] + $john],
            'before a middle name'             => ['Smith, John - Paul', ['firstname' => 'John', 'middlename' => 'Paul', 'lastname' => 'Smith']],
            'after an initial'                 => ['J. - Smith', ['firstname' => 'J.', 'lastname' => 'Smith']],
            'before a surname'                 => ['Anna Smith - Jones', ['firstname' => 'Anna', 'middlename' => 'Smith', 'lastname' => 'Jones']],
            'before a two-letter surname'      => ['Anna Smith - Jo', ['firstname' => 'Anna', 'middlename' => 'Smith', 'lastname' => 'Jo']],
            'before a particle'                => ['John - van der Berg', ['firstname' => 'John', 'lastname' => 'van der Berg']],
            'before the surname segment'       => ['- Smith, John', $john],
            'two before the surname segment'   => ['- - Smith, John', $john],
            'after an article and a title'     => ['The Rev. - Smith, John', ['salutation' => 'Rev.'] + $john],
            'after a title in it'              => ['Dr. - Smith, John', ['salutation' => 'Dr.'] + $john],
            'after a nickname in it'           => ['"Bob" - Smith, John', ['nickname' => 'Bob'] + $john],
            'segment of its own'               => ['Smith, John, -', $john],

            // In place of the given name.
            'no given name'                    => ['- Smith', $smith],
            'no given name, comma form'        => ['Smith, -', $smith],
            'before FACS'                      => ['- Smith, FACS', $smith + ['suffix' => 'FACS']],
            'before a generation'              => ['- Smith, Jr', $smith + ['suffix' => 'Jr']],
            'after a generation'               => ['Smith Jr, -', $smith + ['suffix' => 'Jr']],
            'compound surname'                 => ['John Smith, -', ['lastname' => 'John Smith']],
            'surname particle'                 => ['van Berg, -', ['lastname' => 'van Berg']],
            'particle before two names'        => ['- de la Cruz Garcia, FACS', ['firstname' => 'De', 'middlename' => 'la Cruz', 'lastname' => 'Garcia', 'suffix' => 'FACS']],
            'nothing else'                     => ['-', []],
            'nothing but dashes'               => ['-- -', []],

            // Unchanged.
            'inside a surname segment'         => ['Smith - Jones, Anna', ['firstname' => 'Anna', 'lastname' => 'Smith - Jones']],
            'after a surname particle'         => ['de la Cruz - Garcia, FACS', ['firstname' => 'Facs', 'lastname' => 'de la Cruz - Garcia']],
            'last word of the surname segment' => ['Smith -, Jr', ['firstname' => 'Jr', 'lastname' => 'Smith']],
            'inside a nickname'                => ['John (Jay - Bob) Smith', ['nickname' => 'Jay - Bob'] + $john],
            'spaced quotes'                    => ['John " Bob " Smith', ['nickname' => 'Bob'] + $john],
            'last word'                        => ['John Smith -', $john],
            'before a dictionary suffix'       => ['John Smith - MD', $john + ['suffix' => 'MD']],
            'generation as given name'         => ['Smith, Jr', ['firstname' => 'Jr', 'lastname' => 'Smith']],
            'glued to a word'                  => ['-John Smith-', ['firstname' => '-John', 'lastname' => 'Smith-']],
            'glued after an accented word'     => ['Élodie- Smith', ['firstname' => 'Élodie-', 'lastname' => 'Smith']],
            'dash beside punctuation'          => ['John -. Smith', ['firstname' => 'John', 'middlename' => '-.', 'lastname' => 'Smith']],
            'other punctuation'                => ['? Smith', ['firstname' => '?', 'lastname' => 'Smith']],
            'digits'                           => ['John 2 Smith', ['firstname' => 'John', 'middlename' => '2', 'lastname' => 'Smith']],
            'letter without case'              => ['李 Smith', ['firstname' => '李', 'lastname' => 'Smith']],
        ];
    }

    /**
     * @param  array<string, string>  $expected
     */
    #[DataProvider('dashProvider')]
    public function testDashIsNotAName(string $input, array $expected): void
    {
        $this->assertEquals($expected, (new Parser())->parse($input)->getAll());
        $this->assertEquals($expected, (new Parser([new English(), new German()]))->parse($input)->getAll());
    }

    public function testSurnameFirstOrder(): void
    {
        $parser = (new Parser())->setSurnameFirst(true);

        $this->assertEquals(['firstname' => 'Min', 'lastname' => 'Kim'], $parser->parse('Kim - Min')->getAll());
        $this->assertEquals(['lastname' => 'Kim Min'], $parser->parse('Kim Min, -')->getAll());
    }

    public function testConfidenceReadsTheTitleBehindADash(): void
    {
        $plain = (new Parser())->parse('Lord Smith')->getConfidence();
        $this->assertTrue($plain['ambiguous']);

        foreach (['- Lord Smith', '– -- Lord Smith'] as $input) {
            $this->assertSame($plain, (new Parser())->parse($input)->getConfidence());
            $this->assertSame($plain, Confidence::assess($input));
        }

        $this->assertFalse(Confidence::assess('-')['ambiguous']);
    }

    public function testDashStaysInPartsAndSource(): void
    {
        $name = (new Parser())->parse('John - Smith');

        $this->assertSame('John - Smith', $name->getSource());
        $this->assertSame(['John', '-', 'Smith'], array_map(
            static fn(AbstractPart|string $part): string => is_string($part) ? $part : $part->getValue(),
            $name->getParts(),
        ));
    }

    public function testFirstnameMapperLeavesDashUnmapped(): void
    {
        $mapper = new FirstnameMapper();

        $this->assertSame(['-'], $mapper->map(['-']));
        $this->assertSame([], array_filter($mapper->map(['-', '–']), 'is_object'));
        $this->assertEquals(['-', new Firstname('John')], $mapper->map(['-', 'John']));
    }
}
