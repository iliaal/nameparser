<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Language\German;
use Iliaal\NameParser\LanguageInterface;
use Iliaal\NameParser\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LanguageDictionaryReuseTest extends TestCase
{
    public function testBuiltinDictionariesRemainIndependentWhenReturnedArraysAreEdited(): void
    {
        foreach ([new English(), new German()] as $language) {
            // Nonzero array keys are valid constructor input.
            $first = new Parser([7 => $language]);
            $second = new Parser([$language]);

            $this->assertSame($language->getSuffixes(), $first->getSuffixes());
            $this->assertSame($language->getSalutations(), $first->getSalutations());
            $this->assertSame($language->getLastnamePrefixes(), $first->getLastnamePrefixes());

            $suffixes = $first->getSuffixes();
            $salutations = $first->getSalutations();
            $prefixes = $first->getLastnamePrefixes();
            $suffixes['custom'] = 'Custom';
            $salutations['custom'] = 'Custom';
            $prefixes['custom'] = 'Custom';
            $this->assertSame('Custom', $suffixes['custom']);
            $this->assertSame('Custom', $salutations['custom']);
            $this->assertSame('Custom', $prefixes['custom']);

            $this->assertArrayNotHasKey('custom', $first->getSuffixes());
            $this->assertArrayNotHasKey('custom', $second->getSuffixes());
            $this->assertArrayNotHasKey('custom', $first->getSalutations());
            $this->assertArrayNotHasKey('custom', $second->getSalutations());
            $this->assertArrayNotHasKey('custom', $first->getLastnamePrefixes());
            $this->assertArrayNotHasKey('custom', $second->getLastnamePrefixes());
        }
    }

    public function testCustomAndMergedLanguageDictionariesKeepTheirContentsAndPrecedence(): void
    {
        $custom = new class extends English {
            /**
             * @return array<string, string>
             */
            #[\Override]
            public function getSuffixes(): array
            {
                return ['md' => 'Doctor', 'custom' => 'Custom'] + parent::getSuffixes();
            }
        };
        $this->assertSame('Doctor', (new Parser([$custom]))->getSuffixes()['md']);
        $this->assertSame('Custom', (new Parser([$custom]))->getSuffixes()['custom']);
        $mixed = (new Parser([new English(), $custom]))->getSuffixes();
        $this->assertSame('MD', $mixed['md']);
        $this->assertSame('Custom', $mixed['custom']);
        $this->assertSame('Doctor', (new Parser([$custom, new English()]))->getSuffixes()['md']);
        $this->assertSame('Frau', (new Parser([new German(), new English()]))->getSalutations()['fr']);
        $this->assertSame('Fr.', (new Parser([new English(), new German()]))->getSalutations()['fr']);
    }

    public function testBuiltinPairsKeepSeparateImmutableMerges(): void
    {
        $english = new English();
        $german = new German();

        foreach ([[$english, $german], [$german, $english]] as [$first, $second]) {
            // Nonconsecutive constructor keys must not change the language order.
            $parser = new Parser([3 => $first, 8 => $second]);
            $other = new Parser([$first, $second]);

            $this->assertSame($first->getSuffixes() + $second->getSuffixes(), $parser->getSuffixes());
            $this->assertSame($first->getSalutations() + $second->getSalutations(), $parser->getSalutations());
            $this->assertSame($first->getLastnamePrefixes() + $second->getLastnamePrefixes(), $parser->getLastnamePrefixes());

            $changedSuffixes = $parser->getSuffixes();
            $changedSalutations = $parser->getSalutations();
            $changedPrefixes = $parser->getLastnamePrefixes();
            $changedSuffixes['custom'] = 'Custom';
            $changedSalutations['fr'] = 'Custom';
            $changedPrefixes['custom'] = 'Custom';
            $this->assertSame('Custom', $changedSuffixes['custom']);
            $this->assertSame('Custom', $changedSalutations['fr']);
            $this->assertSame('Custom', $changedPrefixes['custom']);
            $this->assertArrayNotHasKey('custom', $other->getSuffixes());
            $this->assertSame($first->getSalutations()['fr'], $other->getSalutations()['fr']);
            $this->assertArrayNotHasKey('custom', $other->getLastnamePrefixes());
            $this->assertSame($first->getSalutations()['fr'], $parser->getSalutations()['fr']);
        }

        $custom = new class extends German {
            public string $title = 'Custom';

            /**
             * @return array<string, string>
             */
            #[\Override]
            public function getSalutations(): array
            {
                return ['fr' => $this->title, 'custom' => $this->title] + parent::getSalutations();
            }
        };

        $this->assertSame('Custom', (new Parser([$custom, $english]))->getSalutations()['fr']);
        $differentGerman = clone $custom;
        $differentGerman->title = 'Different German';
        $this->assertSame('Different German', (new Parser([$differentGerman, $english]))->getSalutations()['fr']);
        $this->assertArrayHasKey('custom', (new Parser([$english, $custom]))->getSalutations());
        $this->assertArrayHasKey('custom', (new Parser([$english, $german, $custom]))->getSalutations());
        $this->assertArrayNotHasKey('custom', (new Parser([$german, $english]))->getSalutations());

        $customEnglish = new class extends English {
            public string $title = 'Custom English';

            /**
             * @return array<string, string>
             */
            #[\Override]
            public function getSalutations(): array
            {
                return ['fr' => $this->title, 'custom-english' => $this->title] + parent::getSalutations();
            }
        };

        $this->assertSame('Custom English', (new Parser([$customEnglish, $german]))->getSalutations()['fr']);
        $differentEnglish = clone $customEnglish;
        $differentEnglish->title = 'Different English';
        $this->assertSame('Different English', (new Parser([$differentEnglish, $german]))->getSalutations()['fr']);
        $this->assertArrayHasKey('custom-english', (new Parser([$german, $customEnglish]))->getSalutations());
        $this->assertSame($english->getSalutations(), (new Parser([$english, $english]))->getSalutations());
        $this->assertSame($german->getSalutations(), (new Parser([$german, $german]))->getSalutations());
    }

    public function testCustomDictionaryUnionRetainsNumericAppendSemantics(): void
    {
        $custom = new class implements LanguageInterface {
            public function getSuffixes(): array
            {
                $suffixes = [4 => 'Fourth', 99 => 'Removed'];
                unset($suffixes[99]);

                return $suffixes;
            }

            public function getSalutations(): array
            {
                return [];
            }

            public function getLastnamePrefixes(): array
            {
                return [];
            }
        };
        $suffixes = (new Parser([$custom]))->getSuffixes();
        $suffixes[] = 'Fifth';
        $this->assertSame([4 => 'Fourth', 5 => 'Fifth'], $suffixes);
    }

    /**
     * @return array<string, array{list<English|German>, list<string>}>
     */
    public static function retainedNamesProvider(): array
    {
        return [
            'English' => [[new English()], ['Jane Ellen Smith', 'Dr. Joan Walker MD', 'Hahn, Victoria', 'Lord Ashcroft']],
            'German' => [[new German()], ['Herr Hans Müller', 'Frau Maria Schmidt', 'Schulz, Anna', 'Johann Wolfgang von Goethe']],
            'English then German' => [[new English(), new German()], ['Jane Ellen Smith', 'Herr Hans Müller', 'Dr. Joan Walker MD', 'Fr. Charlotte Stein']],
            'German then English' => [[new German(), new English()], ['Jane Ellen Smith', 'Herr Hans Müller', 'Dr. Joan Walker MD', 'Fr. Charlotte Stein']],
        ];
    }

    /**
     * @param list<English|German> $languages
     * @param list<string> $contacts
     */
    #[DataProvider('retainedNamesProvider')]
    public function testRetainedNamesDoNotNeedCopiesOfBuiltInDictionaries(array $languages, array $contacts): void
    {
        $reused = new Parser($languages);
        foreach ($contacts as $contact) {
            $reused->parse($contact);
            (new Parser($languages))->parse($contact);
        }

        $measure = static function (bool $fresh) use ($contacts, $reused, $languages): int {
            $names = [];
            $start = memory_get_usage();
            for ($i = 0; $i < 256; $i++) {
                $parser = $fresh ? new Parser($languages) : $reused;
                $names[] = $parser->parse($contacts[$i % count($contacts)]);
            }
            // Measure while all Name objects are alive, but not the final parser.
            unset($parser);
            $bytes = memory_get_usage() - $start;
            // The retained objects keep their parse-time confidence configuration.
            self::assertCount(256, $names);
            self::assertSame($reused->parse($contacts[3])->getConfidence(), $names[255]->getConfidence());

            return $bytes;
        };

        $reusedBytes = $measure(false);
        $freshBytes = $measure(true);
        // Relative retained PHP heap, not elapsed time or allocated arena size.
        // A generous factor leaves allocator/version variation but catches full tables per name.
        $this->assertLessThan(1.8 * $reusedBytes, $freshBytes);
    }
}
