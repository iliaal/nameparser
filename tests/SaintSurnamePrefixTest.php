<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Language\German;
use Iliaal\NameParser\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SaintSurnamePrefixTest extends TestCase
{
    /**
     * @return array<string, array{string, string, string, string, string}>
     */
    public static function saintProvider(): array
    {
        return [
            // input, first, middle, lastname prefix, last
            'title case'          => ['Mary St. John', 'Mary', '', 'St.', 'St. John'],
            'no period'           => ['Mary St John', 'Mary', '', 'St.', 'St. John'],
            'upper case'          => ['MARY ST. JOHN', 'Mary', '', 'St.', 'St. John'],
            'lower case'          => ['mary st john', 'Mary', '', 'St.', 'St. John'],
            'comma form'          => ['St. Clair, Mary', 'Mary', '', 'St.', 'St. Clair'],
            'credential'          => ['Mary Ann St. Pierre, MD', 'Mary', 'Ann', 'St.', 'St. Pierre'],
            'nickname before'     => ['Mary (Molly) St. James', 'Mary', '', 'St.', 'St. James'],
            'after a particle'    => ['Mary de St. Croix', 'Mary', '', 'de St.', 'de St. Croix'],
            'before a particle'   => ['Mary St. de Croix', 'Mary', '', 'St. de', 'St. de Croix'],
            'in the middle name'  => ['Smith, Mary St. Clair', 'Mary', 'St. Clair', '', 'Smith'],
            'hyphenated surname'  => ['Mary Smith-St. John', 'Mary', '', '', 'Smith-St. John'],
            'surname on its own'  => ['Mary St.', 'Mary', '', '', 'St.'],
        ];
    }

    #[DataProvider('saintProvider')]
    public function testSaintRendersCapitalised(
        string $input,
        string $first,
        string $middle,
        string $prefix,
        string $last,
    ): void {
        $name = (new Parser())->parse($input);

        $this->assertSame(
            [$first, $middle, $prefix, $last],
            [$name->getFirstname(), $name->getMiddlename(), $name->getLastnamePrefix(), $name->getLastname()],
        );
    }

    public function testSaintKeepsItsFormInExportsAndForThePartner(): void
    {
        $name = (new Parser([new English(), new German()]))->parse('MR. AND MRS. JOHN ST. CLAIR');

        $this->assertSame('St. Clair', $name->toArray()['lastname']);
        $this->assertSame('John St. Clair', $name->getFullName());
        $this->assertSame('Mr. and Mrs. John St. Clair', (string) $name);
        $this->assertSame('Clair', $name->getLastname(true));
        $this->assertSame('Mrs. St. Clair', (string) $name->getPartner());
    }
}
