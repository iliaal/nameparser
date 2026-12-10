<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NicknameCredentialInteriorTest extends TestCase
{
    /**
     * @return array<string, array{string, string, string, array<string, string>}>
     */
    public static function nicknameProvider(): array
    {
        return [
            'western' => ['John (Jay MD Bob) Smith Jr.', 'Jay Md Bob', 'Jr', []],
            'symmetric' => ['John "Jay MD Bob" Smith Jr.', 'Jay Md Bob', 'Jr', []],
            'surname segment' => ['Smith (Jay MD Bob) Jr., John', 'Jay Md Bob', 'Jr', []],
            'given segment' => ['Smith, John (Jay, RN Bob) PhD', 'Jay, Rn Bob', 'PhD', []],
            'comma credential prescan' => ['Smith, John (Jay RN Bob) PhD, JD', 'Jay Rn Bob', 'PhD JD', []],
            'nested' => ['John (Jay MD [Bob]) Smith Jr.', 'Jay Md [Bob]', 'Jr', []],
            'custom UTF-8' => ['John «Jay MD Bob» Smith Jr.', 'Jay Md Bob', 'Jr', ['«' => '»']],
            'western punctuation' => ['John (Jay - Bob) Smith Jr.', 'Jay - Bob', 'Jr', []],
            'same comma segment punctuation' => ['Smith, John (Jay - Bob) PhD', 'Jay - Bob', 'PhD', []],
            'following comma anchor protects closer' => ['Smith, John (Jay unknown), MD', 'Jay Unknown', 'MD', []],
            'following comma anchor protects interior' => ['Smith, John (Jay unknown Bob), MD', 'Jay Unknown Bob', 'MD', []],
            'mixed segment prescan' => ['Smith, John (Jay - Bob) PhD, MD', 'Jay - Bob', 'PhD MD', []],
            'custom UTF-8 noise' => ['Smith, John «Jay -», MD', 'Jay -', 'MD', ['«' => '»']],
            'symmetric noise' => ['Smith, John "Jay unknown", MD', 'Jay Unknown', 'MD', []],
            'nested nickname noise' => ['Smith, John (Jay [unknown]), MD', 'Jay [Unknown]', 'MD', []],
            'outside placeholder still removed' => ['Smith, John (Jay), unknown, MD', 'Jay', 'MD', []],
            'credential outside span' => ['John (Jay Bob) Smith MD Jr.', 'Jay Bob', 'MD Jr', []],
            'single-token credential' => ['John (MD) Smith Jr.', '', 'MD Jr', []],
            'stray closer' => ['John Smith MD)', '', 'MD', []],
            'embedded opener is not a nickname' => ['John Jay(foo MD Bob) Smith Jr.', '', 'MD Jr', []],
            'closed then unclosed' => ['John (Jay MD Bob) (Kim RN Pat Smith Jr.', 'Jay Md Bob', 'RN Jr', []],
            'unclosed' => ['John (Jay MD Smith Jr.', '', 'MD Jr', []],
        ];
    }

    /**
     * @param  array<string, string>  $delimiters
     */
    #[DataProvider('nicknameProvider')]
    public function testCredentialCleanupPreservesClosedNicknameText(
        string $input,
        string $nickname,
        string $suffix,
        array $delimiters,
    ): void {
        $name = (new Parser())->setNicknameDelimiters($delimiters)->parse($input);

        $this->assertSame('John', $name->getFirstname());
        $this->assertSame('Smith', $name->getLastname());
        $this->assertSame($nickname, $name->getNickname());
        $this->assertSame($suffix, $name->getSuffix());
    }
}
