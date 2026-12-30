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
            'after comma, in'       => ["Veld, Sophie in 't", 'Sophie', "in 't", '', 'Veld'],
            'after comma, curly in' => ["Veld, Sophie Marie in \u{2019}t", 'Sophie', "Marie in 't", '', 'Veld'],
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
            'in after the comma'     => ['Kim, Mary In', 'Mary', 'In', '', 'Kim'],
            'in before van, comma'   => ['Vries, Mary In van', 'Mary', 'In van', '', 'Vries'],
            'quoted letter'          => ["John 't' Smith", 'John', '', 'T', 'Smith'],
            'longer word'            => ["John 'tis Smith", 'John', "'Tis", '', 'Smith'],
            'longer start'           => ["John Bakker\u{2019}t Smith", 'John', "Bakker\u{2019}t", '', 'Smith'],
            'name before it, comma'  => ["Veld, Sophie Marie 't", 'Sophie', "Marie 't", '', 'Veld'],
            'no surname after in'    => ["Sophie in 't", 'Sophie', '', '', "In 'T"],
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

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function spelledOutInitialsProvider(): array
    {
        return [
            // input, first, middle, last
            'in, uppercase'       => ["I.N. 'T VELD", 'I.N.', '', "'t Veld"],
            'in, lowercase'       => ["i.n. \u{2019}t veld", 'I.N.', '', "'t Veld"],
            'aan'                 => ["A.A.N. 't Goor", 'A.A.N.', '', "'t Goor"],
            'aan as middle name'  => ["Jan A.A.N. 't Goor", 'Jan', 'A.A.N.', "'t Goor"],
            'aan after comma'     => ["Goor, Sophie A.A.N. 't", 'Sophie', "A.A.N. 't", 'Goor'],
            'aan, no periods'     => ["AAN 't Goor", 'Aan', '', "'t Goor"],
            'uit, with nickname'  => ["UIT (Bob) 't Broek", 'Uit', '', "'t Broek"],
            'aan, nickname after' => ["AAN 't (BOB) Goor", 'Aan', '', "'t Goor"],
            'one period'          => ["In. 't Veld", 'In.', '', "'t Veld"],
            'van'                 => ["V.A.N. 't Hoff", 'V.A.N.', '', "'t Hoff"],
            'van, with nickname'  => ["V.A.N. (Bob) 't Hoff", 'V.A.N.', '', "'t Hoff"],
            "van before van 't"   => ["V.A.N. van 't Hoff", 'V.A.N.', '', "van 't Hoff"],
            "den before van't"    => ["D.E.N. van't Hoff", 'D.E.N.', '', "van't Hoff"],
            'st, uppercase'       => ["S.T. 'T HOOFT", 'S.T.', '', "'t Hooft"],
            'uppercase surname'   => ["AAN 'T GOOR", '', '', "aan 't Goor"],
            'uppercase, comma'    => ["GOOR, SOPHIE AAN 'T", 'Sophie', "aan 't", 'Goor'],
            'title case'          => ["Aan 't Goor", '', '', "aan 't Goor"],
            'without the article' => ['V.A.N. de Berg', '', '', 'van de Berg'],
        ];
    }

    #[DataProvider('spelledOutInitialsProvider')]
    public function testInitialsThatSpellAParticle(string $input, string $first, string $middle, string $last): void
    {
        $name = (new Parser())->parse($input);

        $this->assertSame([$first, $middle, $last], [$name->getFirstname(), $name->getMiddlename(), $name->getLastname()]);
    }

    /**
     * @return array<string, array{string, string, string, string, string}>
     */
    public static function unknownCredentialProvider(): array
    {
        return [
            // input, first, initials, last, suffix
            'van'                  => ['van Horn Smith, FACS', 'Facs', '', 'van Horn Smith', ''],
            'article'              => ["'t Hooft Smith, FACS", 'Facs', '', "'t Hooft Smith", ''],
            'article, curly'       => ["\u{2019}t Hooft Smith, FACS", 'Facs', '', "'t Hooft Smith", ''],
            'article after title'  => ["Mr. 't Hooft Smith, FACS", 'Facs', '', "'t Hooft Smith", ''],
            'in and article'       => ["In 't Veld Smith, FACS", 'Facs', '', "in 't Veld Smith", ''],
            'nickname inside'      => ["In (Jantje) 't Veld Smith, FACS", 'Facs', '', "in 't Veld Smith", ''],
            'in, one word'         => ['In Kim, FACS', 'In', '', 'Kim', 'FACS'],
            'in without article'   => ['In Kim Lee, FACS', 'In', '', 'Lee', 'FACS'],
            'in before a particle' => ['In van Lee Kim, FACS', 'In', '', 'Kim', 'FACS'],
            'initial, van'         => ['J. van Horn Smith, FACS', 'Facs', '', 'J. van Horn Smith', ''],
            'initial, article'     => ["J. 't Hooft Smith, FACS", "'T", 'J.', 'Smith', 'FACS'],
            'initial, in'          => ["J. in 't Veld Smith, FACS", 'In', 'J.', 'Smith', 'FACS'],
            "initial, van't"       => ["J. van't Hoff Smith, FACS", "Van't", 'J.', 'Smith', 'FACS'],
            "initial, van\u{2019}t"  => ["J. van\u{2019}t Hoff Smith, FACS", "Van\u{2019}t", 'J.', 'Smith', 'FACS'],
            "van't"                => ["Van't Hoff Smith, FACS", 'Facs', '', "van't Hoff Smith", ''],
            'dotted aan'           => ["A.A.N. 't Goor, FACS", 'A.A.N.', '', "'t Goor", 'FACS'],
            'dotted aan, two'      => ["A.A.N. 't Goor Smith, FACS", 'A.A.N.', '', 'Smith', 'FACS'],
            'uppercase aan'        => ["AAN 't Goor Smith, FACS", 'Aan', '', 'Smith', 'FACS'],
            'title-case aan'       => ["Aan 't Goor Smith, FACS", 'Facs', '', "aan 't Goor Smith", ''],
            'given name first'     => ["Jan 't Hooft, FACS", 'Jan', '', "'t Hooft", 'FACS'],
        ];
    }

    /**
     * An unknown uppercase word after the comma is a credential only when the left side has a given name.
     */
    #[DataProvider('unknownCredentialProvider')]
    public function testUnknownCredentialAfterTheSurname(string $input, string $first, string $initials, string $last, string $suffix): void
    {
        $name = (new Parser())->parse($input);

        $this->assertSame(
            [$first, $initials, $last, $suffix],
            [$name->getFirstname(), $name->getInitials(), $name->getLastname(), $name->getSuffix()],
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
