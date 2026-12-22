<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Name;
use Iliaal\NameParser\Parser;
use Iliaal\NameParser\Part\AbstractPart;
use Iliaal\NameParser\Part\Firstname;
use Iliaal\NameParser\Part\Ignored;
use Iliaal\NameParser\Part\Initial;
use Iliaal\NameParser\Part\Lastname;
use Iliaal\NameParser\Part\LastnamePrefix;
use Iliaal\NameParser\Part\Middlename;
use Iliaal\NameParser\Part\MiddlenamePrefix;
use Iliaal\NameParser\Part\Nickname;
use Iliaal\NameParser\Part\Salutation;
use Iliaal\NameParser\Part\SalutationConnector;
use Iliaal\NameParser\Part\Suffix;
use PHPUnit\Framework\TestCase;

class NameTest extends TestCase
{
    public function testToString(): void
    {
        $parts = [
            new Salutation('Mr', 'Mr.'),
            new Firstname('James'),
            new Middlename('Morgan'),
            new Nickname('Jim'),
            new Initial('T.'),
            new Lastname('Smith'),
            new Suffix('I', 'I'),
        ];

        $name = new Name($parts);

        $this->assertSame($parts, $name->getParts());
        $this->assertSame('Mr. James (Jim) Morgan T. Smith I', (string) $name);
    }

    public function testGetAllOrdersOnlyPopulatedBuiltInFields(): void
    {
        $name = new Name([
            new Lastname('0'),
            new Nickname('Jay'),
            new Firstname('Jane'),
            new Salutation('Dr', 'Dr.'),
        ]);

        $expected = [
            'salutation' => 'Dr.',
            'firstname' => 'Jane',
            'nickname' => 'Jay',
            'lastname' => '0',
        ];
        $this->assertSame($expected, $name->getAll());
        $expected['nickname'] = '(Jay)';
        $this->assertSame($expected, $name->getAll(true));
        $this->assertSame('Dr. Jane (Jay) 0', (string) $name);
    }

    public function testGetAllPreservesGetterOverridesAndFormatting(): void
    {
        $name = new class extends Name {
            #[\Override]
            public function getFirstname(): string
            {
                return 'Custom';
            }

            #[\Override]
            public function getNickname(bool $wrap = false): string
            {
                return $wrap ? '(Nickname)' : 'Nickname';
            }

            #[\Override]
            public function getLastname(bool $pure = false): string
            {
                return 'Surname';
            }
        };

        $this->assertSame(
            ['firstname' => 'Custom', 'nickname' => 'Nickname', 'lastname' => 'Surname'],
            $name->getAll(),
        );
        $this->assertSame(
            ['firstname' => 'Custom', 'nickname' => '(Nickname)', 'lastname' => 'Surname'],
            $name->getAll(true),
        );
    }

    public function testFullNameKeepsZeroAndInvokesBothGettersInOrder(): void
    {
        $name = new class extends Name {
            public string $given = '';
            public string $last = '';
            /**
             * @var list<string>
             */
            public array $calls = [];

            #[\Override]
            public function getGivenName(): string
            {
                $this->calls[] = 'given';

                return $this->given;
            }

            #[\Override]
            public function getLastname(bool $pure = false): string
            {
                $this->calls[] = 'last';

                return $this->last;
            }
        };

        foreach ([
            ['', '', ''],
            ['0', '', '0'],
            ['', '0', '0'],
            ['0', '0', '0 0'],
            ['Mina J.', 'van Delft', 'Mina J. van Delft'],
        ] as [$given, $last, $expected]) {
            $name->given = $given;
            $name->last = $last;
            $name->calls = [];
            $this->assertSame($expected, $name->getFullName());
            $this->assertSame(['given', 'last'], $name->calls);
        }
    }

    public function testGetNickname(): void
    {
        $name = new Name([
            new Nickname('Jim'),
        ]);

        $this->assertSame('Jim', $name->getNickname());
        $this->assertSame('(Jim)', $name->getNickname(true));
    }

    public function testGettingLastnameAndLastnamePrefixSeparately(): void
    {
        $name = new Name([
            new Firstname('Frank'),
            new LastnamePrefix('van'),
            new Lastname('Delft'),
        ]);

        $this->assertSame('Frank', $name->getFirstname());
        $this->assertSame('van', $name->getLastnamePrefix());
        $this->assertSame('Delft', $name->getLastname(true));
        $this->assertSame('van Delft', $name->getLastname());
    }

    public function testPureLastnameIncludesConsumerSubclass(): void
    {
        $lastname = new class ('Smith') extends Lastname {};
        $name = new Name([$lastname]);

        $this->assertSame('Smith', $name->getLastname(true));
    }

    public function testGetAllRetainsPartNormalizingToStringZero(): void
    {
        $name = new Name([
            new Firstname('John'),
            new Lastname('0'),
        ]);

        $all = $name->getAll();

        $this->assertArrayHasKey('lastname', $all);
        $this->assertSame('0', $all['lastname']);
        $this->assertSame('John 0', (string) $name);
    }

    public function testGetSourceReturnsNullWhenNoSourceRecorded(): void
    {
        $name = new Name([new Firstname('John')]);

        $this->assertNull($name->getSource());
    }

