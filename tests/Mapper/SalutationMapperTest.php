<?php

namespace Tests\Iliaal\NameParser\Mapper;

use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Mapper\SalutationMapper;
use Iliaal\NameParser\Part\Firstname;
use Iliaal\NameParser\Part\Ignored;
use Iliaal\NameParser\Part\Salutation;
use Iliaal\NameParser\Part\SalutationConnector;

class SalutationMapperTest extends AbstractMapperTestCase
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
                    'Pan',
                ],
                'expectation' => [
                    new Salutation('Mr.', 'Mr.'),
                    'Pan',
                ],
            ],
            [
                'input' => [
                    'Mr',
                ],
                'expectation' => [
                    new Salutation('Mr', 'Mr.'),
                ],
            ],
            [
                'input' => [
                    'Mr',
                    'Peter',
                    'Pan',
                ],
                'expectation' => [
                    new Salutation('Mr', 'Mr.'),
                    'Peter',
                    'Pan',
                ],
            ],
            [
                'input' => [
                    'Mr',
                    new Firstname('James'),
                    'Miss',
                ],
                'expectation' => [
                    new Salutation('Mr', 'Mr.'),
                    new Firstname('James'),
                    'Miss',
                ],
            ],
        ];
    }

    protected function getMapper(): SalutationMapper
    {
        $english = new English();

        return new SalutationMapper($english->getSalutations());
    }

    public function testOverlappingCustomSalutationsMatchLongestFirst(): void
    {
        $mapper = new SalutationMapper([
            'chief' => 'Chief',
            'chief medical' => 'Chief Medical',
            'chief medical officer' => 'Chief Medical Officer',
        ]);

        $this->assertSame(
            self::canonicalParts([
                new Salutation('Chief Medical Officer', 'Chief Medical Officer'),
                'Jane',
                'Doe',
            ]),
            self::canonicalParts($mapper->map(['Chief', 'Medical', 'Officer', 'Jane', 'Doe'])),
        );
        $this->assertSame(
            self::canonicalParts([
                new Salutation('Chief Medical', 'Chief Medical'),
                'Jane',
                'Doe',
            ]),
            self::canonicalParts($mapper->map(['Chief', 'Medical', 'Jane', 'Doe'])),
        );
        $this->assertSame(
            self::canonicalParts([new Salutation('Chief', 'Chief'), 'Jane', 'Doe']),
            self::canonicalParts($mapper->map(['Chief', 'Jane', 'Doe'])),
        );
    }

    public function testSharedMultiwordIndexRecognizesStartsAndCompleteRemainderSpans(): void
    {
        $table = [
            'mr' => 'Mr.',
            'mrs' => 'Mrs.',
            'chief medical' => 'Chief Medical',
            'chief medical officer' => 'Chief Medical Officer',
        ];
        $other = ['mr' => 'Mr.', 'chief surgeon' => 'Chief Surgeon'];

        // Repeat after a different dictionary to exercise the cache hit and rebuild.
        foreach ([$table, $table, $other, $table] as $dictionary) {
            $mapper = new SalutationMapper($dictionary);
            $this->assertTrue($mapper->mayStartLeadingSalutation('CHIEF'));
            $this->assertFalse($mapper->mayStartLeadingSalutation('Officer'));
            $this->assertTrue($mapper->mayStartLeadingSalutation('Mr.'));
            $this->assertTrue($mapper->mayStartLeadingSalutation('The'));
            $this->assertFalse($mapper->mayStartLeadingSalutation('Jane'));

            if ($dictionary === $other) {
                $this->assertSame(
                    self::canonicalParts(['Chief', 'Medical', 'Jane']),
                    self::canonicalParts($mapper->map(['Chief', 'Medical', 'Jane'])),
                );

                continue;
            }

            foreach (['Chief Medical', 'Chief Medical Officer'] as $title) {
                $tokens = explode(' ', $title);
                $this->assertSame(
                    self::canonicalParts([new Salutation('Mr', 'Mr.'), new Ignored('and'), new Ignored('Mrs'), ...$tokens]),
                    self::canonicalParts($mapper->map(['Mr', 'and', 'Mrs', ...$tokens])),
                );
                $this->assertSame(
                    self::canonicalParts([
                        new Salutation('MR', 'Mr.'),
                        new SalutationConnector('AND', 'and'),
                        new Salutation('MRS', 'Mrs.'),
                        new Salutation(strtoupper($title), $title),
                        'JANE',
                        'DOE',
                    ]),
                    self::canonicalParts($mapper->map(['MR', 'AND', 'MRS', ...array_map(strtoupper(...), $tokens), 'JANE', 'DOE'])),
                );
            }
        }
    }
}
