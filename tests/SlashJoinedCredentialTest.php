<?php

namespace Tests\Iliaal\NameParser;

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
