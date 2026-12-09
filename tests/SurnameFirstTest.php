<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Mapper\SalutationMapper;
use Iliaal\NameParser\Parser;
use Iliaal\NameParser\Part\Ignored;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

class SurnameFirstTest extends TestCase
{
    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function provider(): array
    {
        return [
            // input, first, middle, last
            'two-token chinese'   => ['Mao Zedong', 'Zedong', '', 'Mao'],
            'two-token chinese 2' => ['Xi Jinping', 'Jinping', '', 'Xi'],
            'three-token korean'  => ['Kim Jong Un', 'Jong', 'Un', 'Kim'],
            'hyphenated given'    => ['Park Geun-hye', 'Geun-Hye', '', 'Park'],
            'three-token chinese' => ['Lee Kuan Yew', 'Kuan', 'Yew', 'Lee'],
        ];
    }

    #[DataProvider('provider')]
    public function testSurnameFirstOrder(string $input, string $first, string $middle, string $last): void
    {
        $name = (new Parser())->setSurnameFirst(true)->parse($input);

        $this->assertSame($first, $name->getFirstname(), "first name for '$input'");
        $this->assertSame($middle, $name->getMiddlename(), "middle name for '$input'");
        $this->assertSame($last, $name->getLastname(), "last name for '$input'");
    }

    public function testSingleTokenIsLeftAsGivenName(): void
    {
        $name = (new Parser())->setSurnameFirst(true)->parse('Kim');

        $this->assertSame('Kim', $name->getFirstname());
        $this->assertSame('', $name->getLastname());
    }

    public function testCommaFormTakesPrecedence(): void
    {
        $name = (new Parser())->setSurnameFirst(true)->parse('Smith, John');

        $this->assertSame('John', $name->getFirstname());
        $this->assertSame('Smith', $name->getLastname());
    }

    public function testDefaultParserStaysWesternOrdered(): void
    {
        $name = (new Parser())->parse('Mao Zedong');

        $this->assertSame('Mao', $name->getFirstname());
        $this->assertSame('Zedong', $name->getLastname());
    }

    public function testLeadingSalutationIsNotSurname(): void
    {
        $name = (new Parser())->setSurnameFirst(true)->parse('Dr. Kim Jong Un');

        $this->assertSame('Dr.', $name->getSalutation());
        $this->assertSame('Kim', $name->getLastname());
        $this->assertSame('Jong', $name->getFirstname());
        $this->assertSame('Un', $name->getMiddlename());
    }

    public function testLeadingMultiWordSalutationIsPeeled(): void
    {
        $name = (new Parser())->setSurnameFirst(true)->parse('His Honour Kim Jong Un');

        $this->assertSame('His Honour', $name->getSalutation());
        $this->assertSame('Kim', $name->getLastname());
        $this->assertSame('Jong', $name->getFirstname());
        $this->assertSame('Un', $name->getMiddlename());
    }

