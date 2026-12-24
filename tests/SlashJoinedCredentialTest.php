<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Mapper\SuffixMapper;
use Iliaal\NameParser\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SlashJoinedCredentialTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function joinedCredentials(): iterable
    {
        yield 'space form' => ['Jane Doe MD/PhD', 'Jane', 'Doe', 'MD/PhD'];
        yield 'comma form' => ['Jane Doe, MD/PhD', 'Jane', 'Doe', 'MD/PhD'];
        yield 'surname first' => ['Doe, Jane MD/PhD', 'Jane', 'Doe', 'MD/PhD'];
        yield 'surname first, own segment' => ['Doe, Jane, MD/PhD', 'Jane', 'Doe', 'MD/PhD'];
        yield 'surname segment' => ['Doe MD/PhD, Jane', 'Jane', 'Doe', 'MD/PhD'];
        yield 'before the given name' => ['Doe, MD/PhD Jane', 'Jane', 'Doe', 'MD/PhD'];
        yield 'surname only' => ['Doe, MD/PhD', '', 'Doe', 'MD/PhD'];
        yield 'uppercase input' => ['JANE DOE, MD/PHD', 'Jane', 'Doe', 'MD/PhD'];
        yield 'lowercase input' => ['jane doe md/phd', 'Jane', 'Doe', 'MD/PhD'];
        yield 'dotted' => ['Jane Doe, M.D./Ph.D.', 'Jane', 'Doe', 'MD/PhD'];
        yield 'three credentials' => ['Jane Doe PharmD/MBA/MD', 'Jane', 'Doe', 'PharmD/MBA/MD'];
        yield 'all-caps ambiguous credential' => ['Jane Doe RN/MBA', 'Jane', 'Doe', 'RN/MBA'];
        yield 'exact ambiguous credential' => ['Jane Doe LAc/PhD', 'Jane', 'Doe', 'LAc/PhD'];
        yield 'anchors an unknown segment' => ['Jane Doe, MD/PhD, FACS', 'Jane', 'Doe', 'MD/PhD FACS'];
        yield 'anchors an unknown token' => ['Jane Doe FACS MD/PhD', 'Jane', 'Doe', 'FACS MD/PhD'];
        yield 'rendered beside an unknown token' => ['Jane Doe, M.D./MBA FACS', 'Jane', 'Doe', 'MD/MBA FACS'];
        yield 'anchors an earlier unknown token' => ['Doe, Jane FACS, MD/PhD', 'Jane', 'Doe', 'FACS MD/PhD'];
        yield 'rendered in its own segment' => ['Doe, Jane, m.d./ph.d.', 'Jane', 'Doe', 'MD/PhD'];
        yield 'beside a stray dash' => ['Jane Doe, - MD/MBA', 'Jane', 'Doe', 'MD/MBA'];
        yield 'parenthesized, as (MD)' => ['Jane Doe (MD/PhD)', 'Jane', 'Doe', 'MD/PhD'];
        yield 'title before a surname' => ['Dr. Doe MD/PhD', '', 'Doe', 'MD/PhD'];
        yield 'dictionary key with a slash' => ['Jane Doe OTR/L', 'Jane', 'Doe', 'OTR/L'];
        yield 'compound key before credential' => ['Jane Doe OTR/L/PhD', 'Jane', 'Doe', 'OTR/L/PhD'];
        yield 'compound key after credential' => ['Jane Doe PhD/OTR/L', 'Jane', 'Doe', 'PhD/OTR/L'];
        yield 'compound comma tail' => ['Jane Doe, OTR/L/PhD', 'Jane', 'Doe', 'OTR/L/PhD'];
        yield 'compound surname first' => ['Doe, Jane, PhD/OTR/L', 'Jane', 'Doe', 'PhD/OTR/L'];
        yield 'compound surname segment' => ['Doe OTR/L/PhD, Jane', 'Jane', 'Doe', 'OTR/L/PhD'];
        yield 'compound before given name' => ['Doe, OTR/L/PhD Jane', 'Jane', 'Doe', 'OTR/L/PhD'];
        yield 'compound surname only' => ['Doe, OTR/L/PhD', '', 'Doe', 'OTR/L/PhD'];
        yield 'dotted compound' => ['Jane Doe, M.D./O.T.R./L', 'Jane', 'Doe', 'MD/OTR/L'];
        yield 'repeated compound' => ['Jane Doe otr/l/md/otr/l', 'Jane', 'Doe', 'OTR/L/MD/OTR/L'];
        yield 'ambiguous uppercase beside compound' => ['Jane Doe RN/OTR/L', 'Jane', 'Doe', 'RN/OTR/L'];
        yield 'exact mixed-case ambiguous beside compound' => ['Jane Doe OTR/L/LAc', 'Jane', 'Doe', 'OTR/L/LAc'];
    }

    #[DataProvider('joinedCredentials')]
    public function testJoinedCredentialsAreOneSuffix(string $input, string $first, string $last, string $suffix): void
    {
        $name = (new Parser())->parse($input);

        $this->assertSame(
            [$first, '', $last, $suffix],
            [$name->getFirstname(), $name->getMiddlename(), $name->getLastname(), $name->getSuffix()],
        );
    }

    public function testCustomOverlappingSlashKeysFindACompleteJoin(): void
    {
        $suffixes = [
            'aa' => 'AA',
            'aa/bb' => 'AB',
            'bb/cc' => 'BC',
            'a/b' => 'AB',
            'a/b/c' => 'ABC',
            'c/d' => 'CD',
            'c/dd' => 'CDD',
            'dd' => 'DD',
            'md' => 'MD',
            42 => '42',
        ];

        $this->assertSame('AA/BC', SuffixMapper::renderCredential('AA/BB/CC', $suffixes));
        $this->assertSame('AB/CD', SuffixMapper::renderCredential('a/b/c/d', $suffixes));
        $this->assertSame('MD/ABC', SuffixMapper::renderCredential('MD/A/B/C', $suffixes));
        $this->assertSame('ABC/DD', SuffixMapper::renderCredential('a/b/c/dd', $suffixes));
        $this->assertSame('AB', SuffixMapper::renderCredential('AA/BB', $suffixes));
        $this->assertNull(SuffixMapper::renderCredential('a/b/c/z', $suffixes));
        $this->assertNull(SuffixMapper::renderCredential('MD/UNKNOWN/PhD', ['md' => 'MD', 'phd' => 'PhD']));
    }

    public function testCustomSlashKeyUsesDictionaryRenderingInParser(): void
    {
        $language = new class extends English {
            /**
             * @return array<string, string>
             */
            #[\Override]
            public function getSuffixes(): array
            {
                return ['cert/x/y' => 'Cert-X-Y'] + parent::getSuffixes();
            }
        };

        $name = (new Parser([$language]))->parse('Jane Doe, md/cert/x/y');
        $this->assertSame(['Jane', 'Doe', 'MD/Cert-X-Y'], [
            $name->getFirstname(), $name->getLastname(), $name->getSuffix(),
        ]);
    }

    public function testCompoundJoinRetainsExistingCredentialGuards(): void
    {
        $suffixes = (new English())->getSuffixes();
        foreach (['OTR/L/Do', 'Do/OTR/L', 'OTR/L/V', 'V/OTR/L', 'MD/OTR/L/',
            '/OTR/L/MD', 'OTR//L/MD', 'OTR/L/Unknown', 'DO/MA', 'MD/'] as $token) {
            $this->assertNull(SuffixMapper::renderCredential($token, $suffixes), $token);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function otherSlashTokens(): iterable
    {
        yield 'names' => ['Jane Smith/Jones', 'Smith/Jones'];
        yield 'all-caps name-leaning keys' => ['Jane DO/MA', 'Do/Ma'];
        yield 'title-case ambiguous key' => ['Jane Do/PhD', 'Do/PhD'];
        yield 'single-letter numeral' => ['Jane V/MD', 'V/Md'];
        yield 'empty side' => ['Jane MD/', 'Md/'];
        yield 'unknown credential' => ['Jane MD/MPH', 'Md/Mph'];
    }

    #[DataProvider('otherSlashTokens')]
    public function testOtherSlashTokensStayNames(string $input, string $last): void
    {
        $name = (new Parser())->parse($input);

        $this->assertSame(['Jane', $last, ''], [$name->getFirstname(), $name->getLastname(), $name->getSuffix()]);
    }
}
