<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Confidence;
use Iliaal\NameParser\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NicknameLeadingTitleTest extends TestCase
{
    /**
     * @return array<string, array{string, string, string}>
     */
    public static function names(): array
    {
        return [
            'leading' => ['(Dr. Bob) Smith', 'Dr. Bob', ''],
            'quoted' => ['"Dr. Bob" Smith', 'Dr. Bob', ''],
            'after title' => ['Mr. (Dr. Bob) Smith', 'Dr. Bob', 'Mr.'],
            'after connector' => ['Mr. and (Dr. Bob) Smith', 'Dr. Bob', 'Mr.'],
            'name-colliding title' => ['(Lord Bob) Smith', 'Lord Bob', ''],
            'multiword title' => ['(Rt Hon Bob) Smith', 'Rt Hon Bob', ''],
            'article before title' => ['(the Dr. Bob) Smith', 'The Dr. Bob', ''],
        ];
    }

    #[DataProvider('names')]
    public function testMultiTokenNicknameDoesNotBecomeATitle(string $input, string $nickname, string $salutation): void
    {
        $name = (new Parser())->parse($input);

        self::assertSame($nickname, $name->getNickname());
        self::assertSame($salutation, $name->getSalutation());
        self::assertSame('Smith', $name->getLastname());
        self::assertSame('', $name->getFirstname());
        self::assertFalse($name->isJoint());
        self::assertFalse($name->getConfidence()['ambiguous']);
        self::assertFalse(Confidence::assess($input)['ambiguous']);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function multiWordPrefixNicknameNames(): array
    {
        return [
            'Rt before wrapped Hon' => ['Rt (Hon Bob) Smith', 'Rt', 'Hon Bob'],
            'Her before wrapped Honour' => ['Her (Honour Bob) Smith', 'Her', 'Honour Bob'],
            'The before wrapped Honourable' => ['The (Honourable Bob) Smith', 'The', 'Honourable Bob'],
            'Rt before single wrapped Hon' => ['Rt (Hon) Smith', 'Rt', 'Hon'],
        ];
    }

    #[DataProvider('multiWordPrefixNicknameNames')]
    public function testMultiWordTitleDoesNotConsumeFollowingNicknameOpener(
        string $input,
        string $firstname,
        string $nickname,
    ): void {
        $name = (new Parser())->parse($input);

        self::assertSame('', $name->getSalutation());
        self::assertSame($firstname, $name->getFirstname());
        self::assertSame($nickname, $name->getNickname());
        self::assertSame('Smith', $name->getLastname());
    }

    public function testMaxSalutationIndexSkipsTitlesInsideNicknamesAndFindsLaterTitles(): void
    {
        $parser = (new Parser())->setMaxSalutationIndex(5);

        $trailingTitle = $parser->parse('John (Bob Dr.) Smith');
        self::assertSame('', $trailingTitle->getSalutation());
        self::assertSame('John', $trailingTitle->getFirstname());
        self::assertSame('', $trailingTitle->getMiddlename());
        self::assertSame('Bob Dr.', $trailingTitle->getNickname());
        self::assertSame('Smith', $trailingTitle->getLastname());

        $titleAfterNickname = $parser->parse('John (Dr. Bob) Mr. Smith');
        self::assertSame('Mr.', $titleAfterNickname->getSalutation());
        self::assertSame('John', $titleAfterNickname->getFirstname());
        self::assertSame('', $titleAfterNickname->getMiddlename());
        self::assertSame('Dr. Bob', $titleAfterNickname->getNickname());
        self::assertSame('Smith', $titleAfterNickname->getLastname());
    }

    public function testCustomNicknameWrapperProtectsALeadingTitle(): void
    {
        $name = (new Parser())->setNicknameDelimiters(['<<' => '>>'])->parse('<<Dr. Bob>> Smith');

        self::assertSame('Dr. Bob', $name->getNickname());
        self::assertSame('', $name->getSalutation());
        self::assertSame('Smith', $name->getLastname());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function nestedWrappedTitles(): array
    {
        return [
            'parentheses' => ['John (Bob (Dr.) Jones) Smith', 'Bob (Dr.) Jones'],
            'quoted outer span' => ['John "Bob (Dr.) Jones" Smith', 'Bob (Dr.) Jones'],
            'quoted inner title' => ['John (Bob "Dr." Jones) Smith', 'Bob Dr. Jones'],
        ];
    }

    #[DataProvider('nestedWrappedTitles')]
    public function testWrappedTitleInsideLargerNicknameRemainsNickname(string $input, string $nickname): void
    {
        $name = (new Parser())->setMaxSalutationIndex(10)->parse($input);

        self::assertSame('', $name->getSalutation());
        self::assertSame($nickname, $name->getNickname());
        self::assertSame('John', $name->getFirstname());
        self::assertSame('Smith', $name->getLastname());
    }

    public function testAdjacentStandaloneNicknameDoesNotShieldWrappedTitle(): void
    {
        $name = (new Parser())->setMaxSalutationIndex(10)->parse('John (Bob) (Dr.) Smith');

        self::assertSame('Dr.', $name->getSalutation());
        self::assertSame('Bob', $name->getNickname());
        self::assertSame('John', $name->getFirstname());
        self::assertSame('Smith', $name->getLastname());
    }

    public function testRepeatedWrappedTitleKeepsItsOuterNicknameContext(): void
    {
        $name = (new Parser())->setMaxSalutationIndex(10)->parse('(Dr.) John (Bob (Dr.) Jones) Smith');

        self::assertSame('Dr.', $name->getSalutation());
        self::assertSame('Bob (Dr.) Jones', $name->getNickname());
        self::assertSame('John', $name->getFirstname());
        self::assertSame('Smith', $name->getLastname());
    }

    public function testSingleWrappedTitleAndUnclosedOpenerKeepTheirReading(): void
    {
        foreach (['(Dr.) John Smith', '(Dr.); John Smith', '(Dr. John Smith'] as $input) {
            $name = (new Parser())->parse($input);

            self::assertSame('Dr.', $name->getSalutation());
            self::assertSame('', $name->getNickname());
            self::assertSame('John', $name->getFirstname());
            self::assertSame('Smith', $name->getLastname());
        }
    }
}
