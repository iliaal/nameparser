<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Mapper\LastnameMapper;
use Iliaal\NameParser\Parser;
use Iliaal\NameParser\Part\Salutation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TitledSurnameParticleTest extends TestCase
{
    /**
     * @return array<string, array{string, string, string}>
     */
    public static function particleProvider(): array
    {
        return [
            // input, lastname prefix, last
            'lowercase de'         => ['Mr. de Vries', 'de', 'de Vries'],
            'dutch title'          => ['Dhr. van Dijk', 'van', 'van Dijk'],
            'multi-word title'     => ['Rt Hon. von Trapp', 'von', 'von Trapp'],
            'joint title'          => ['Mr. and Mrs. de Vries', 'de', 'de Vries'],
            'uppercase surname'    => ['Mr. de VRIES', 'de', 'de Vries'],
            'accented surname'     => ['Dr. de Évry', 'de', 'de Évry'],
            'two-letter surname'   => ['Mr. van Le', 'van', 'van Le'],
            'suffix'               => ['Mr. la Rue Jr.', 'la', 'la Rue'],
            'credential'           => ['Dr. de Vries, MD', 'de', 'de Vries'],
            'nickname before'      => ['Mr. (Bob) de Vries', 'de', 'de Vries'],
            'nickname inside'      => ['Mr. de (bob) Vries', 'de', 'de Vries'],
            'saint'                => ['Dr. St. John', 'St.', 'St. John'],
            'saint, uppercase'     => ['DR ST JOHN', 'St.', 'St. John'],
            'saint, lowercase'     => ['dr st john', 'St.', 'St. John'],
            'irish o'              => ['Mr. Ó Briain', 'Ó', 'Ó Briain'],
            'irish ni'             => ['Ms. Ní Bhriain', 'Ní', 'Ní Bhriain'],
            'irish ui'             => ['Mrs. Uí Bhriain', 'Uí', 'Uí Bhriain'],
            'irish mhic'           => ['Mrs. Mhic Gearailt', 'Mhic', 'Mhic Gearailt'],
            'decomposed o'         => ["Mr. O\u{0301} Briain", 'Ó', 'Ó Briain'],
            'decomposed ni'        => ["Ms. Ni\u{0301} Bhriain", 'Ní', 'Ní Bhriain'],
            'decomposed ui'        => ["Mrs. Ui\u{0301} Bhriain", 'Uí', 'Uí Bhriain'],
        ];
    }

    #[DataProvider('particleProvider')]
    public function testParticleAfterTitleBelongsToSurname(string $input, string $prefix, string $last): void
    {
        $name = (new Parser())->parse($input);

        $this->assertSame(
            ['', '', $prefix, $last],
            [$name->getFirstname(), $name->getMiddlename(), $name->getLastnamePrefix(), $name->getLastname()],
        );
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function givenNameProvider(): array
    {
        return [
            // input, first, last
            'capitalized van'    => ['Mr. Van Truong', 'Van', 'Truong'],
            'capitalized nic'    => ['Mr. Nic Cage', 'Nic', 'Cage'],
            'uppercase input'    => ['MR DE VRIES', 'De', 'Vries'],
            'lowercase input'    => ['mr van truong', 'Van', 'Truong'],
            'caseless surname'   => ['Mr. van 李小明', 'Van', '李小明'],
            'uppercase initials' => ['DR. S.T. PATEL, MD', 'S.T.', 'Patel'],
            'no last period'     => ['DR. S.T PATEL', 'S.T', 'Patel'],
            'lowercase initials' => ['Mr. d.e. Vries', 'D.E.', 'Vries'],
            'mixed initials'     => ['Dr. S.t. Patel', 'S.T.', 'Patel'],
            'accented initials'  => ['DR. N.Í. BHRIAIN', 'N.Í.', 'Bhriain'],
            'one initial'        => ['Dr. Ó. Briain', 'Ó.', 'Briain'],
            'decomposed initial' => ["Dr. O\u{0301}. Briain", "O\u{0301}.", 'Briain'],
            'decomposed, no last period' => ["DR. N.I\u{0301} BHRIAIN", "N.I\u{0301}", 'Bhriain'],
            'no title'           => ['van Truong', 'Van', 'Truong'],
            'no title, saint'    => ['St. John', 'St.', 'John'],
        ];
    }

    #[DataProvider('givenNameProvider')]
    public function testParticleWithoutThatEvidenceStaysFirstname(string $input, string $first, string $last): void
    {
        $name = (new Parser())->parse($input);

        $this->assertSame([$first, $last], [$name->getFirstname(), $name->getLastname()]);
    }

    public function testPartnerTakesTheWholeSurname(): void
    {
        $name = (new Parser())->parse('Mr. and Mrs. St. John');

        $this->assertSame('Mrs. St. John', (string) $name->getPartner());
    }

    public function testTitleAfterTheSurnameIsNoEvidence(): void
    {
        $parts = (new LastnameMapper((new English())->getLastnamePrefixes()))->map(['van', 'Gogh', new Salutation('Mr.')]);

        $this->assertSame('van', $parts[0]);
    }
}
