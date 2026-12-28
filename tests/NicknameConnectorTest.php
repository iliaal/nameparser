<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Language\German;
use Iliaal\NameParser\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NicknameConnectorTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function names(): array
    {
        return [
            'interior connector' => ['John (Rock and Roll) Smith', 'Rock And Roll'],
            'connector and title' => ['John (Bob and Dr. Rob) Smith', 'Bob And Dr. Rob'],
            'connector only' => ['John (and) Smith', 'And'],
            'ampersand' => ['John (Rock & Roll) Smith', 'Rock & Roll'],
            'quoted' => ['John "Rock and Roll" Smith', 'Rock And Roll'],
            'nested' => ['John (Rock [and Roll]) Smith', 'Rock [And Roll]'],
            'nickname between connector and title' => ['John and (Rock and Roll) Dr. Smith', 'Rock And Roll'],
            'comma' => ['Smith, John (Rock and Roll)', 'Rock And Roll'],
        ];
    }

    #[DataProvider('names')]
    public function testNicknameKeepsConnectorsAndTitles(string $input, string $nickname): void
    {
        $name = (new Parser())->parse($input);

        self::assertSame($nickname, $name->getNickname());
        self::assertSame('John', $name->getFirstname());
        self::assertSame('Smith', $name->getLastname());
        self::assertSame('', $name->getSalutation());
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function afterSalutationNames(): array
    {
        return [
            'connector and title inside nickname after salutation' => ['Mr. (and Dr. Bob) Smith', 'Mr.', '', 'And Dr. Bob'],
            'connector and second title inside nickname' => ['Mr. (and Mrs. Bob) Smith', 'Mr.', '', 'And Mrs. Bob'],
            'ampersand and title inside nickname' => ['Mr. (& Dr. Bob) Smith', 'Mr.', '', '& Dr. Bob'],
            'single wrapped connector between titles' => ['Mr. (and) Mrs. Smith', 'Mr.', 'Mrs.', 'And'],
        ];
    }

    #[DataProvider('afterSalutationNames')]
    public function testLeadingSalutationDoesNotConsumeNicknameConnectors(
        string $input,
        string $salutation,
        string $firstname,
        string $nickname,
    ): void {
        $name = (new Parser())->parse($input);

        self::assertSame($salutation, $name->getSalutation());
        self::assertSame($firstname, $name->getFirstname());
        self::assertSame($nickname, $name->getNickname());
        self::assertSame('Smith', $name->getLastname());
    }

    public function testUnattributedMultiWordTitleDoesNotConsumeNicknameOpener(): void
    {
        $name = (new Parser())->parse('John and Rt (Hon Bob) Smith');

        self::assertSame('John', $name->getFirstname());
        self::assertSame('Rt', $name->getMiddlename());
        self::assertSame('Hon Bob', $name->getNickname());
        self::assertSame('Smith', $name->getLastname());
    }

    public function testCustomDelimitersAndLanguageKeepNicknameConnectors(): void
    {
        $name = (new Parser([new German()]))
            ->setNicknameDelimiters(['<<' => '>>'])
            ->parse('Hans <<Rock und Roll>> Schmidt');

        self::assertSame('Rock Und Roll', $name->getNickname());
        self::assertSame('Schmidt', $name->getLastname());

        $german = new Parser([new German()]);
        $afterSalutation = $german->parse('Herr (und Frau Bob) Schmidt');
        self::assertSame('Herr', $afterSalutation->getSalutation());
        self::assertSame('', $afterSalutation->getFirstname());
        self::assertSame('Und Frau Bob', $afterSalutation->getNickname());
        self::assertSame('Schmidt', $afterSalutation->getLastname());

        $betweenTitles = $german->parse('Herr (und) Frau Schmidt');
        self::assertSame('Herr', $betweenTitles->getSalutation());
        self::assertSame('Frau', $betweenTitles->getFirstname());
        self::assertSame('Und', $betweenTitles->getNickname());
        self::assertSame('Schmidt', $betweenTitles->getLastname());
    }

    public function testUnclosedNicknameDoesNotShieldAConnector(): void
    {
        $name = (new Parser())->parse('John (Rock and Roll Smith');

        self::assertSame('', $name->getNickname());
        self::assertSame('Rock Roll', $name->getMiddlename());
        self::assertSame('Smith', $name->getLastname());
    }
}