    #[DataProvider('compoundLeadingSalutationProvider')]
    public function testCompoundLeadingSalutationIsPeeled(string $input, string $salutation, bool $joint): void
    {
        $name = (new Parser())->setSurnameFirst(true)->parse($input);

        $this->assertSame($salutation, $name->getSalutation());
        $this->assertSame($joint, $name->isJoint());
        $this->assertSame('Kim', $name->getLastname());
        $this->assertSame('Jong', $name->getFirstname());
        $this->assertSame('Un', $name->getMiddlename());
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function compoundLeadingSalutationProvider(): array
    {
        return [
            'leading article' => ['The Rev. Kim Jong Un', 'Rev.', false],
            'stacked titles'  => ['Rev. Dr. Kim Jong Un', 'Rev. Dr.', false],
            'joint titles'    => ['Mr. and Mrs. Kim Jong Un', 'Mr. and Mrs.', true],
        ];
    }

    public function testCredentialOnlyTailKeepsSurnameFirstOrder(): void
    {
        $name = (new Parser())->setSurnameFirst(true)->parse('Kim Jong Un, MD');

        $this->assertSame('Kim', $name->getLastname());
        $this->assertSame('Jong', $name->getFirstname());
        $this->assertSame('Un', $name->getMiddlename());
        $this->assertSame('MD', $name->getSuffix());
    }

    public function testExplicitCommaGivenStillWinsUnderSurnameFirst(): void
    {
        $name = (new Parser())->setSurnameFirst(true)->parse('Kim, Jong');

        $this->assertSame('Jong', $name->getFirstname());
        $this->assertSame('Kim', $name->getLastname());
    }

    /**
     * @return array<string, array{string, string, string, string, string, string}>
     */
    public static function singleTokenCredentialTailProvider(): array
    {
        // input, salutation, firstname, middlename, lastname, suffix
        return [
            'comma single-token credential tail' => ['Kim, MD', '', '', '', 'Kim', 'MD'],
            'space single-token credential tail' => ['Kim MD', '', '', '', 'Kim', 'MD'],
            'salutation with single-token credential tail' => ['Dr. Kim, MD', 'Dr.', '', '', 'Kim', 'MD'],
            'salutation with space credential tail' => ['Dr. Kim MD', 'Dr.', '', '', 'Kim', 'MD'],
            'interrupted tail keeps surname-first order' => ['Kim MD John', '', 'John', '', 'Kim', 'MD'],
            'comma interrupted tail keeps surname-first order' => ['Kim, MD, John', '', 'John', '', 'Kim', 'MD'],
        ];
    }

    #[DataProvider('singleTokenCredentialTailProvider')]
    public function testSingleTokenSurnameFirstCredentialTails(
        string $input,
        string $salutation,
        string $first,
        string $middle,
        string $last,
        string $suffix,
    ): void {
        $name = (new Parser())->setSurnameFirst(true)->parse($input);

        $this->assertSame($salutation, $name->getSalutation(), "salutation for '$input'");
        $this->assertSame($first, $name->getFirstname(), "first name for '$input'");
        $this->assertSame($middle, $name->getMiddlename(), "middle name for '$input'");
        $this->assertSame($last, $name->getLastname(), "last name for '$input'");
        $this->assertSame($suffix, $name->getSuffix(), "suffix for '$input'");
    }

    public function testSpaceFormCredentialTailIsPeeled(): void
    {
        $name = (new Parser())->setSurnameFirst(true)->parse('Kim Jong Un MD');

        $this->assertSame('Kim', $name->getLastname());
        $this->assertSame('Jong', $name->getFirstname());
        $this->assertSame('Un', $name->getMiddlename());
        $this->assertSame('MD', $name->getSuffix());
    }

    /**
     * The caller asserted first-token surname order, so Western particles may misparse.
     */
    public function testParticleLeadingInputHitsFirstTokenLimitation(): void
    {
        $name = (new Parser())->setSurnameFirst(true)->parse('van Gogh Vincent');

        $this->assertSame('Van', $name->getLastname());
        $this->assertSame('Gogh', $name->getFirstname());
        $this->assertSame('Vincent', $name->getMiddlename());
    }

    /**
     * @return iterable<string, array{string, string, string, string, string, string}>
     */
    public static function documentedBoundaryRows(): iterable
    {
        // input, salutation, first, middle, last, suffix
        yield 'explicit multi-token surname' => ['van Gogh, Vincent', '', 'Vincent', '', 'van Gogh', ''];
        yield 'explicit surname with credential' => ['van Gogh, Vincent, MD', '', 'Vincent', '', 'van Gogh', 'MD'];
        yield 'empty comma tail' => ['Kim Jong Un,', '', 'Jong', 'Un', 'Kim', ''];
        yield 'comma alone does not establish surname boundary' => ['van Gogh Vincent,', '', 'Gogh', 'Vincent', 'Van', ''];
        yield 'credential alone does not establish surname boundary' => ['van Gogh Vincent, MD', '', 'Gogh', 'Vincent', 'Van', 'MD'];
        yield 'one token after salutation' => ['Dr. Kim', 'Dr.', '', '', 'Kim', ''];
    }

    #[DataProvider('documentedBoundaryRows')]
    public function testDocumentedSurnameBoundaries(
        string $input,
        string $salutation,
        string $first,
        string $middle,
        string $last,
        string $suffix,
    ): void {
        $name = (new Parser())->setSurnameFirst(true)->parse($input);

        $this->assertSame($salutation, $name->getSalutation());
        $this->assertSame($first, $name->getFirstname());
        $this->assertSame($middle, $name->getMiddlename());
        $this->assertSame($last, $name->getLastname());
        $this->assertSame($suffix, $name->getSuffix());
    }

    public function testIsSurnameFirstGetterRoundTrips(): void
    {
        $parser = new Parser();
        $this->assertFalse($parser->isSurnameFirst());

        $parser->setSurnameFirst(true);
        $this->assertTrue($parser->isSurnameFirst());

        $parser->setSurnameFirst(false);
        $this->assertFalse($parser->isSurnameFirst());
    }

    public function testLeadingSalutationWithCredentialTailKeepsSurname(): void
    {
        $name = (new Parser())->setSurnameFirst(true)->parse('Dr. Kim Jong Un, MD');

        $this->assertSame('Dr.', $name->getSalutation());
        $this->assertSame('Kim', $name->getLastname());
        $this->assertSame('Jong', $name->getFirstname());
        $this->assertSame('Un', $name->getMiddlename());
        $this->assertSame('MD', $name->getSuffix());
    }

    public function testLeadingSalutationMapperIsReusedUntilConfigurationChanges(): void
    {
        $parser = (new Parser())->setSurnameFirst(true);
        $property = new ReflectionProperty(Parser::class, 'leadingSalutationMapper');
        $parser->parse('Kim Jong Un');
        $mapper = $property->getValue($parser);
        $this->assertInstanceOf(SalutationMapper::class, $mapper);

        $joint = $parser->parse('Mr. and Mrs. Kim Jong Un');
        $this->assertTrue($joint->isJoint());
        $this->assertSame('Kim', $joint->getLastname());
        $this->assertSame($mapper, $property->getValue($parser));

        $parser->setNicknameDelimiters(['<<' => '>>']);
        $name = $parser->parse('His Honour Kim Jong Un');
        $this->assertSame('His Honour', $name->getSalutation());
        $this->assertSame('Kim', $name->getLastname());
        $this->assertNotSame($mapper, $property->getValue($parser));
    }

    public function testLeadingTitleProbeHandlesArticleSingleAndMultiWordTitles(): void
    {
        $language = new class extends English {
            /**
             * @return array<string, string>
             */
            #[\Override]
            public function getSalutations(): array
            {
                return ['rev' => 'Rev.', 'his honour' => 'His Honour'];
            }
        };

        $parser = (new Parser([$language]))->setSurnameFirst(true);
        foreach (['The Rev.' => 'Rev.', 'Rev.' => 'Rev.', 'His Honour' => 'His Honour'] as $title => $expected) {
            $name = $parser->parse("$title Kim Jong");
            $this->assertSame($expected, $name->getSalutation());
            $this->assertSame('Kim', $name->getLastname());
            $this->assertSame('Jong', $name->getFirstname());
        }
    }

    public function testSurnameFirstReadsSubclassSalutationsOnEachParse(): void
    {
        $parser = new class extends Parser {
            public bool $includeCoach = false;

            /**
             * @return array<int|string, string>
             */
            #[\Override]
            public function getSalutations(): array
            {
                return parent::getSalutations() + ($this->includeCoach ? ['coach' => 'Coach'] : []);
            }
        };

        $parser->setSurnameFirst(true);
        // One remaining token exercises the leading check without building a segment parser.
        $this->assertSame('Dr.', $parser->parse('Dr. Kim')->getSalutation());
        $parser->includeCoach = true;

        $name = $parser->parse('Coach Kim Jong');
        $this->assertSame('Coach', $name->getSalutation());
        $this->assertSame('Kim', $name->getLastname());
        $this->assertSame('Jong', $name->getFirstname());
    }

    public function testPeeledSalutationKeepsIgnoredConnectorVisible(): void
    {
        $name = (new Parser())->setSurnameFirst(true)->parse('Dr. Kim and Jong Un');

        $this->assertSame('Dr.', $name->getSalutation());
        $this->assertSame('Kim', $name->getLastname());
        $this->assertSame('Jong', $name->getFirstname());

        $ignored = [];
        foreach ($name->getParts() as $part) {
            if ($part instanceof Ignored) {
                $ignored[] = $part->getValue();
            }
        }

        $this->assertSame(['and'], $ignored);
    }
}
