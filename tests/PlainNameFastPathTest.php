<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Language\German;
use Iliaal\NameParser\LanguageInterface;
use Iliaal\NameParser\Mapper\FirstnameMapper;
use Iliaal\NameParser\Mapper\NicknameMapper;
use Iliaal\NameParser\Name;
use Iliaal\NameParser\Parser;
use Iliaal\NameParser\Part\AbstractPart;
use Iliaal\NameParser\Part\Firstname;
use Iliaal\NameParser\Part\Initial;
use Iliaal\NameParser\Part\Lastname;
use Iliaal\NameParser\Part\Middlename;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PlainNameFastPathTest extends TestCase
{
    /**
     * @return array<string, array{string, list<array{class-string, string}>}>
     */
    public static function plainNames(): array
    {
        return [
            'first last' => ['John Smith', [[Firstname::class, 'John'], [Lastname::class, 'Smith']]],
            'three-letter surname' => ['John Kim', [[Firstname::class, 'John'], [Lastname::class, 'Kim']]],
            'lowercase' => ['john smith', [[Firstname::class, 'john'], [Lastname::class, 'smith']]],
            'apostrophe and inner capital' => ["O'Neil McDonald", [[Firstname::class, "O'Neil"], [Lastname::class, 'McDonald']]],
            'middle names and initials' => [
                'John Paul Q R. Smith',
                [
                    [Firstname::class, 'John'], [Middlename::class, 'Paul'], [Initial::class, 'Q'],
                    [Initial::class, 'R.'], [Lastname::class, 'Smith'],
                ],
            ],
            'comma' => ['Smith, John', [[Lastname::class, 'Smith'], [Firstname::class, 'John']]],
            'comma without a space' => ['Smith,John', [[Lastname::class, 'Smith'], [Firstname::class, 'John']]],
            'comma with short words' => ['Li, Jo', [[Lastname::class, 'Li'], [Firstname::class, 'Jo']]],
            'comma with middle parts' => [
                'Smith, John Paul Q R.',
                [
                    [Lastname::class, 'Smith'], [Firstname::class, 'John'], [Middlename::class, 'Paul'],
                    [Initial::class, 'Q'], [Initial::class, 'R.'],
                ],
            ],
        ];
    }

    /**
     * @param  list<array{class-string, string}>  $expected
     */
    #[DataProvider('plainNames')]
    public function testPlainNameSkipsTheMappers(string $input, array $expected): void
    {
        $parser = new Parser();
        $name = $parser->parse($input);

        $this->assertSame($expected, array_map(
            static fn(AbstractPart|string $part): array => is_string($part) ? ['', $part] : [$part::class, $part->getValue()],
            $name->getParts(),
        ));
        $this->assertSame(0, self::builtMapperCount($parser));
        $this->assertSame(self::snapshot(self::mapperParser()->parse($input)), self::snapshot($name));
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function mapperNames(): array
    {
        return [
            'credential' => ['John Smith MD', 8],
            'title' => ['Dr. John Smith', 8],
            'multi-word title' => ['Her Honour Jane Smith', 8],
            'particle' => ['John van Gogh', 8],
            'connector' => ['John and Jane Smith', 8],
            'title-case suffix' => ['John Smith Junior', 8],
            'single word' => ['John', 8],
            'two-letter surname' => ['Kim Jong Un', 8],
            'trailing initial' => ['John Paul S.', 8],
            'leading initial' => ['J John Smith', 8],
            'all caps' => ['JOHN SMITH', 8],
            'combined initials' => ['JM Walker', 8],
            'unknown credential' => ['Smith, John FACS', 12],
            'comma credential' => ['Smith, John MD', 12],
            'comma leading initial' => ['Smith, J', 12],
            'comma particle surname' => ['van Gogh, Vincent', 12],
            'two commas' => ['Smith, John, Paul', 12],
            'nickname' => ['John (Bob) Smith', 8],
            'hyphenated particle' => ['Anne Marie-De Smith', 8],
            'non-ASCII' => ["\u{00C9}amon Smith", 8],
        ];
    }

    #[DataProvider('mapperNames')]
    public function testOtherNamesStillRunTheMappers(string $input, int $mappers): void
    {
        $parser = new Parser();
        $name = $parser->parse($input);

        $this->assertSame($mappers, self::builtMapperCount($parser));
        $this->assertSame(self::snapshot(self::mapperParser()->parse($input)), self::snapshot($name));
    }

    /**
     * @return array<string, array{\Closure(Parser): Parser, string, int}>
     */
    public static function configurations(): array
    {
        return [
            'surname first' => [static fn(Parser $parser): Parser => $parser->setSurnameFirst(true), 'Mao Zedong', 12],
            'surname first with comma' => [static fn(Parser $parser): Parser => $parser->setSurnameFirst(true), 'Smith, John Paul', 0],
            'letter delimiters' => [static fn(Parser $parser): Parser => $parser->setNicknameDelimiters(['Jo' => 'n']), 'John Paul Smith', 8],
            'custom mappers' => [static fn(Parser $parser): Parser => $parser->setMappers([new FirstnameMapper()]), 'John Smith', 1],
            'default delimiters' => [
                static fn(Parser $parser): Parser => $parser->setNicknameDelimiters(NicknameMapper::DEFAULT_DELIMITERS),
                'John Smith',
                8,
            ],
        ];
    }

    /**
     * @param  \Closure(Parser): Parser  $configure
     */
    #[DataProvider('configurations')]
    public function testConfigurationMatchesTheMappers(\Closure $configure, string $input, int $mappers): void
    {
        $parser = $configure(new Parser());
        $name = $parser->parse($input);

        $this->assertSame($mappers, self::builtMapperCount($parser));
        $this->assertSame(
            self::snapshot($configure(self::mapperParser())->parse($input)),
            self::snapshot($name),
        );
    }

    public function testConfiguredDictionariesDecideWhatIsPlain(): void
    {
        $german = new Parser([new German()]);

        $this->assertSame('Van', $german->parse('John Van Smith')->getMiddlename());
        $this->assertSame('Frau', $german->parse('Frau Anna Schmidt')->getSalutation());
        $this->assertSame('Smith', (new Parser([new German(), new English()]))->parse('Mister John Smith')->getLastname());
    }

    public function testEnglishDictionaryCacheDoesNotHideCustomTitles(): void
    {
        $this->assertSame('', (new Parser())->parse('Coach John Smith')->getSalutation());

        $coach = new class extends English {
            /**
             * @return array<string, string>
             */
            public function getSalutations(): array
            {
                return ['coach' => 'Coach'] + parent::getSalutations();
            }

            /**
             * @return array<string, string>
             */
            public function getSuffixes(): array
            {
                return ['fellow' => 'Fellow'] + parent::getSuffixes();
            }
        };

        foreach ([[$coach], [new English(), $coach]] as $languages) {
            $parser = new Parser($languages);
            $this->assertSame('Coach', $parser->parse('Coach John Smith')->getSalutation());
            $this->assertSame('Smith', $parser->parse('John Smith')->getLastname());
            $this->assertSame('Fellow', $parser->parse('John Smith Fellow')->getSuffix());
        }

        // A single exact English language can also have a nonzero array key.
        $this->assertSame('', (new Parser([7 => new English()]))->parse('Coach John Smith')->getSalutation());
        $this->assertSame('Her Honour', (new Parser())->parse('Her Honour Jane Smith')->getSalutation());
    }

    public function testBuiltinPlainNameIndexesMatchBothLanguageOrders(): void
    {
        foreach ([
            [7 => new German()],
            [3 => new English(), 8 => new German()],
            [4 => new German(), 9 => new English()],
            [new English()],
            [new German(), new German()],
            [new English(), new German(), new English()],
        ] as $languages) {
            foreach (['John Smith', 'Smith, John Paul', 'Frau Anna Schmidt', 'Fr John Smith',
                'John von Schmidt', 'John and Jane Smith', 'Herr und Frau Schmidt', 'John Smith Junior',
                'John Smith MD', 'John Van Smith', 'Anne “Annie” Smith'] as $input) {
                $expected = (new class ($languages) extends Parser {})->parse($input);
                // A fresh parser after warming the cache must keep the same reading.
                for ($attempt = 0; $attempt < 2; ++$attempt) {
                    $actual = (new Parser($languages))->parse($input);
                    $this->assertSame(self::snapshot($expected), self::snapshot($actual), $input);
                }
            }
        }
    }

    public function testBuiltinPairPlainNameIndexesArePopulatedAndReusedPerOrder(): void
    {
        $cache = new \ReflectionProperty(Parser::class, 'builtinPairDictionaryWords');
        $instance = new \ReflectionProperty(Parser::class, 'dictionaryWords');
        $previous = $cache->getValue();
        $cache->setValue(null, []);

        try {
            foreach ([
                [3 => new English(), 8 => new German()],
                [4 => new German(), 9 => new English()],
            ] as $languages) {
                $key = $languages[array_key_first($languages)]::class;
                $first = new Parser($languages);
                $this->assertSame('Schmidt', $first->parse('Anna Schmidt')->getLastname());
                $indexes = $cache->getValue();
                $this->assertIsArray($indexes);
                $this->assertArrayHasKey($key, $indexes);
                $words = $indexes[$key];
                $this->assertIsArray($words);
                $this->assertTrue($words['herr']);
                $this->assertTrue($words['md']);
                $this->assertSame($words, $instance->getValue($first));
                $this->assertArrayNotHasKey('__plain_index_probe', $words);

                // A hit must keep a planted marker: an equivalent rebuild would discard it.
                $words['__plain_index_probe'] = true;
                $indexes[$key] = $words;
                $cache->setValue(null, $indexes);
                $second = new Parser($languages);
                $this->assertSame('Schmidt', $second->parse('Anna Schmidt')->getLastname());
                $this->assertSame($indexes[$key], $instance->getValue($second));
                $this->assertSame($indexes, $cache->getValue());
            }
        } finally {
            $cache->setValue(null, $previous);
        }
    }

    public function testSingleBuiltinPlainNameIndexesArePopulatedAndReused(): void
    {
        $instance = new \ReflectionProperty(Parser::class, 'dictionaryWords');
        foreach ([
            ['englishDictionaryWords', new English(), 'md'],
            ['germanDictionaryWords', new German(), 'herr'],
        ] as [$property, $language, $word]) {
            $cache = new \ReflectionProperty(Parser::class, $property);
            $previous = $cache->getValue();
            $cache->setValue(null, null);

            try {
                $first = new Parser([7 => $language]);
                $this->assertSame('Schmidt', $first->parse('Anna Schmidt')->getLastname());
                $words = $cache->getValue();
                $this->assertIsArray($words);
                $this->assertTrue($words[$word]);
                $this->assertSame($words, $instance->getValue($first));

                $words['__plain_index_probe'] = true;
                $cache->setValue(null, $words);
                $second = new Parser([$language]);
                $this->assertSame('Schmidt', $second->parse('Anna Schmidt')->getLastname());
                $this->assertSame($words, $instance->getValue($second));
                $this->assertSame($words, $cache->getValue());
            } finally {
                $cache->setValue(null, $previous);
            }
        }
    }

    public function testCustomDictionariesDoNotShareThePlainNameIndex(): void
    {
        $german = new class extends German {
            public bool $coach = false;

            /**
             * @return array<string, string>
             */
            #[\Override]
            public function getSalutations(): array
            {
                return $this->coach ? ['coach' => 'Coach'] + parent::getSalutations() : parent::getSalutations();
            }
        };
        $english = new class extends English {
            public bool $coach = false;

            /**
             * @return array<string, string>
             */
            #[\Override]
            public function getSalutations(): array
            {
                return $this->coach ? ['coach' => 'Coach'] + parent::getSalutations() : parent::getSalutations();
            }
        };

        foreach ([[$german, new English()], [$english, new German()]] as [$plain, $other]) {
            $custom = clone $plain;
            $custom->coach = true;
            foreach ([
                [[$plain], [$custom]],
                [[$other, $plain], [$other, $custom]],
                [[$plain, $other], [$custom, $other]],
            ] as [$before, $after]) {
                $this->assertSame('', (new Parser($before))->parse('Coach John Smith')->getSalutation());
                $this->assertSame('Coach', (new Parser($after))->parse('Coach John Smith')->getSalutation());
                $this->assertSame('', (new Parser($before))->parse('Coach John Smith')->getSalutation());
            }
        }
    }

    public function testConfigSetterRefreshesDictionaryWords(): void
    {
        $language = new class implements LanguageInterface {
            /**
             * @var array<string, string>
             */
            public array $salutations = [];

            public function getSuffixes(): array
            {
                return [];
            }

            public function getSalutations(): array
            {
                return $this->salutations;
            }

            public function getLastnamePrefixes(): array
            {
                return [];
            }
        };
        $parser = new Parser([$language]);
        $this->assertSame('', $parser->parse('Coach John Smith')->getSalutation());

        $language->salutations = ['coach' => 'Coach'];
        $parser->setMaxSalutationIndex(0);

        $this->assertSame('Coach', $parser->parse('Coach John Smith')->getSalutation());
    }

    public function testSubclassHooksStillRun(): void
    {
        $parser = new class extends Parser {
            public int $splits = 0;

            protected function parseSplitName(string $surname, string $given): Name
            {
                $this->splits++;

                return parent::parseSplitName($surname, $given);
            }
        };

        $this->assertSame('John', $parser->parse('Smith, John')->getFirstname());
        $this->assertSame(1, $parser->splits);
    }

    /**
     * A subclass always takes the mapper path.
     */
    private static function mapperParser(): Parser
    {
        return new class extends Parser {};
    }

    /**
     * Mappers are built on first use, so the count stays 0 until a pipeline runs.
     */
    private static function builtMapperCount(Parser $parser): int
    {
        $count = 0;

        foreach (['mappers', 'firstSegmentParser', 'surnameSegmentParser', 'secondSegmentParser'] as $property) {
            $value = (new \ReflectionProperty(Parser::class, $property))->getValue($parser);
            $mappers = $value instanceof Parser ? $value->getMappers() : $value;
            $count += is_array($mappers) ? count($mappers) : 0;
        }

        return $count;
    }

    /**
     * @return array<string, mixed>
     */
    private static function snapshot(Name $name): array
    {
        return [
            'parts' => array_map(
                static fn(AbstractPart|string $part): array => is_string($part)
                    ? ['', $part, $part]
                    : [$part::class, $part->getValue(), $part->normalize()],
                $name->getParts(),
            ),
            'source' => $name->getSource(),
            'fields' => $name->toArray(),
            'confidence' => $name->getConfidence(),
        ];
    }
}
