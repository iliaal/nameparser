<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Confidence;
use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Mapper\FirstnameMapper;
use Iliaal\NameParser\Mapper\LastnameMapper;
use Iliaal\NameParser\Mapper\SuffixMapper;
use Iliaal\NameParser\Parser;
use Iliaal\NameParser\Text;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SpacedCredentialTest extends TestCase
{
    /**
     * @return array<string, array{string, string, array<string, string>}>
     */
    public static function spacedCredentials(): array
    {
        $john = ['firstname' => 'John', 'lastname' => 'Smith'];
        $phd = $john + ['suffix' => 'PhD'];

        return [
            'after a comma' => ['John Smith, Ph. D.', 'John Smith, Ph.D.', $phd],
            'without a comma' => ['John Smith Ph. D.', 'John Smith Ph.D.', $phd],
            'surname first' => ['Smith, John Ph. D.', 'Smith, John Ph.D.', $phd],
            'no space after the comma' => ['John Smith,Ph. D.,MD', 'John Smith,Ph.D.,MD', $john + ['suffix' => 'PhD MD']],
            'before a semicolon' => ['John Smith, Ph. D.; MD', 'John Smith, Ph.D.; MD', $john + ['suffix' => 'PhD MD']],
            'before a colon' => ['John Smith Ph. D.: MD', 'John Smith Ph.D.: MD', $john + ['suffix' => 'PhD MD']],
            'only one period' => ['John Smith, Ph. D', 'John Smith, Ph.D', $phd],
            'no periods' => ['John Smith Ph D', 'John Smith PhD', $phd],
            'uppercase' => ['JOHN SMITH PH D', 'JOHN SMITH PHD', $phd],
            'lowercase' => ['john smith, ph. d.', 'john smith, ph.d.', $phd],
            'surname only' => ['Smith, Ph. D.', 'Smith, Ph.D.', ['lastname' => 'Smith', 'suffix' => 'PhD']],
            'surname only, no space' => ['Smith,Ph. D.', 'Smith,Ph.D.', ['lastname' => 'Smith', 'suffix' => 'PhD']],
            'Psy. D.' => ['John Smith, Psy. D.', 'John Smith, Psy.D.', $john + ['suffix' => 'PsyD']],
            'Pharm. D.' => ['John Smith Pharm. D.', 'John Smith Pharm.D.', $john + ['suffix' => 'PharmD']],
            'R. Ph.' => ['John Smith, R. Ph.', 'John Smith, R.Ph.', $john + ['suffix' => 'RPh']],
            'R Ph' => ['John Smith, R Ph', 'John Smith, RPh', $john + ['suffix' => 'RPh']],
            'L. Ac.' => ['John Smith L. Ac.', 'John Smith L.Ac.', $john + ['suffix' => 'LAc']],
            'uppercase L. Ac.' => ['JOHN SMITH, L. AC.', 'JOHN SMITH, L.AC.', $john + ['suffix' => 'LAc']],
            'initial before Ph. D.' => ['Smith, John R. Ph. D.', 'Smith, John R. Ph.D.', $john + ['initials' => 'R.', 'suffix' => 'PhD']],
            'two without a space between' => ['John Smith, R. Ph.,Ph. D.', 'John Smith, R.Ph.,Ph.D.', $john + ['suffix' => 'RPh PhD']],
            'before other credentials' => ['John Smith Ph. D. R. Ph. MD-MBA', 'John Smith Ph.D. R.Ph. MD-MBA', $john + ['suffix' => 'PhD RPh MD-MBA']],
            'before a credential and a comma' => ['John Smith Ph. D. MD,RN', 'John Smith Ph.D. MD,RN', $john + ['suffix' => 'PhD MD RN']],
            'before an ambiguous credential' => ['John Smith Ph. D. MA', 'John Smith Ph.D. MA', $john + ['suffix' => 'PhD MA']],
            'before the comma' => ['Smith PH D, John', 'Smith PHD, John', $phd],
            'two credentials' => ['John Smith, R. Ph., Ph. D.', 'John Smith, R.Ph., Ph.D.', $john + ['suffix' => 'RPh PhD']],
        ];
    }

    /**
     * @param  array<string, string>  $expected
     */
    #[DataProvider('spacedCredentials')]
    public function testReadsLikeTheUnspacedForm(string $input, string $unspaced, array $expected): void
    {
        $name = (new Parser())->parse($input);

        $this->assertEquals($expected, $name->getAll());
        $this->assertSame($unspaced, $name->getSource());
        $this->assertSame((new Parser())->parse($unspaced)->getAll(), $name->getAll());
        $this->assertSame(Confidence::assess($unspaced), Confidence::assess($input));
        $this->assertSame($name->getConfidence(), Confidence::assess($input));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function otherSpacedText(): array
    {
        return [
            'possible initials' => ['John Smith, M. D.'],
            'at the start' => ['Ph. D. Nguyen'],
            'name-like word without its period' => ['John Smith Psy D'],
            'LAc without its period' => ['John Smith L Ac'],
            'lowercase LAc could be a name' => ['Smith, john l. ac.'],
            'two periods' => ['John Smith Ph.. D.'],
            'in a nickname' => ['John "Ph. D." Smith'],
            'comma between the words' => ['Smith, Ph., D.'],
            'other second word' => ['Smith, Ph. E.'],
            'before a surname, with periods' => ['John Ph. D. Smith'],
        ];
    }

    #[DataProvider('otherSpacedText')]
    public function testOtherTextIsNotJoined(string $input): void
    {
        $this->assertSame($input, (new Parser())->parse($input)->getSource());
    }

    /**
     * @return array<string, array{string, array<string, string>}>
     */
    public static function initials(): array
    {
        $john = ['firstname' => 'John', 'initials' => 'P H D', 'lastname' => 'Smith'];

        return [
            'before the surname' => ['John PH D Smith', $john],
            'before the surname and a credential' => ['John PH D Smith MD', $john + ['suffix' => 'MD']],
            'before the surname and a comma' => ['John PH D Smith, RN', $john + ['suffix' => 'RN']],
            'before the given name' => ['Smith, PH D John', $john],
            'before a middle name' => ['Smith, John PH D Paul', $john + ['middlename' => 'Paul']],
            'before a surname that is also a credential' => ['John PH D Do', ['lastname' => 'Do'] + $john],
        ];
    }

    /**
     * @param  array<string, string>  $expected
     */
    #[DataProvider('initials')]
    public function testInitialsBeforeANameStayInitials(string $input, array $expected): void
    {
        $name = (new Parser())->parse($input);

        $this->assertEquals($expected, $name->getAll());
        $this->assertSame($input, $name->getSource());
    }

    /**
     * Joining credentials must not hide words from the token limit.
     */
    public function testTokenLimitCountsTheWordsAsTyped(): void
    {
        $atLimit = 'John' . str_repeat(' Ph. D.', intdiv(Text::MAX_INPUT_TOKENS, 2) - 1) . ' MD';

        $this->assertSame('John', (new Parser())->parse($atLimit)->getFirstname());
        $this->assertFalse(Confidence::assess($atLimit)['ambiguous']);

        $refused = 0;
        foreach ([(new Parser())->parse(...), Confidence::assess(...)] as $entryPoint) {
            foreach ([' MD', " MD\xFF"] as $extra) {
                try {
                    $entryPoint($atLimit . $extra);
                } catch (\LengthException) {
                    $refused++;
                }
            }
        }
        $this->assertSame(4, $refused);
    }

    public function testReferenceInTheDictionaryDoesNotChangeTheCachedCredentials(): void
    {
        $rendered = 'PhD';
        $suffixes = ['phd' => &$rendered];
        $this->assertSame('Smith Ph.D.', SuffixMapper::joinSpacedCredentials('Smith Ph. D.', $suffixes));

        $rendered = 'PHD';
        $this->assertSame('Smith Ph. D.', SuffixMapper::joinSpacedCredentials('Smith Ph. D.', $suffixes));
    }

    public function testOnlySmallDictionariesAreCached(): void
    {
        $property = new \ReflectionProperty(SuffixMapper::class, 'spacedCredentials');
        $filler = array_fill_keys(array_map(static fn(int $i): string => "x$i", range(1, 4095)), 'X');
        $longKey = str_repeat('x', 64);
        $dictionaries = [
            'entries at the limit' => [['phd' => 'PhD'] + $filler, true],
            'one entry more' => [['phd' => 'PhD', 'md' => 'MD'] + $filler, false],
            'strings at the limit' => [['phd' => 'PhD', $longKey => $longKey], true],
            'longer key' => [['phd' => 'PhD', $longKey . 'x' => 'X'], false],
            'longer credential' => [['phd' => 'PhD', 'x' => $longKey . 'x'], false],
        ];

        foreach ($dictionaries as $case => [$suffixes, $isCached]) {
            SuffixMapper::joinSpacedCredentials('Smith Ph. D.', ['phd' => 'PhD']);
            $this->assertSame('Smith Ph.D.', SuffixMapper::joinSpacedCredentials('Smith Ph. D.', $suffixes), $case);
            $cache = $property->getValue();
            $this->assertIsArray($cache);
            $this->assertSame($isCached ? $suffixes : ['phd' => 'PhD'], $cache[0], $case);
        }
    }

    public function testConfiguredCredentialsFollowTheirRenderedForm(): void
    {
        $language = new class extends English {
            #[\Override]
            public function getSuffixes(): array
            {
                return ['edd' => 'EdD', 'dds' => 'DDS', 'mök' => 'MÖk', 'doctor' => 'PhD'];
            }
        };
        $sources = [
            'John Smith, Ed. D.' => 'John Smith, Ed.D.',
            // A given name and an initial.
            'Smith, Ed D' => 'Smith, Ed D',
            'John Smith, m. ök.' => 'John Smith, m.ök.',
            'John Smith, Dd. S.' => 'John Smith, Dd. S.',
            // "PhD" is only a rendered form here, not a key.
            'John Smith, Ph. D.' => 'John Smith, Ph. D.',
        ];

        foreach ($sources as $input => $source) {
            $this->assertSame($source, (new Parser([$language]))->parse($input)->getSource());
            // The built-in dictionary in between must not reuse the configured one.
            $this->assertSame('Smith, Ph.D.', (new Parser())->parse('Smith, Ph. D.')->getSource());
        }
    }

    public function testCustomMappersGetTheTextAsTyped(): void
    {
        $parser = (new Parser())->setMappers([new LastnameMapper([]), new FirstnameMapper()]);

        $this->assertSame('John Smith Ph. D.', $parser->parse('John Smith Ph. D.')->getSource());

        $parser = new Parser();
        $parser->setMappers($parser->getMappers());

        $this->assertSame('PhD', $parser->parse('John Smith Ph. D.')->getSuffix());
    }
}
