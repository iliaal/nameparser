<?php

namespace Tests\Iliaal\NameParser\Mapper;

use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Mapper\NicknameMapper;
use Iliaal\NameParser\Mapper\SuffixMapper;
use Iliaal\NameParser\Parser;
use Iliaal\NameParser\Part\AbstractPart;
use Iliaal\NameParser\Part\Firstname;
use Iliaal\NameParser\Part\Lastname;
use Iliaal\NameParser\Part\Nickname;
use Iliaal\NameParser\Part\Suffix;
use PHPUnit\Framework\Attributes\DataProvider;

class SuffixMapperTest extends AbstractMapperTestCase
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function provider(): array
    {
        return [
            [
                'input' => [
                    'Mr.',
                    'James',
                    'Blueberg',
                    'PhD',
                ],
                'expectation' => [
                    'Mr.',
                    'James',
                    'Blueberg',
                    new Suffix('PhD'),
                ],
                'arguments' => [
                    'matchSinglePart' => false,
                    'reservedParts' => 2,
                ],
            ],
            [
                'input' => [
                    'Prince',
                    'Alfred',
                    'III',
                ],
                'expectation' => [
                    'Prince',
                    'Alfred',
                    new Suffix('III'),
                ],
                'arguments' => [
                    'matchSinglePart' => false,
                    'reservedParts' => 2,
                ],
            ],
            [
                'input' => [
                    new Firstname('Paul'),
                    new Lastname('Smith'),
                    'Senior',
                ],
                'expectation' => [
                    new Firstname('Paul'),
                    new Lastname('Smith'),
                    new Suffix('Senior'),
                ],
                'arguments' => [
                    'matchSinglePart' => false,
                    'reservedParts' => 2,
                ],
            ],
            [
                'input' => [
                    'Senior',
                    new Firstname('James'),
                    'Norrington',
                ],
                'expectation' => [
                    'Senior',
                    new Firstname('James'),
                    'Norrington',
                ],
                'arguments' => [
                    'matchSinglePart' => false,
                    'reservedParts' => 2,
                ],
            ],
            [
                'input' => [
                    'Senior',
                    new Firstname('James'),
                    new Lastname('Norrington'),
                ],
                'expectation' => [
                    'Senior',
                    new Firstname('James'),
                    new Lastname('Norrington'),
                ],
                'arguments' => [
                    'matchSinglePart' => false,
                    'reservedParts' => 2,
                ],
            ],
            [
                'input' => [
                    'James',
                    'Norrington',
                    'Senior',
                ],
                'expectation' => [
                    'James',
                    'Norrington',
                    new Suffix('Senior'),
                ],
                'arguments' => [
                    false,
                    2,
                ],
            ],
            [
                'input' => [
                    'Norrington',
                    'Senior',
                ],
                'expectation' => [
                    'Norrington',
                    'Senior',
                ],
                'arguments' => [
                    false,
                    2,
                ],
            ],
            [
                'input' => [
                    new Lastname('Norrington'),
                    'Senior',
                ],
                'expectation' => [
                    new Lastname('Norrington'),
                    new Suffix('Senior'),
                ],
                'arguments' => [
                    false,
                    1,
                ],
            ],
            [
                'input' => [
                    'Senior',
                ],
                'expectation' => [
                    new Suffix('Senior'),
                ],
                'arguments' => [
                    true,
                ],
            ],
        ];
    }

    protected function getMapper(bool $matchSinglePart = false, int $reservedParts = 2): SuffixMapper
    {
        $english = new English();

        return new SuffixMapper($english->getSuffixes(), $matchSinglePart, $reservedParts);
    }

    /**
     * @return iterable<string, array{array<int, AbstractPart|string>, list<AbstractPart|string>}>
     */
    public static function credentialRewriteProvider(): iterable
    {
        yield 'trailing credentials' => [
            ['John', 'Smith', 'MD', 'PhD'],
            ['John', 'Smith', new Suffix('MD', 'MD'), new Suffix('PhD', 'PhD')],
        ];
        yield 'leading credentials' => [
            ['MD', 'PhD', 'John', 'Smith'],
            ['John', 'Smith', new Suffix('MD', 'MD'), new Suffix('PhD', 'PhD')],
        ];
        yield 'credentials on both sides of names' => [
            ['MD', 'John', 'Smith', 'PhD'],
            ['John', 'Smith', new Suffix('MD', 'MD'), new Suffix('PhD', 'PhD')],
        ];
        yield 'noise before the first credential' => [
            ['John', 'Smith', '.', 'MD'],
            ['John', 'Smith', new Suffix('MD', 'MD')],
        ];
        yield 'noise after a credential' => [
            ['John', 'Smith', 'MD', '.', 'unknown'],
            ['John', 'Smith', new Suffix('MD', 'MD')],
        ];
        yield 'interrupted credentials and unknown candidate' => [
            ['John', 'MD', 'Smith', 'FACS', 'PhD'],
            ['John', 'Smith', new Suffix('MD', 'MD'), new Suffix('FACS'), new Suffix('PhD', 'PhD')],
        ];
        yield 'sparse integer keys' => [
            [5 => 'MD', 9 => 'John', 12 => 'Smith', 20 => 'PhD'],
            ['John', 'Smith', new Suffix('MD', 'MD'), new Suffix('PhD', 'PhD')],
        ];
        yield 'unanchored noise stays unchanged' => [
            ['John', 'Smith', '.'],
            ['John', 'Smith', '.'],
        ];
    }

    /**
     * @param  array<int, AbstractPart|string>  $input
     * @param  list<AbstractPart|string>  $expected
     */
    #[DataProvider('credentialRewriteProvider')]
    public function testCredentialRewritePreservesOrder(array $input, array $expected): void
    {
        $mapped = $this->getMapper(reservedParts: 0)->map($input);

        $this->assertTrue(array_is_list($mapped));
        $this->assertSame(self::canonicalParts($expected), self::canonicalParts($mapped));
    }

    public function testCredentialRewriteKeepsMappedPartIdentity(): void
    {
        $first = new Firstname('John');
        $nickname = new Nickname('Doc');
        $last = new Lastname('Smith');
        $mapped = $this->getMapper()->map([$first, $nickname, $last, 'MD', 'PhD']);

        $this->assertSame([$first, $nickname, $last], array_slice($mapped, 0, 3));
        $this->assertSame(
            self::canonicalParts([$first, $nickname, $last, new Suffix('MD', 'MD'), new Suffix('PhD', 'PhD')]),
            self::canonicalParts($mapped),
        );
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function loneLetterBeforeSurnameProvider(): array
    {
        return [
            'after a title'       => ['Dr. John V. Smith Jr.', 'V.', 'Jr'],
            'after two givens'    => ['Mary Ann V. Smith MD', 'V.', 'MD'],
            'I'                   => ['Dr. John I. Smith MD', 'I.', 'MD'],
            'X without a period'  => ['Mary Ann X Smith PhD', 'X', 'PhD'],
            'before a numeral'    => ['John Quincy V Smith III', 'V', 'III'],
            'after the surname'   => ['Dr. John Smith V Jr.', '', 'V Jr'],
        ];
    }

    #[DataProvider('loneLetterBeforeSurnameProvider')]
    public function testLoneLetterBeforeSurnameIsAnInitial(string $input, string $initials, string $suffix): void
    {
        $name = (new Parser())->parse($input);

        $this->assertSame($initials, $name->getInitials());
        $this->assertSame('Smith', $name->getLastname());
        $this->assertSame($suffix, $name->getSuffix());
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function loneLetterBeforeNicknameProvider(): array
    {
        return [
            'double quotes' => ['Robert Smith V "Bob" MD', 'Bob', 'V MD'],
            'parentheses'   => ['Robert Smith V (Bob) MD', 'Bob', 'V MD'],
            'single quotes' => ["Robert Smith V 'Bob' MD", 'Bob', 'V MD'],
            'brackets'      => ['Robert Smith V [Bob] Jr.', 'Bob', 'V Jr'],
            'two words'     => ['Robert Smith V "Big Bob" MD', 'Big Bob', 'V MD'],
        ];
    }

    #[DataProvider('loneLetterBeforeNicknameProvider')]
    public function testNicknameIsNotTheNameAfterALoneLetter(string $input, string $nickname, string $suffix): void
    {
        $name = (new Parser())->parse($input);

        $this->assertSame('Smith', $name->getLastname());
        $this->assertSame($nickname, $name->getNickname());
        $this->assertSame($suffix, $name->getSuffix());
    }

    public function testAmbiguousCredentialDecisionUsesProtectedUppercaseHook(): void
    {
        $mapper = new class (['do' => 'Doctor of Osteopathy'], true, 0) extends SuffixMapper {
            public bool $uppercaseChecked = false;

            protected function isUpperCase(string $part): bool
            {
                $this->uppercaseChecked = true;

                return false;
            }
        };

        $this->assertSame(['DO'], $mapper->map(['DO']));
        $this->assertTrue($mapper->uppercaseChecked);
    }

    public function testCanonicalMixedCaseCredentialDoesNotDependOnUppercaseHook(): void
    {
        $mapper = new class (['lac' => 'LAc'], true, 0) extends SuffixMapper {
            protected function isUpperCase(string $part): bool
            {
                return false;
            }
        };

        $mapped = $mapper->map(['LAc']);
        $this->assertCount(1, $mapped);
        $this->assertInstanceOf(Suffix::class, $mapped[0]);
        $this->assertSame('LAc', $mapped[0]->getValue());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function singleLetterSuffixTailProvider(): array
    {
        return [
            'V' => ['V'],
            'X' => ['X'],
        ];
    }

    #[DataProvider('singleLetterSuffixTailProvider')]
    public function testSingleLetterSuffixTailChecksEachTokenBoundedTimes(string $token): void
    {
        foreach ([1000, 2000] as $count) {
            $mapper = new class (English::SUFFIXES, true, 0, NicknameMapper::DEFAULT_DELIMITERS) extends SuffixMapper {
                public int $suffixChecks = 0;

                protected function isSuffix(AbstractPart|string $part): bool
                {
                    ++$this->suffixChecks;

                    return parent::isSuffix($part);
                }
            };

            $mapped = $mapper->map(array_fill(0, $count, $token));

            $this->assertCount($count, array_filter($mapped, static fn(mixed $part): bool => $part instanceof Suffix));
            $this->assertLessThanOrEqual((3 * $count) + 8, $mapper->suffixChecks, "isSuffix calls for {$count} tokens");
        }
    }

    /**
     * @return array<string, array{array<string, string>}>
     */
    public static function symmetricDelimiterProvider(): array
    {
        return [
            'default parentheses' => [['(' => ')']],
            'custom symmetric delimiter' => [['%%' => '%%']],
        ];
    }

    /**
     * @param  array<string, string>  $delimiters
     */
    #[DataProvider('symmetricDelimiterProvider')]
    public function testInternalApostropheDoesNotOpenSymmetricNicknameSpan(array $delimiters): void
    {
        $mapper = new SuffixMapper((new English())->getSuffixes(), false, 2, $delimiters);

        $mapped = $mapper->map(['John', "D'Angelo", "MD'"]);

        $this->assertSame('John', $mapped[0]);
        $this->assertSame("D'Angelo", $mapped[1]);
        $this->assertInstanceOf(Suffix::class, $mapped[2]);
        $this->assertSame("MD'", $mapped[2]->getValue());
    }

    public function testStandaloneSymmetricDelimiterDoesNotHideLaterNicknameTail(): void
    {
        $mapper = new SuffixMapper(
            (new English())->getSuffixes(),
            false,
            2,
            ["'" => "'"],
        );

        $this->assertSame(
            ['John', "'", "MD'"],
            $mapper->map(['John', "'", "MD'"]),
        );
    }

    public function testBalancedStandaloneDelimiterRunDoesNotOpenNicknameSpan(): void
    {
        $mapper = new SuffixMapper(
            (new English())->getSuffixes(),
            false,
            2,
            ["'" => "'"],
        );

        $mapped = $mapper->map(['John', "''", "MD'"]);

        $this->assertSame('John', $mapped[0]);
        $this->assertSame("''", $mapped[1]);
        $this->assertInstanceOf(Suffix::class, $mapped[2]);
        $this->assertSame("MD'", $mapped[2]->getValue());
    }

    public function testOverlappingSymmetricDelimiterRunsDoNotConsumeNicknameTail(): void
    {
        $mapper = new SuffixMapper(
            (new English())->getSuffixes(),
            false,
            2,
            ['"' => '"'],
        );

        $this->assertSame(
            ['John', '"""', 'MD""'],
            $mapper->map(['John', '"""', 'MD""']),
        );
    }
}
