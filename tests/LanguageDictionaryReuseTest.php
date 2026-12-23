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
     * @return array<string, array{English|German, list<string>}>
     */
    public static function retainedNamesProvider(): array
    {
        return [
            'English' => [new English(), ['Jane Ellen Smith', 'Dr. Joan Walker MD', 'Hahn, Victoria', 'Lord Ashcroft']],
            'German' => [new German(), ['Herr Hans Müller', 'Frau Maria Schmidt', 'Schulz, Anna', 'Johann Wolfgang von Goethe']],
        ];
    }

    /**
     * @param list<string> $contacts
     */
    #[DataProvider('retainedNamesProvider')]
    public function testRetainedNamesDoNotNeedCopiesOfBuiltInDictionaries(English|German $language, array $contacts): void
    {
        $reused = new Parser([$language]);
        foreach ($contacts as $contact) {
            $reused->parse($contact);
            (new Parser([$language]))->parse($contact);
        }

        $measure = static function (bool $fresh) use ($contacts, $reused, $language): int {
            $names = [];
            $start = memory_get_usage();
            for ($i = 0; $i < 256; $i++) {
                $parser = $fresh ? new Parser([$language]) : $reused;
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
