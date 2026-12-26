<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Mapper\SuffixMapper;
use Iliaal\NameParser\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HyphenJoinedCredentialTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function joinedCredentials(): iterable
    {
        yield 'space form' => ['Jane Doe MD-PhD', 'Jane', 'MD-PhD'];
        yield 'comma form' => ['Jane Doe, MD-PhD', 'Jane', 'MD-PhD'];
        yield 'en dash' => ['Jane Doe, MD–PhD', 'Jane', 'MD–PhD'];
        yield 'surname first' => ['Doe, Jane MD-PhD', 'Jane', 'MD-PhD'];
        yield 'surname first, own segment' => ['Doe, Jane, MD-PhD', 'Jane', 'MD-PhD'];
        yield 'surname segment' => ['Doe MD-PhD, Jane', 'Jane', 'MD-PhD'];
        yield 'before the given name' => ['Doe, MD-PhD Jane', 'Jane', 'MD-PhD'];
        yield 'surname only' => ['Doe, MD-PhD', '', 'MD-PhD'];
        yield 'uppercase input' => ['JANE DOE, MD-PHD', 'Jane', 'MD-PhD'];
        yield 'lowercase input' => ['jane doe md-phd', 'Jane', 'MD-PhD'];
        yield 'dotted' => ['Jane Doe, M.D.-Ph.D.', 'Jane', 'MD-PhD'];
        yield 'ambiguous beside unambiguous' => ['Jane Doe PharmD-MBA', 'Jane', 'PharmD-MBA'];
        yield 'mixed separators' => ['Jane Doe MD/PhD-MBA', 'Jane', 'MD/PhD-MBA'];
        yield 'dictionary key with a hyphen first' => ['Jane Doe PA-C-MBA', 'Jane', 'PA-C-MBA'];
        yield 'dictionary key with a hyphen last' => ['Jane Doe MSN-FNP-C', 'Jane', 'MSN-FNP-C'];
        yield 'dictionary key whose first part is not a key' => ['Jane Doe CCC-SLP-PhD', 'Jane', 'CCC-SLP-PhD'];
        yield 'dictionary key with a slash' => ['Jane Doe OTR/L-PhD', 'Jane', 'OTR/L-PhD'];
        yield 'anchors an unknown segment' => ['Jane Doe, MD-PhD, FACS', 'Jane', 'MD-PhD FACS'];
        yield 'anchors a later unknown segment' => ['Doe, Jane, MD-PhD, FACS', 'Jane', 'MD-PhD FACS'];
        yield 'anchors an earlier unknown token' => ['Doe, Jane FACS, MD-PhD', 'Jane', 'FACS MD-PhD'];
        yield 'parenthesized, as (MD)' => ['Jane Doe (MD-PhD)', 'Jane', 'MD-PhD'];
    }

    #[DataProvider('joinedCredentials')]
    public function testJoinedCredentialsAreOneSuffix(string $input, string $first, string $suffix): void
    {
        $name = (new Parser())->parse($input);

        $this->assertSame(
            [$first, '', 'Doe', $suffix],
            [$name->getFirstname(), $name->getMiddlename(), $name->getLastname(), $name->getSuffix()],
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function hyphenatedNames(): iterable
    {
        yield 'names' => ['Jane Smith-Jones', 'Smith-Jones'];
        yield 'credential key inside a name' => ['Jane Smith-Jr', 'Smith-Jr'];
        yield 'only ambiguous keys' => ['Jane PA-DO', 'Pa-Do'];
        yield 'Junior and Senior' => ['Jane Junior-Senior', 'Junior-Senior'];
        yield 'title-case ambiguous key' => ['Jane Do-PhD', 'Do-PhD'];
        yield 'single-letter numeral' => ['Jane V-MD', 'V-Md'];
        yield 'unknown credential' => ['Jane MD-MPH', 'Md-Mph'];
        yield 'empty side' => ['Jane MD-', 'Md-'];
        yield 'doubled hyphen' => ['Jane MD--PhD', 'MD--PhD'];
    }

    #[DataProvider('hyphenatedNames')]
    public function testHyphenatedNamesStayNames(string $input, string $last): void
    {
        $name = (new Parser())->parse($input);

        $this->assertSame(['Jane', $last, ''], [$name->getFirstname(), $name->getLastname(), $name->getSuffix()]);
    }

    public function testOrdinaryComponentsKeepPriorityOverCompoundKeys(): void
    {
        $suffixes = [
            'aa' => 'AA', 'bb' => 'BB', 'cc' => 'CC',
            'aa-bb' => 'AB', 'bb-cc' => 'BC', 'bb/dd' => 'BD',
        ];

        $this->assertSame('AA-BB-CC', SuffixMapper::renderCredential('aa-bb-cc', $suffixes));
        $this->assertSame('AA-BD', SuffixMapper::renderCredential('aa-bb/dd', $suffixes));
        $this->assertNull(SuffixMapper::renderCredential('aa-bb-zz', $suffixes));
        $this->assertNull(SuffixMapper::renderCredential('PA-DO-MA', English::SUFFIXES));

        $name = (new Parser())->parse('Jane Doe, MD/PhD–MBA');
        $this->assertSame(['Jane', 'Doe', 'MD/PhD–MBA'], [
            $name->getFirstname(), $name->getLastname(), $name->getSuffix(),
        ]);
    }

    public function testCompoundSpanIndexesDoNotLeakAcrossDictionaries(): void
    {
        $english = English::SUFFIXES;
        $custom = $english;
        unset($custom['pa-c']);
        $custom['pa/c'] = 'Custom';
        $this->assertSame('PA-C-MBA', SuffixMapper::renderCredential('PA-C-MBA', $english));
        $this->assertNull(SuffixMapper::renderCredential('PA-C-MBA', $custom));
        $this->assertSame('Custom-MBA', SuffixMapper::renderCredential('PA/C-MBA', $custom));
        $this->assertNull(SuffixMapper::renderCredential('PA/C-MBA', $english));
        $this->assertSame('PA-C-MBA', SuffixMapper::renderCredential('PA-C-MBA', $english));

        $custom['pa-c'] = 'Changed';
        $this->assertSame('Changed-MBA', SuffixMapper::renderCredential('PA-C-MBA', $custom));

        $custom['zz/x/y'] = 'Custom-Long';
        $this->assertSame('MD/Custom-Long', SuffixMapper::renderCredential('MD/ZZ/X/Y', $custom));
        unset($custom['zz/x/y']);
        $custom['zz/x'] = 'Custom-Short';
        $this->assertNull(SuffixMapper::renderCredential('MD/ZZ/X/Y', $custom));
        $this->assertSame('MD/Custom-Short', SuffixMapper::renderCredential('MD/ZZ/X', $custom));
    }

    public function testOverlappingCompoundKeysFindACompleteJoin(): void
    {
        $suffixes = ['aa' => 'AA', 'aa-bb' => 'AB', 'bb/cc' => 'BC', 'x-y' => 'XY', 'x-y-z' => 'XYZ', 'z-md' => 'ZMD'];

        $this->assertSame('AA-BC', SuffixMapper::renderCredential('aa-bb/cc', $suffixes));
        $this->assertSame('AB–AA', SuffixMapper::renderCredential('aa-bb–aa', $suffixes));
        $this->assertSame('XY-ZMD', SuffixMapper::renderCredential('x-y-z-md', $suffixes));
        $this->assertSame('XYZ-AA', SuffixMapper::renderCredential('x-y-z-aa', $suffixes));
        $this->assertNull(SuffixMapper::renderCredential('aa-bb-cc', $suffixes));
        $this->assertNull(SuffixMapper::renderCredential("aa-\xE2\x80", $suffixes));
        $this->assertNull(SuffixMapper::renderCredential('Smith', English::SUFFIXES));
    }
}
