<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Confidence;
use Iliaal\NameParser\GluedTitles;
use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Language\German;
use Iliaal\NameParser\LanguageInterface;
use Iliaal\NameParser\Mapper\FirstnameMapper;
use Iliaal\NameParser\Mapper\LastnameMapper;
use Iliaal\NameParser\Mapper\NicknameMapper;
use Iliaal\NameParser\Mapper\SalutationMapper;
use Iliaal\NameParser\Parser;
use Iliaal\NameParser\Text;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GluedTitleTest extends TestCase
{
    /**
     * @return array<string, array{string, string, array<string, string>}>
     */
    public static function gluedTitles(): array
    {
        $john = ['firstname' => 'John', 'lastname' => 'Smith'];
        $hans = ['salutation' => 'Prof. Dr.', 'firstname' => 'Hans', 'lastname' => 'Müller'];

        return [
            'first name' => ['Dr.John Smith', 'Dr. John Smith', ['salutation' => 'Dr.'] + $john],
            'surname only' => ['Dr.Smith', 'Dr. Smith', ['salutation' => 'Dr.', 'lastname' => 'Smith']],
            'uppercase' => ['DR.JOHN SMITH', 'DR. JOHN SMITH', ['salutation' => 'Dr.'] + $john],
            'uppercase before a mixed-case surname' => ['DR.JOHN Smith', 'DR. JOHN Smith', ['salutation' => 'Dr.'] + $john],
            'lowercase' => ['dr.john smith', 'dr. john smith', ['salutation' => 'Dr.'] + $john],
            'accented name' => ['Dr.Élodie Dupont', 'Dr. Élodie Dupont', ['salutation' => 'Dr.', 'firstname' => 'Élodie', 'lastname' => 'Dupont']],
            'initial' => ['Mr.J. Smith', 'Mr. J. Smith', ['salutation' => 'Mr.', 'firstname' => 'J.', 'lastname' => 'Smith']],
            'two titles' => ['Prof.Dr.Hans Müller', 'Prof. Dr. Hans Müller', $hans],
            'second title' => ['Prof. Dr.Hans Müller', 'Prof. Dr. Hans Müller', $hans],
            'only between the titles' => ['Prof.Dr. Hans Müller', 'Prof. Dr. Hans Müller', $hans],
            'across a space' => ['Rev.Prof. Dr.Hans Müller', 'Rev. Prof. Dr. Hans Müller', ['salutation' => 'Rev. Prof. Dr.'] + $hans],
            'after a connector' => ['Mr. and Mrs.John Smith', 'Mr. and Mrs. John Smith', ['salutation' => 'Mr. and Mrs.'] + $john],
            'after an ampersand' => ['Mr. & Mrs.Smith', 'Mr. & Mrs. Smith', ['salutation' => 'Mr. and Mrs.', 'lastname' => 'Smith']],
            'before a connector' => ['Dr.and Mrs. John Smith', 'Dr. and Mrs. John Smith', ['salutation' => 'Dr. and Mrs.'] + $john],
            'after the article' => ['The Rev.John Smith', 'The Rev. John Smith', ['salutation' => 'Rev.'] + $john],
            'after a longer title' => ['Rt Hon Dr.John Smith', 'Rt Hon Dr. John Smith', ['salutation' => 'Rt Hon. Dr.'] + $john],
            'before the comma' => ['Dr.Smith, John', 'Dr. Smith, John', ['salutation' => 'Dr.'] + $john],
            'before a degree' => ['Dr.Smith, MD', 'Dr. Smith, MD', ['salutation' => 'Dr.', 'lastname' => 'Smith', 'suffix' => 'MD']],
            'after the comma' => ['Smith, Dr.John', 'Smith, Dr. John', ['salutation' => 'Dr.'] + $john],
            'after a comma with no space' => ['Smith,Ms.Jane,MD', 'Smith,Ms. Jane,MD', ['salutation' => 'Ms.', 'firstname' => 'Jane', 'lastname' => 'Smith', 'suffix' => 'MD']],
            'after the comma, all uppercase' => ['SMITH, DR.JOHN', 'SMITH, DR. JOHN', ['salutation' => 'Dr.'] + $john],
            'after an uppercase title' => ['Smith, DR. Prof.John', 'Smith, DR. Prof. John', ['salutation' => 'Dr. Prof.'] + $john],
            'on both sides of the comma' => ['Prof.Smith, Dr.John', 'Prof. Smith, Dr. John', ['salutation' => 'Prof. Dr.'] + $john],
            'title that is also a name' => ['Lord.Ashcroft', 'Lord. Ashcroft', ['salutation' => 'Lord', 'lastname' => 'Ashcroft']],
            'name that is also a degree' => ['DR.VI NGUYEN', 'DR. VI NGUYEN', ['salutation' => 'Dr.', 'firstname' => 'Vi', 'lastname' => 'Nguyen']],
            'straight apostrophe' => ["Ms.N'Diaye", "Ms. N'Diaye", ['salutation' => 'Ms.', 'lastname' => "N'Diaye"]],
            'curly apostrophe' => ['Ms.N’Diaye', 'Ms. N’Diaye', ['salutation' => 'Ms.', 'lastname' => 'N’Diaye']],
            'curly apostrophe in a first name' => ['Ms.N’Golo Smith', 'Ms. N’Golo Smith', ['salutation' => 'Ms.', 'firstname' => 'N’Golo', 'lastname' => 'Smith']],
            'curly apostrophe after the comma' => ['Smith, Dr.Ph’ung', 'Smith, Dr. Ph’ung', ['salutation' => 'Dr.', 'firstname' => 'Ph’Ung', 'lastname' => 'Smith']],
            'curly apostrophe before a hyphen' => ['Ms.N’Diaye-Smith', 'Ms. N’Diaye-Smith', ['salutation' => 'Ms.', 'lastname' => 'N’Diaye-Smith']],
            'opening curly quote as an apostrophe' => ['Ms.N‘Diaye', 'Ms. N‘Diaye', ['salutation' => 'Ms.', 'lastname' => 'N‘Diaye']],
            'non-breaking hyphen' => ["Ms.N\u{2011}Diaye Smith", "Ms. N\u{2011}Diaye Smith", ['salutation' => 'Ms.', 'firstname' => "N\u{2011}Diaye", 'lastname' => 'Smith']],
            'before a nickname' => ['Dr.John (Mr.Bob) Smith', 'Dr. John (Mr.Bob) Smith', ['salutation' => 'Dr.', 'nickname' => 'Mr.Bob'] + $john],
        ];
    }

    /**
     * @param  array<string, string>  $expected
     */
    #[DataProvider('gluedTitles')]
    public function testReadsLikeTheSpacedForm(string $input, string $spaced, array $expected): void
    {
        $name = (new Parser())->parse($input);

        $this->assertEquals($expected, $name->getAll());
        $this->assertSame($spaced, $name->getSource());
        $this->assertSame((new Parser())->parse($spaced)->getAll(), $name->getAll());
        $this->assertSame(Confidence::assess($spaced), Confidence::assess($input));
        $this->assertSame($name->getConfidence(), Confidence::assess($input));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function otherText(): array
    {
        return [
            'degree' => ['Jane Doe, Dr.PH'],
            'degree with more periods' => ['Jane Doe, Dr.P.H.'],
            'slash-joined degrees' => ['Jane Doe, Dr.PH/MPH'],
            'hyphen-joined degrees' => ['Jane Doe, Dr.PH-MPH'],
            'en dash-joined degrees' => ['Jane Doe, Dr.PH–MPH'],
            'unknown uppercase degree' => ['Jane Doe, DR.NAT.MED'],
            'after the first name' => ['John Dr.Smith'],
            'after a second comma' => ['Smith, John, Dr.Bob'],
            'word that is not a title' => ['St.John Smith'],
            'longer word' => ['Drs.John Smith'],
            'title of two words' => ['Rt.Hon.Boris Johnson'],
            'glued ampersand' => ['Mr.&Mrs. Smith'],
            'hyphen after the period' => ['Dr.-Ing. Hans Müller'],
            'two periods' => ['Dr..John Smith'],
            'digit after the period' => ['Dr.3rd Smith'],
            'nickname' => ['"Dr.Bob" John Smith'],
            'nickname of two words' => ['(The Dr.Bob) John Smith'],
            'nickname after a title' => ['(Mr. Dr.Bob) John Smith'],
            'nickname in a quote' => ['Dr. "Mr. Dr.Bob" John Smith'],
            'nickname with a comma' => ['John (Bob, Dr.Jim) Smith'],
            'bracket in the title' => ['(Dr).John Smith'],
        ];
    }

    #[DataProvider('otherText')]
    public function testOtherTextStaysAsTyped(string $input): void
    {
        $this->assertSame($input, (new Parser())->parse($input)->getSource());
    }

    public function testCredentialsKeepTheirReading(): void
    {
        $parser = new Parser();

        $this->assertSame('DrPH', $parser->parse('Jane Doe, Dr.PH')->getSuffix());
        $this->assertSame('DrPH/MPH', $parser->parse('Jane Doe, Dr.PH/MPH')->getSuffix());
        $this->assertSame('DR.NAT.MED', $parser->parse('Jane Doe, DR.NAT.MED')->getSuffix());
    }

    public function testUsesTheConfiguredDictionaries(): void
    {
        $german = new Parser([new German()]);
        $this->assertSame('Herr', $german->parse('Hr.Müller')->getSalutation());
        $this->assertSame('The Hr. Müller', $german->parse('The Hr.Müller')->getSource());
        $this->assertSame('Dr.Hans Müller', $german->parse('Dr.Hans Müller')->getSource());
        $this->assertSame('Herr und Frau', $german->parse('Hr. und Fr.Müller')->getSalutation());

        $french = new class implements LanguageInterface {
            #[\Override]
            public function getSuffixes(): array
            {
                return ['mdupont/x' => 'M.Dupont/X'];
            }

            #[\Override]
            public function getSalutations(): array
            {
                return ['m' => 'M.', 'mme' => 'Mme'];
            }

            #[\Override]
            public function getLastnamePrefixes(): array
            {
                return [];
            }
        };
        $parser = new Parser([$french]);
        $this->assertSame('M. Dupont', $parser->parse('M.Dupont')->getSource());
        $this->assertSame('M.Dupont/X', $parser->parse('M.Dupont/X')->getSource());

        // The confidence pass gets the same dictionaries.
        $name = $german->parse('DR.VI NGUYEN');
        $this->assertSame(
            $name->getConfidence(),
            Confidence::assess('DR.VI NGUYEN', $german->getSuffixes(), $german->getSalutations()),
        );
        $this->assertFalse(Confidence::assess('DR.VI NGUYEN', null, ['mr' => 'Mr.'])['ambiguous']);
        $this->assertTrue(Confidence::assess('DR.VI NGUYEN', null, ['dr' => 'Dr.'])['ambiguous']);
        $this->assertTrue(Confidence::assess('DR. UND PROF.VI NGUYEN', connectors: ['und' => 'und'])['ambiguous']);
        $this->assertFalse(Confidence::assess('DR. UND PROF.VI NGUYEN', connectors: [])['ambiguous']);
        $this->assertTrue(Confidence::assess('DR. AND PROF.VI NGUYEN', connectors: [])['ambiguous']);
        $this->assertFalse(Confidence::assess('DR.VI NGUYEN', ['drvi' => 'Dr.Vi', 'vi' => 'VI'])['ambiguous']);
    }

    public function testUsesTheConfiguredNicknameDelimiters(): void
    {
        $parser = (new Parser())->setNicknameDelimiters(['«' => '»']);

        $this->assertSame('«Bob, Dr.Jim» John Smith', $parser->parse('«Bob, Dr.Jim» John Smith')->getSource());
        $this->assertSame('(Bob, Dr. Jim) John Smith', $parser->parse('(Bob, Dr.Jim) John Smith')->getSource());

        // Without the shield, the comma would lead with "DR.VI" and flag the VI in it.
        $this->assertFalse(Confidence::assess('«BOB, DR.VI NGUYEN» JOHN SMITH', nicknameDelimiters: ['«' => '»'])['ambiguous']);
        $this->assertTrue(Confidence::assess('BOB, DR.VI NGUYEN JOHN SMITH', nicknameDelimiters: ['«' => '»'])['ambiguous']);
    }

    public function testCustomMappersGetTheTextAsTyped(): void
    {
        $custom = (new Parser())->setMappers([new LastnameMapper([]), new FirstnameMapper()]);
        $this->assertSame('Dr.John', $custom->parse('Dr.John Smith')->getFirstname());

        // Setting the default list again keeps it a default.
        $promoted = new Parser();
        $promoted->setMappers($promoted->getMappers());
        $this->assertSame('John', $promoted->parse('Dr.John Smith')->getFirstname());
    }

    public function testSplittingStaysInsideTheTokenLimit(): void
    {
        $separate = static fn(string $text): string => GluedTitles::separate(
            $text,
            English::SALUTATIONS,
            English::SUFFIXES,
            SalutationMapper::DEFAULT_CONNECTORS,
            NicknameMapper::DEFAULT_DELIMITERS,
        );

        // Two titles need two bytes of room.
        $limit = Text::MAX_INPUT_TOKENS * 2;
        $text = 'Dr.Dr.A ' . str_repeat('b', $limit - 10);
        $this->assertSame('Dr. Dr. A bb', substr($separate($text), 0, 12));
        $this->assertSame($limit, strlen($separate($text)));
        $this->assertSame($text . 'b', $separate($text . 'b'));

        // Both sides of the comma draw on the same room.
        $text = 'Dr.A,Dr.B ' . str_repeat('b', $limit - 11);
        $this->assertSame('Dr. A,Dr.B b', substr($separate($text), 0, 12));

        // Inputs at the token limit are still accepted, and one more is still refused.
        $words = 'Dr.A' . str_repeat(' b', Text::MAX_INPUT_TOKENS - 1);
        $name = (new Parser())->parse($words);
        $this->assertSame($words, $name->getSource());
        $this->assertFalse($name->getConfidence()['ambiguous']);
        $this->assertFalse(Confidence::assess($words)['ambiguous']);

        foreach ([(new Parser())->parse(...), Confidence::assess(...)] as $entry) {
            try {
                $entry($words . ' b');
                $this->fail('Expected the token limit.');
            } catch (\LengthException $e) {
                $this->assertStringContainsString('65536-token limit', $e->getMessage());
            }
        }
    }
}
