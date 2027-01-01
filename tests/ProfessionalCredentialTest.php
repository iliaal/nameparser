<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Confidence;
use Iliaal\NameParser\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProfessionalCredentialTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function credentials(): iterable
    {
        $credentials = [
            'CPA', 'CFA', 'CFP', 'PMP', 'LLB', 'LLM',
            'BSc', 'MSc', 'MPH', 'MPhil', 'DPhil', 'DrPH',
            'BSN', 'CNA', 'CNM', 'CPNP', 'DNP', 'LVN', 'PMHNP', 'PMHNP-BC', 'RN-BC', 'WHNP',
            'CADC', 'LCMHC', 'LCPC', 'LISW', 'LPCC', 'MFT',
            'OTD', 'RDH', 'RDN', 'RRT',
            'MBBS', 'MBChB', 'MBBCh', 'MBBChir', 'BMBS', 'BMBCh', 'CCFP',
            'ACNP', 'ACNP-BC', 'AGACNP', 'AGACNP-BC', 'AGNP', 'AGNP-C', 'AGPCNP-BC',
            'ANP-BC', 'ANP-C', 'APNP', 'CNS-BC', 'CPNP-PC', 'CRNFA', 'RNFA', 'DNAP',
            'LCSW-C', 'LGSW', 'LSCSW', 'LCMFT', 'LMFTA', 'LMHCA', 'LCAS', 'LCDC',
            'LPCA', 'LPC-S', 'LISW-S', 'CCC-A', 'BCBA-D', 'BCPS', 'BPharm', 'RPA-C', 'MPAS',
            'DHSc', 'IBCLC', 'CDCES',
        ];
        foreach ($credentials as $credential) {
            yield $credential => [$credential];
        }
    }

    #[DataProvider('credentials')]
    public function testCredentialIsNotPartOfTheName(string $credential): void
    {
        $upper = strtoupper($credential);
        $inputs = [
            "Jane Doe $credential",
            "Doe, Jane $credential",
            "Doe, Jane, $credential",
            "JANE DOE, $upper",
            'jane doe ' . strtolower($credential),
            'Jane Doe ' . implode('.', str_split($upper)) . '.',
        ];

        foreach ($inputs as $input) {
            $name = (new Parser())->parse($input);

            $this->assertSame('Jane', $name->getFirstname(), $input);
            $this->assertSame('', $name->getMiddlename(), $input);
            $this->assertSame('Doe', $name->getLastname(), $input);
            $this->assertSame($credential, $name->getSuffix(), $input);
        }

        $this->assertSame("$credential PhD", (new Parser())->parse("Jane Doe $credential PhD")->getSuffix());
        $this->assertSame("MD/$credential", (new Parser())->parse("Jane Doe MD/$credential")->getSuffix());
        $this->assertFalse(Confidence::assess("Jane Doe $credential")['ambiguous']);
    }

    /**
     * Credentials left out of the dictionary because they are also names.
     *
     * @return iterable<string, array{string}>
     */
    public static function nameLikeCredentials(): iterable
    {
        yield 'EdD' => ['Edd'];
        yield 'MEd' => ['Med'];
        yield 'COTA' => ['Cota'];
        yield 'AuD' => ['Aud'];
        yield 'OBE' => ['Obe'];
    }

    #[DataProvider('nameLikeCredentials')]
    public function testSurnamesThatSpellACredentialStaySurnames(string $surname): void
    {
        $name = (new Parser())->parse("Jane $surname");

        $this->assertSame('Jane', $name->getFirstname());
        $this->assertSame($surname, $name->getLastname());
        $this->assertSame('', $name->getSuffix());
    }

    /**
     * Credentials left out because a title and two initials spell them.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function titlesBeforeInitials(): iterable
    {
        yield 'MRCP' => ['Mr.C.P. Smith', 'Mr.'];
        yield 'FRCS' => ['Fr.C.S. Smith', 'Fr.'];
        yield 'MSPT' => ['Ms.P.T. Smith', 'Ms.'];
    }

    #[DataProvider('titlesBeforeInitials')]
    public function testTitleBeforeInitialsIsNotACredential(string $input, string $title): void
    {
        $name = (new Parser())->parse($input);

        $this->assertSame($title, $name->getSalutation());
        $this->assertSame('Smith', $name->getLastname());
        $this->assertSame('', $name->getSuffix());
    }
}
