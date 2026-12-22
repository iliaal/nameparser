<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\LanguageInterface;
use Iliaal\NameParser\Mapper\NicknameMapper;
use Iliaal\NameParser\Mapper\SalutationMapper;
use Iliaal\NameParser\Parser;
use PHPUnit\Framework\TestCase;

class MapperConstructionCacheTest extends TestCase
{
    /**
     * @param  array<int|string, string>  $salutations
     */
    private static function parserFor(array $salutations): Parser
    {
        $english = new English();
        $language = new class ($salutations, $english) implements LanguageInterface {
            /**
             * @param  array<int|string, string>  $salutations
             */
            public function __construct(private array $salutations, private English $english) {}

            public function getSalutations(): array
            {
                return $this->salutations;
            }

            public function getSuffixes(): array
            {
                return $this->english->getSuffixes();
            }

            public function getLastnamePrefixes(): array
            {
                return $this->english->getLastnamePrefixes();
            }
        };

        return new Parser([$language]);
    }

    /**
     * @return list<mixed>
     */
    private static function multiWord(SalutationMapper $mapper): array
    {
        $multiWord = (new \ReflectionProperty(SalutationMapper::class, 'multiWord'))->getValue($mapper);
        assert(is_array($multiWord) && array_is_list($multiWord));

        return $multiWord;
    }

    public function testReorderedSalutationTablesKeepTheirOwnTieOrder(): void
    {
        $a = ['rt hon' => 'Rt Hon.', 'b c' => 'BC', 'd e' => 'DE'];
        $b = ['d e' => 'DE', 'b c' => 'BC', 'rt hon' => 'Rt Hon.'];

        foreach ([$a, $b, $a, $b] as $table) {
            $this->assertSame(
                array_map(static fn(string $k): array => [explode(' ', $k), $table[$k]], array_keys($table)),
                self::multiWord(new SalutationMapper($table)),
            );
        }
    }

    public function testReferencedSalutationValueChangeRebuildsTheIndex(): void
    {
        $value = 'Rt Hon.';
        $table = ['rt hon' => &$value, 'mr' => 'Mr.'];

        $this->assertSame([[['rt', 'hon'], 'Rt Hon.']], self::multiWord(new SalutationMapper($table)));

        $value = 'Right Hon.';
        $this->assertSame([[['rt', 'hon'], 'Right Hon.']], self::multiWord(new SalutationMapper($table)));
        $this->assertSame([[['rt', 'hon'], 'Right Hon.']], self::multiWord(new SalutationMapper(['rt hon' => 'Right Hon.', 'mr' => 'Mr.'])));
    }

    public function testAlternatingSalutationTablesParseAsTheirOwnTables(): void
    {
        $tables = [
            [['mr' => 'Mr.', 'rt hon' => 'Rt Hon.'], 'Rt Hon.'],
            [['mr' => 'Mr.', 'rt hon' => 'Right Hon.'], 'Right Hon.'],
            [['mr' => 'Mr.'], null],
        ];

        foreach ([...$tables, ...$tables] as [$table, $expected]) {
            $name = self::parserFor($table)->parse('Rt Hon John Smith');
            $salutations = $name->toArray()['salutation'];
            if ($expected === null) {
                $this->assertNotSame('Rt Hon.', $salutations);
                $this->assertNotSame('Right Hon.', $salutations);
            } else {
                $this->assertSame($expected, $salutations);
            }
        }
    }

    public function testTablesOverTheCacheLimitStillBuildTheirOwnIndex(): void
    {
        $big = [];
        for ($i = 0; $i < 1025; $i++) {
            $big["big$i word"] = "B$i";
        }
        $small = ['rt hon' => 'Rt Hon.'];

        $this->assertCount(1025, self::multiWord(new SalutationMapper($big)));
        $this->assertSame([[['rt', 'hon'], 'Rt Hon.']], self::multiWord(new SalutationMapper($small)));
        $big['zz top'] = 'ZZ';
        $this->assertCount(1026, self::multiWord(new SalutationMapper($big)));
        $this->assertSame([[['rt', 'hon'], 'Rt Hon.']], self::multiWord(new SalutationMapper($small)));

        $limit = array_slice($big, 0, 1024, true);
        $this->assertCount(1024, self::multiWord(new SalutationMapper($limit)));
        $this->assertSame([[['rt', 'hon'], 'Rt Hon.']], self::multiWord(new SalutationMapper($small)));
    }

    public function testSubclassOpenerRegexIsNotReusedByTheBuiltInMapper(): void
    {
        $regexp = static function (NicknameMapper $m): string {
            $regexp = (new \ReflectionProperty(NicknameMapper::class, 'regexp'))->getValue($m);
            assert(is_string($regexp));

            return $regexp;
        };

        $this->assertSame('/^(«)/u', $regexp(new NicknameMapper(['«' => '»'])));

        $sub = new class extends NicknameMapper {
            public function __construct()
            {
                parent::__construct(['«' => '»']);
            }

            #[\Override]
            protected function buildRegexp(): string
            {
                return '/^x(«)/u';
            }
        };

        $this->assertSame('/^x(«)/u', $regexp($sub));
        $this->assertSame('/^(«)/u', $regexp(new NicknameMapper(['«' => '»'])));
    }

    public function testAlternatingDelimiterTablesCompileTheirOwnOpeners(): void
    {
        $regexp = static function (NicknameMapper $m): string {
            $regexp = (new \ReflectionProperty(NicknameMapper::class, 'regexp'))->getValue($m);
            assert(is_string($regexp));

            return $regexp;
        };
        $tables = [
            [['«' => '»'], '/^(«)/u'],
            [['(' => ')', '[' => ']'], '/^(\(|\[)/u'],
            [['[' => ']', '(' => ')'], '/^(\[|\()/u'],
            [['~' => '~'], '/^(~)/u'],
        ];

        foreach ([...$tables, ...$tables] as [$table, $expected]) {
            $this->assertSame($expected, $regexp(new NicknameMapper($table)));
        }
    }