    public function testGetSourceReturnsRecordedSource(): void
    {
        $name = (new Name([new Firstname('John')]))->setSource('john doe');

        $this->assertSame('john doe', $name->getSource());
    }

    public function testUnmatchedSalutationConnectorDoesNotReportJointName(): void
    {
        $name = new Name([
            new SalutationConnector('and', 'and'),
            new Salutation('Mrs', 'Mrs.'),
            new Lastname('Smith'),
        ]);

        $this->assertFalse($name->isJoint());
        $this->assertSame(['Mrs.'], $name->getSalutations());
        $this->assertNull($name->getPartner());
    }

    public function testGetGivenNameShouldReturnGivenNameInGivenOrder(): void
    {
        $parser = new Parser();
        $name = $parser->parse('Schuler, J. Peter M.');
        $this->assertSame('J. Peter M.', $name->getGivenName());
    }

    public function testGetFullNameShouldReturnTheFullNameInGivenOrder(): void
    {
        $parser = new Parser();
        $name = $parser->parse('Schuler, J. Peter M.');
        $this->assertSame('J. Peter M. Schuler', $name->getFullName());
    }

    public function testBuiltInExportReadsLivePartsAndKeepsInclusiveAndStrictLastnames(): void
    {
        $given = new class ('ada') extends Firstname {};
        $name = new Name([
            new LastnamePrefix('van', 'van'),
            'unmapped',
            $given,
            new Initial('L.'),
            new Lastname('Delft'),
        ]);

        $fields = $name->toArray();
        $this->assertSame('Ada L.', $fields['given_name']);
        $this->assertSame('van Delft', $fields['lastname']);
        $this->assertSame('Delft', $name->getLastname(true));
        $given->setValue('ava');
        $this->assertSame('Ava L. van Delft', $name->toArray()['full_name']);
    }

    public function testArrayExportRetainsAllBuiltInFieldsInOrder(): void
    {
        $given = new Firstname('ada');
        $name = new Name([
            new Salutation('mr', 'Mr.'),
            new SalutationConnector('and', 'and'),
            new Salutation('mrs', 'Mrs.'),
            new LastnamePrefix('van', 'van'),
            new Initial('L.'),
            'unmapped',
            new Ignored('another connector'),
            $given,
            new Middlename('Marie'),
            new MiddlenamePrefix('del', 'del'),
            new Middlename('Carmen'),
            new Nickname(''),
            new Nickname('0'),
            new Lastname('Delft'),
            new Suffix('jr', 'Jr.'),
        ]);

        $this->assertSame([
            'salutation' => 'Mr. and Mrs.',
            'firstname' => 'Ada',
            'initials' => 'L.',
            'middlename' => 'Marie del Carmen',
            'lastname_prefix' => 'van',
            'lastname' => 'van Delft',
            'suffix' => 'Jr.',
            'nickname' => '0',
            'given_name' => 'L. Ada Marie del Carmen',
            'full_name' => 'L. Ada Marie del Carmen van Delft',
        ], $name->toArray());
        $given->setValue('ava');
        $this->assertSame('L. Ava Marie del Carmen van Delft', $name->toArray()['full_name']);
        $this->assertSame([
            'salutation' => 'Mr. and Mrs.',
            'firstname' => 'Ava',
            'nickname' => '0',
            'middlename' => 'Marie del Carmen',
            'initials' => 'L.',
            'lastname' => 'van Delft',
            'suffix' => 'Jr.',
        ], $name->getAll());
        $this->assertSame('Mr. and Mrs. Ava (0) Marie del Carmen L. van Delft Jr.', (string) $name);
        $name->setParts([new Lastname('Delft')]);
        $this->assertSame('Delft', $name->toArray()['full_name']);
        $name->setParts([$given]);
        $this->assertSame('Ava', $name->toArray()['full_name']);
        $name->setParts([]);
        $this->assertSame('', $name->toArray()['full_name']);
    }

    public function testArrayExportPreservesCustomPartNormalizationCalls(): void
    {
        $custom = new class ('custom') extends Firstname {
            private int $calls = 0;

            #[\Override]
            public function normalize(): string
            {
                return 'Custom' . ++$this->calls;
            }
        };
        $fields = (new Name([new Lastname('Delft'), $custom]))->toArray();

        $this->assertSame('Custom1', $fields['firstname']);
        $this->assertSame('Custom2', $fields['given_name']);
        $this->assertSame('Custom3 Delft', $fields['full_name']);
        $this->assertSame(
            ['firstname' => 'Custom4', 'lastname' => 'Delft'],
            (new Name([new Lastname('Delft'), $custom]))->getAll(),
        );
    }

    public function testSubclassIsTypeOverrideIsHonoredByGetters(): void
    {
        $name = new class ([new Firstname('John'), new Lastname('Smith')]) extends Name {
            #[\Override]
            protected function isType(AbstractPart $part, string $type, bool $strict = false): bool
            {
                if ($type === 'Lastname') {
                    return false;
                }

                return parent::isType($part, $type, $strict);
            }
        };

        $this->assertSame('John', $name->getFirstname());
        $this->assertSame('', $name->getLastname());
        $this->assertSame('', $name->toArray()['lastname']);
    }
}
