<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Confidence;
use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Mapper\FirstnameMapper;
use Iliaal\NameParser\Mapper\LastnameMapper;
use Iliaal\NameParser\Parser;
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
        ];
    }

    #[DataProvider('otherSpacedText')]
    public function testOtherTextIsNotJoined(string $input): void
    {
        $this->assertSame($input, (new Parser())->parse($input)->getSource());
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