    public function testSalutationTablesOverTheCacheLimitAreNotRetained(): void
    {
        $cache = new \ReflectionProperty(SalutationMapper::class, 'multiWordCache');
        $big = [];
        for ($i = 0; $i < 1025; $i++) {
            $big["big$i word"] = str_repeat('v', 4096);
        }

        new SalutationMapper(['rt hon' => 'Rt Hon.']);
        $baseline = memory_get_usage();
        new SalutationMapper($big);
        unset($big);

        $this->assertNull($cache->getValue());
        $this->assertLessThan(1024 * 1024, memory_get_usage() - $baseline);
    }

    public function testSalutationTableAtTheCacheLimitIsRetained(): void
    {
        $cache = new \ReflectionProperty(SalutationMapper::class, 'multiWordCache');
        $limit = [];
        for ($i = 0; $i < 1024; $i++) {
            $limit["big$i word"] = "B$i";
        }

        new SalutationMapper($limit);

        $this->assertNotNull($cache->getValue());
        $cached = $cache->getValue();
        assert(is_array($cached));

        $this->assertSame($limit, $cached[0]);
    }

    private static function nicknameCache(): mixed
    {
        return (new \ReflectionProperty(NicknameMapper::class, 'regexpCache'))->getValue();
    }

    private static function nicknameRegexp(NicknameMapper $mapper): string
    {
        $regexp = (new \ReflectionProperty(NicknameMapper::class, 'regexp'))->getValue($mapper);
        assert(is_string($regexp));

        return $regexp;
    }

    private static function resetNicknameCache(): void
    {
        (new \ReflectionProperty(NicknameMapper::class, 'regexpCache'))->setValue(null, null);
    }

    /**
     * @param  array<string, string>  $delimiters
     */
    private static function subclassNicknameMapper(array $delimiters): NicknameMapper
    {
        return new class ($delimiters) extends NicknameMapper {
            /**
             * @param  array<string, string>  $delimiters
             */
            public function __construct(array $delimiters)
            {
                parent::__construct($delimiters);
            }

            #[\Override]
            protected function buildRegexp(): string
            {
                return '/^sub(' . implode('|', array_map(
                    static fn(string $key): string => preg_quote($key, '/'),
                    array_keys($this->delimiters),
                )) . ')/u';
            }
        };
    }

    public function testBuiltInNicknameMapperRetainsTheSanitizedDelimiterTableAndOpener(): void
    {
        self::resetNicknameCache();
        $this->assertNull(self::nicknameCache());

        // The comma entry is dropped by sanitization, so the slot must hold the sanitized table.
        $mapper = new NicknameMapper(['«' => '»', ',' => ',']);

        $this->assertSame([['«' => '»'], '/^(«)/u'], self::nicknameCache());
        $this->assertSame('/^(«)/u', self::nicknameRegexp($mapper));
    }

    public function testSecondBuiltInNicknameMapperWithTheSameDelimitersKeepsTheCache(): void
    {
        self::resetNicknameCache();
        new NicknameMapper(['«' => '»']);
        $first = self::nicknameCache();
        $this->assertSame([['«' => '»'], '/^(«)/u'], $first);

        $second = new NicknameMapper(['«' => '»']);
        $this->assertSame($first, self::nicknameCache());
        $this->assertSame('/^(«)/u', self::nicknameRegexp($second));

        // Reuse: plant a marker pattern for the same table; a hit keeps it, a rebuild would replace it.
        (new \ReflectionProperty(NicknameMapper::class, 'regexpCache'))->setValue(null, [['«' => '»'], '/^marker(«)/u']);
        $third = new NicknameMapper(['«' => '»']);
        $this->assertSame([['«' => '»'], '/^marker(«)/u'], self::nicknameCache());
        $this->assertSame('/^marker(«)/u', self::nicknameRegexp($third));

        // A different sanitized table replaces the single slot.
        new NicknameMapper(['(' => ')', '[' => ']']);
        $this->assertSame([['(' => ')', '[' => ']'], '/^(\\(|\\[)/u'], self::nicknameCache());
    }

    public function testNicknameMapperSubclassNeitherReadsNorFillsTheBuiltInCache(): void
    {
        self::resetNicknameCache();

        // Does not fill an empty slot.
        $sub = self::subclassNicknameMapper(['«' => '»']);
        $this->assertSame('/^sub(«)/u', self::nicknameRegexp($sub));
        $this->assertNull(self::nicknameCache());

        // Does not read a populated slot holding the same table.
        new NicknameMapper(['«' => '»']);
        $this->assertSame([['«' => '»'], '/^(«)/u'], self::nicknameCache());
        $this->assertSame('/^sub(«)/u', self::nicknameRegexp(self::subclassNicknameMapper(['«' => '»'])));
        $this->assertSame([['«' => '»'], '/^(«)/u'], self::nicknameCache());

        // Does not overwrite a populated slot with another table.
        $this->assertSame('/^sub(\\()/u', self::nicknameRegexp(self::subclassNicknameMapper(['(' => ')'])));
        $this->assertSame([['«' => '»'], '/^(«)/u'], self::nicknameCache());

        // The built-in mapper still hits its own slot afterwards.
        $this->assertSame('/^(«)/u', self::nicknameRegexp(new NicknameMapper(['«' => '»'])));
        $this->assertSame([['«' => '»'], '/^(«)/u'], self::nicknameCache());
    }
}
