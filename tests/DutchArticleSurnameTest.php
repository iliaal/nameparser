<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Language\German;
use Iliaal\NameParser\Mapper\LastnameMapper;
use Iliaal\NameParser\Mapper\MiddlenameMapper;
use Iliaal\NameParser\Parser;
use Iliaal\NameParser\Part\Firstname;
use Iliaal\NameParser\Part\LastnamePrefix;
use Iliaal\NameParser\Part\MiddlenamePrefix;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DutchArticleSurnameTest extends TestCase
{
    /**
     * @return array<string, array{string, string, string, string, string}>
     */
    public static function surnameProvider(): array
    {
        return [
            // input, first, middle, lastname prefix, last
            'article'               => ["Gerard 't Hooft", 'Gerard', '', "'t", "'t Hooft"],
            'after van'             => ["Jan van 't Hoff", 'Jan', '', "van 't", "van 't Hoff"],
            'one word'              => ["Jan van't Hoff", 'Jan', '', "van't", "van't Hoff"],
            'after in'              => ["Sophie in 't Veld", 'Sophie', '', "in 't", "in 't Veld"],
            'after op'              => ["Hans op 't Hof", 'Hans', '', "op 't", "op 't Hof"],
            'after aan'             => ["Piet aan 't Goor", 'Piet', '', "aan 't", "aan 't Goor"],
            'after uit'             => ["Piet uit 't Broek", 'Piet', '', "uit 't", "uit 't Broek"],
            'curly apostrophe'      => ["Jan van \u{2019}t Hoff", 'Jan', '', "van 't", "van 't Hoff"],
            'curly opening quote'   => ["Jan van \u{2018}t Hoff", 'Jan', '', "van 't", "van 't Hoff"],
            'one word, curly'       => ["Jan van\u{2019}t Hoff", 'Jan', '', "van't", "van't Hoff"],
            'uppercase'             => ["SOPHIE IN 'T VELD", 'Sophie', '', "in 't", "in 't Veld"],
            'one word, uppercase'   => ["JAN VAN'T HOFF", 'Jan', '', "van't", "van't Hoff"],
            'one word, curly caps'  => ["JAN VAN\u{2019}T HOFF", 'Jan', '', "van't", "van't Hoff"],
            'middle name'           => ["Jan Piet van 't Hoff", 'Jan', 'Piet', "van 't", "van 't Hoff"],
            'title'                 => ["Mr. van 't Hoff", '', '', "van 't", "van 't Hoff"],
            'title, article only'   => ["Mr. 't Hooft", '', '', "'t", "'t Hooft"],
            'title, one word'       => ["Mr. Van't Hoff", '', '', "van't", "van't Hoff"],
            'surname only'          => ["'t Hooft", '', '', "'t", "'t Hooft"],
            'suffix MD'             => ["Jan van 't Hoff, MD", 'Jan', '', "van 't", "van 't Hoff"],
            'nickname before'       => ["Jan (Jantje) in 't Veld", 'Jan', '', "in 't", "in 't Veld"],
            'nickname inside'       => ["Jan in (Jantje) 't Veld", 'Jan', '', "in 't", "in 't Veld"],
            'quoted nickname after' => ["Jan van 't Hoff 'Jantje'", 'Jan', '', "van 't", "van 't Hoff"],
            'comma'                 => ["Van 't Hoff, Jan", 'Jan', '', "van 't", "van 't Hoff"],
            'comma, preposition'    => ["In 't Veld, Sophie", 'Sophie', '', "in 't", "in 't Veld"],
            'comma, capitals after' => ["'t Hooft, GERARD", 'Gerard', '', "'t", "'t Hooft"],
            'particles after comma' => ["Hoff, Jan van 't", 'Jan', "van 't", '', 'Hoff'],
            'compound surname'      => ["Anna Bakker-van 't Hof", 'Anna', '', "'t", "Bakker-Van 't Hof"],
        ];
    }

    #[DataProvider('surnameProvider')]
    public function testArticleBelongsToSurname(string $input, string $first, string $middle, string $prefix, string $last): void
    {
        $name = (new Parser())->parse($input);

        $this->assertSame(
            [$first, $middle, $prefix, $last],
            [$name->getFirstname(), $name->getMiddlename(), $name->getLastnamePrefix(), $name->getLastname()],
        );
    }

    public function testInitialsBeforeTheSurname(): void
    {
        $name = (new Parser())->parse("J.H. van 't Hoff");

        $this->assertSame(['J', 'H', "van 't Hoff"], [$name->getFirstname(), $name->getInitials(), $name->getLastname()]);
    }

    /**
     * @return array<string, array{string, string, string, string, string}>
     */
    public static function otherWordProvider(): array
    {
        return [
            // input, first, middle, nickname, last
            'in without the article' => ['Mary In Kim', 'Mary', 'In', '', 'Kim'],
            'in before a particle'   => ['Mary In de Vries', 'Mary', 'In', '', 'de Vries'],
            'quoted letter'          => ["John 't' Smith", 'John', '', 'T', 'Smith'],
            'longer word'            => ["John 'tis Smith", 'John', "'Tis", '', 'Smith'],
            'longer start'           => ["John Bakker\u{2019}t Smith", 'John', "Bakker\u{2019}T", '', 'Smith'],
            'no surname after it'    => ["John 't", 'John', '', '', "'T"],
        ];
    }

    #[DataProvider('otherWordProvider')]
    public function testOtherWordsAreUnchanged(string $input, string $first, string $middle, string $nickname, string $last): void
    {
        $name = (new Parser())->parse($input);

        $this->assertSame(
            [$first, $middle, $nickname, $last],
            [$name->getFirstname(), $name->getMiddlename(), $name->getNickname(), $name->getLastname()],
        );
    }

    public function testLanguageWithoutTheArticleLeavesIt(): void
    {
        $name = (new Parser([new German()]))->parse("Jan in 't Veld");

        $this->assertSame(["In 'T", 'Veld'], [$name->getMiddlename(), $name->getLastname()]);
    }

    public function testLanguageKeysThatAlreadyMatchTheArticleWin(): void
    {
        $language = new class extends English {
            #[\Override]
            public function getLastnamePrefixes(): array
            {
                return ['t' => 'het', "\u{2019}t" => "\u{2019}t"] + parent::getLastnamePrefixes();
            }
        };
        $parser = new Parser([$language]);

        $this->assertSame('van het Hoff', $parser->parse("Jan van 't Hoff")->getLastname());
        $this->assertSame("van \u{2019}t Hoff", $parser->parse("Jan van \u{2019}t Hoff")->getLastname());
    }

    public function testMapperSubclassesKeepTheirOwnKeys(): void
    {
        $mapper = new class (['VAN' => 'van']) extends LastnameMapper {
            #[\Override]
            protected function getKey(string $word): string
            {
                return strtoupper($word);
            }
        };

        $prefix = $mapper->map(['Jan', 'van', 'Dijk'])[1];

        $this->assertInstanceOf(LastnamePrefix::class, $prefix);
        $this->assertSame('van', $prefix->normalize());

        $mapper = new class (true, ['VAN' => 'van']) extends MiddlenameMapper {
            #[\Override]
            protected function getKey(string $word): string
            {
                return strtoupper($word);
            }
        };

        $this->assertInstanceOf(MiddlenamePrefix::class, $mapper->map([new Firstname('Jan'), 'van'])[1]);
    }
}
