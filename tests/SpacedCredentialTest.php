<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Confidence;
use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Mapper\FirstnameMapper;
use Iliaal\NameParser\Mapper\LastnameMapper;
use Iliaal\NameParser\Mapper\SuffixMapper;
use Iliaal\NameParser\Parser;
use Iliaal\NameParser\Text;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SpacedCredentialTest extends TestCase
{
    /**
     * @return array<string, array{string, string, array<string, string>}>
     */
    public static function spacedCredentials(): array
    {
        $john = ['firstname' => 'John', 'lastname' => 'Smith'];
        $phd = $john + ['suffix' => 'PhD'];

        return [
            'after a comma' => ['John Smith, Ph. D.', 'John Smith, Ph.D.', $phd],
            'without a comma' => ['John Smith Ph. D.', 'John Smith Ph.D.', $phd],
            'surname first' => ['Smith, John Ph. D.', 'Smith, John Ph.D.', $phd],
            'no space after the comma' => ['John Smith,Ph. D.,MD', 'John Smith,Ph.D.,MD', $john + ['suffix' => 'PhD MD']],
            'before a semicolon' => ['John Smith, Ph. D.; MD', 'John Smith, Ph.D.; MD', $john + ['suffix' => 'PhD MD']],
            'before a colon' => ['John Smith Ph. D.: MD', 'John Smith Ph.D.: MD', $john + ['suffix' => 'PhD MD']],
            'only one period' => ['John Smith, Ph. D', 'John Smith, Ph.D', $phd],
            'no periods' => ['John Smith Ph D', 'John Smith PhD', $phd],
            'uppercase' => ['JOHN SMITH PH D', 'JOHN SMITH PHD', $phd],
            'lowercase' => ['john smith, ph. d.', 'john smith, ph.d.', $phd],
            'surname only' => ['Smith, Ph. D.', 'Smith, Ph.D.', ['lastname' => 'Smith', 'suffix' => 'PhD']],
            'surname only, no space' => ['Smith,Ph. D.', 'Smith,Ph.D.', ['lastname' => 'Smith', 'suffix' => 'PhD']],
            'Psy. D.' => ['John Smith, Psy. D.', 'John Smith, Psy.D.', $john + ['suffix' => 'PsyD']],
            'Pharm. D.' => ['John Smith Pharm. D.', 'John Smith Pharm.D.', $john + ['suffix' => 'PharmD']],
            'R. Ph.' => ['John Smith, R. Ph.', 'John Smith, R.Ph.', $john + ['suffix' => 'RPh']],
            'R Ph' => ['John Smith, R Ph', 'John Smith, RPh', $john + ['suffix' => 'RPh']],
            'L. Ac.' => ['John Smith L. Ac.', 'John Smith L.Ac.', $john + ['suffix' => 'LAc']],
            'uppercase L. Ac.' => ['JOHN SMITH, L. AC.', 'JOHN SMITH, L.AC.', $john + ['suffix' => 'LAc']],
            'initial before Ph. D.' => ['Smith, John R. Ph. D.', 'Smith, John R. Ph.D.', $john + ['initials' => 'R.', 'suffix' => 'PhD']],
            'two without a space between' => ['John Smith, R. Ph.,Ph. D.', 'John Smith, R.Ph.,Ph.D.', $john + ['suffix' => 'RPh PhD']],
            'before other credentials' => ['John Smith Ph. D. R. Ph. MD-MBA', 'John Smith Ph.D. R.Ph. MD-MBA', $john + ['suffix' => 'PhD RPh MD-MBA']],
            'before a credential and a comma' => ['John Smith Ph. D. MD,RN', 'John Smith Ph.D. MD,RN', $john + ['suffix' => 'PhD MD RN']],
            'before an ambiguous credential' => ['John Smith Ph. D. MA', 'John Smith Ph.D. MA', $john + ['suffix' => 'PhD MA']],
            'before the comma' => ['Smith PH D, John', 'Smith PHD, John', $phd],
            'two credentials' => ['John Smith, R. Ph., Ph. D.', 'John Smith, R.Ph., Ph.D.', $john + ['suffix' => 'RPh PhD']],
        ];
    }

    /**
     * @param  array<string, string>  $expected
     */
    #[DataProvider('spacedCredentials')]
    public function testReadsLikeTheUnspacedForm(string $input, string $unspaced, array $expected): void
    {
        $name = (new Parser())->parse($input);

        $this->assertEquals($expected, $name->getAll());
        $this->assertSame($unspaced, $name->getSource());
        $this->assertSame((new Parser())->parse($unspaced)->getAll(), $name->getAll());
        $this->assertSame(Confidence::assess($unspaced), Confidence::assess($input));
        $this->assertSame($name->getConfidence(), Confidence::assess($input));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function otherSpacedText(): array
    {
        return [
            'possible initials' => ['John Smith, M. D.'],
            'at the start' => ['Ph. D. Nguyen'],
            'name-like word without its period' => ['John Smith Psy D'],
            'LAc without its period' => ['John Smith L Ac'],
            'lowercase LAc could be a name' => ['Smith, john l. ac.'],
            'two periods' => ['John Smith Ph.. D.'],
            'in a nickname' => ['John "Ph. D." Smith'],
            'comma between the words' => ['Smith, Ph., D.'],
            'other second word' => ['Smith, Ph. E.'],
            'before a surname, with periods' => ['John Ph. D. Smith'],
        ];
    }

    #[DataProvider('otherSpacedText')]
    public function testOtherTextIsNotJoined(string $input): void
    {
        $this->assertSame($input, (new Parser())->parse($input)->getSource());
    }

    /**
     * @return array<string, array{string, string, string, string, array<string, string>}>
     */
    public static function nicknameCredentialPairs(): array
    {
        return [
            'protected comma' => ['John (Bob Ph. D., MD) Smith', 'John (Bob Ph. D., MD) Smith', 'Bob Ph. D., Md', '', []],
            'credential span then nickname' => ['John (MD Ph. D., RN) (Pat Ph. D., RN) Smith', 'John (MD Ph.D., RN) (Pat Ph. D., RN) Smith', 'Md Ph.D., Rn Pat Ph. D., Rn', '', []],
            'nickname then credential span' => ['John (Pat Ph. D., RN) (MD Ph. D., RN) Smith', 'John (Pat Ph. D., RN) (MD Ph.D., RN) Smith', 'Pat Ph. D., Rn Md Ph.D., Rn', '', []],
            'nested nickname' => ['John ([Bob Ph. D., MD]) Smith', 'John ([Bob Ph. D., MD]) Smith', '[Bob Ph. D., Md]', '', []],
            'structural separator without spaces' => ['Smith,John (Bob Ph. D., MD),RN', 'Smith,John (Bob Ph.D., MD),RN', 'Bob Ph.D., Md', 'RN', []],
            'structural comma after nickname' => ['Smith, John "Bob Ph. D. MD", RN', 'Smith, John "Bob Ph.D. MD", RN', 'Bob Ph.D. Md', 'RN', []],
            'two outside pairs after a nickname' => ['John (Bob R. Ph., MD) Smith R. Ph. Ph. D.', 'John (Bob R. Ph., MD) Smith R.Ph. Ph.D.', 'Bob R. Ph., Md', 'RPh PhD', []],
            'custom multibyte delimiter' => ['John «Bob Ph. D., MD» Smith Ph. D.', 'John «Bob Ph. D., MD» Smith Ph.D.', 'Bob Ph. D., Md', 'PhD', ['«' => '»']],
            'custom multibyte delimiter before comma' => ['Smith, John «Bob Ph. D., MD», RN', 'Smith, John «Bob Ph.D., MD», RN', 'Bob Ph.D., Md', 'RN', ['«' => '»']],
            'custom multi-character delimiter' => ['Smith, John [[Bob Ph. D., MD]], RN', 'Smith, John [[Bob Ph.D., MD]], RN', 'Bob Ph.D., Md', 'RN', ['[[' => ']]']],
        ];
    }

    /**
     * @param  array<string, string>  $delimiters
     */
    #[DataProvider('nicknameCredentialPairs')]
    public function testSpacedCredentialsRespectSpaceFormAndCommaTailPolicies(
        string $input,
        string $source,
        string $nickname,
        string $suffix,
        array $delimiters,
    ): void {
        $parser = (new Parser())->setNicknameDelimiters($delimiters);
        $name = $parser->parse($input);
        $this->assertSame($source, $name->getSource());
        $this->assertSame($nickname, $name->getNickname());
        $this->assertSame($suffix, $name->getSuffix());
        $this->assertSame('John', $name->getFirstname());
        $this->assertSame('Smith', $name->getLastname());
        $this->assertSame($name->getConfidence(), Confidence::assess($input, nicknameDelimiters: $delimiters));
    }

    public function testSpaceFormNicknamePairsAcrossWrappersPositionsAndCasing(): void
    {
        $wrappers = [
            ['(', ')', []], ['[', ']', []], ['{', '}', []], ['<', '>', []],
            ['"', '"', []], ["'", "'", []], ['«', '»', ['«' => '»']], ['[[', ']]', ['[[' => ']]']],
        ];
        $shapes = ['John %s Smith', 'John Smith %s', '%s John Smith', 'John %s Smith R. Ph.'];
        foreach ($wrappers as [$open, $close, $delimiters]) {
            $parser = (new Parser())->setNicknameDelimiters($delimiters);
            foreach (['Bob Ph. D., MD' => 'Bob Ph. D., Md', 'Bob R. Ph., MD' => 'Bob R. Ph., Md'] as $text => $nickname) {
                foreach ($shapes as $shape) {
                    foreach (['mixed', 'upper', 'lower', 'nickname-upper'] as $case) {
                        $wrapped = $open . ($case === 'nickname-upper' ? strtoupper($text) : $text) . $close;
                        $input = sprintf($shape, $wrapped);
                        $input = match ($case) {
                            'upper' => strtoupper($input),
                            'lower' => strtolower($input),
                            default => $input,
                        };
                        $suffix = $shape === end($shapes) ? 'RPh' : '';
                        $source = $suffix === '' ? $input : substr($input, 0, -6) . str_replace(' ', '', substr($input, -6));
                        $name = $parser->parse($input);
                        $this->assertSame([
                            'salutation' => '', 'firstname' => 'John', 'initials' => '', 'middlename' => '',
                            'lastname_prefix' => '', 'lastname' => 'Smith', 'suffix' => $suffix,
                            'nickname' => $nickname, 'given_name' => 'John', 'full_name' => 'John Smith',
                        ], $name->toArray(), $input);
                        $this->assertSame($source, $name->getSource(), $input);
                    }
                }
            }
        }
    }

    public function testWrappedCommaCredentialReadingsStayAsOnMaster(): void
    {
        $forms = [
            ['Smith, John, (MD PhD)', 'MD PhD', '', []],
            ['JOHN SMITH, MD, FACS (MD PhD)', 'MD FACS MD PhD', '', []],
            ['John Smith, (BOB MD), FACS', 'FACS', 'Bob Md', []],
            ['John Smith, FACS (BILLY BOB)', 'FACS (BILLY BOB)', '', []],
            ['John Smith, LCSW-R (NY STATE)', 'LCSW-R (NY STATE)', '', []],
            ['John Smith, «BOB MD», RN', '«BOB MD» RN', '', ['«' => '»']],
            ['Smith, John (Bob MD), FACS', 'FACS', 'Bob Md', []],
        ];
        foreach ($forms as [$input, $suffix, $nickname, $delimiters]) {
            $name = (new Parser())->setNicknameDelimiters($delimiters)->parse($input);
            $this->assertSame([
                'salutation' => '', 'firstname' => 'John', 'initials' => '', 'middlename' => '',
                'lastname_prefix' => '', 'lastname' => 'Smith', 'suffix' => $suffix,
                'nickname' => $nickname, 'given_name' => 'John', 'full_name' => 'John Smith',
            ], $name->toArray(), $input);
        }
    }

    public function testCredentialLedWrappedSpansKeepEstablishedJoins(): void
    {
        foreach ([['(', ')', []], ['[', ']', []], ['{', '}', []], ['<', '>', []],
            ['"', '"', []], ["'", "'", []], ['«', '»', ['«' => '»']], ['[[', ']]', ['[[' => ']]']]] as [$open, $close, $delimiters]) {
            foreach (['md ph. d., rn' => 'Md Ph.D., Rn', 'md r. ph., rn' => 'Md R.Ph., Rn',
                'md ph. d., ph. d., rn' => 'Md Ph.D., Ph.D., Rn'] as $text => $nickname) {
                $input = 'john ' . $open . $text . $close . ' smith r. ph.';
                $name = (new Parser())->setNicknameDelimiters($delimiters)->parse($input);
                $this->assertSame([
                    'salutation' => '', 'firstname' => 'John', 'initials' => '', 'middlename' => '',
                    'lastname_prefix' => '', 'lastname' => 'Smith', 'suffix' => 'RPh',
                    'nickname' => $nickname, 'given_name' => 'John', 'full_name' => 'John Smith',
                ], $name->toArray(), $input);
                $this->assertSame(str_replace(['ph. d.', 'r. ph.'], ['ph.d.', 'r.ph.'], $input), $name->getSource());
            }
        }
    }

    public function testNestedWrapperSpansDecideOnlyFromTheOuterOpening(): void
    {
        // Expected fields come from master; only literal spaces in name-led
        // nicknames are intentionally restored in the corresponding fixtures.
        $common = [
            'salutation' => '', 'firstname' => 'John', 'initials' => '', 'middlename' => '',
            'lastname_prefix' => '', 'lastname' => 'Smith', 'suffix' => '', 'nickname' => '',
            'given_name' => 'John', 'full_name' => 'John Smith',
        ];
        $fixtures = [
            ['John (Ph. D. (Bob), Ph. D., RN) Smith',
                [], 'John (Ph. D. (Bob), Ph.D., RN) Smith',
                ['nickname' => 'Ph. D. (Bob), Ph.D., Rn'], ['ambiguous' => false, 'notes' => []]],
            ['John ( Ph. D., RN) Smith',
                [], 'John ( Ph.D., RN) Smith',
                ['nickname' => 'Ph.D., Rn'], ['ambiguous' => false, 'notes' => []]],
            ['John «Bob Ph. D., FACP» Smith «Bob Ph. D., FACP» MPH',
                ['«' => '»'], 'John «Bob Ph.D., FACP» Smith «Bob Ph.D., FACP» MPH',
                ['middlename' => 'Smith Bob', 'lastname' => 'Ph.D.,', 'suffix' => 'FACP» MPH', 'nickname' => 'Bob Ph.D., Facp', 'given_name' => 'John Smith Bob', 'full_name' => 'John Smith Bob Ph.D.,'], ['ambiguous' => false, 'notes' => []]],
            ['John «Bob Ph. D., FACP» «Bob Ph. D., FACP» Smith',
                ['«' => '»'], 'John «Bob Ph. D., FACP» «Bob Ph. D., FACP» Smith',
                ['nickname' => 'Bob Ph. D., Facp Bob Ph. D., Facp'], ['ambiguous' => false, 'notes' => []]],
            ['John Smith (MD (Internal Medicine), Ph. D., FACP) MPH',
                [], 'John Smith (MD (Internal Medicine), Ph.D., FACP) MPH',
                ['suffix' => 'MPH', 'nickname' => 'Md (Internal Medicine), Ph.D., Facp'],
                ['ambiguous' => false, 'notes' => []]],
            ['JOHN SMITH (MD (INTERNAL MEDICINE), PH. D., FACP) MPH',
                [], 'JOHN SMITH (MD (INTERNAL MEDICINE), PH.D., FACP) MPH',
                ['suffix' => 'MPH', 'nickname' => 'Md (Internal Medicine), Ph.D., Facp'],
                ['ambiguous' => false, 'notes' => []]],
            ['john smith (md (internal medicine), ph. d., facp) mph',
                [], 'john smith (md (internal medicine), ph.d., facp) mph',
                ['suffix' => 'MPH', 'nickname' => 'Md (Internal Medicine), Ph.D., Facp'],
                ['ambiguous' => false, 'notes' => []]],
            ['John Smith [MD (Internal Medicine), Ph. D., FACP] MPH',
                [], 'John Smith [MD (Internal Medicine), Ph.D., FACP] MPH',
                ['suffix' => 'MPH', 'nickname' => 'Md (Internal Medicine), Ph.D., Facp'],
                ['ambiguous' => false, 'notes' => []]],
            ['John Smith {MD [Internal Medicine], Ph. D., FACP} MPH',
                [], 'John Smith {MD [Internal Medicine], Ph.D., FACP} MPH',
                ['suffix' => 'MPH', 'nickname' => 'Md [Internal Medicine], Ph.D., Facp'],
                ['ambiguous' => false, 'notes' => []]],
            ['John (Bob (MD), Ph. D., RN) Smith',
                [], 'John (Bob (MD), Ph. D., RN) Smith',
                ['nickname' => 'Bob (Md), Ph. D., Rn'],
                ['ambiguous' => false, 'notes' => []]],
            ['John (MD (Bob Ph. D., RN), Ph. D., FACP) Smith',
                [], 'John (MD (Bob Ph.D., RN), Ph.D., FACP) Smith',
                ['nickname' => 'Md (Bob Ph.D., Rn), Ph.D., Facp'],
                ['ambiguous' => false, 'notes' => []]],
            ['John (Bob (MD), Ph. D., RN) (MD (Bob), R. Ph., RN) Smith',
                [], 'John (Bob (MD), Ph. D., RN) (MD (Bob), R.Ph., RN) Smith',
                ['nickname' => 'Bob (Md), Ph. D., Rn Md (Bob), R.Ph., Rn'],
                ['ambiguous' => false, 'notes' => []]],
            ['John (MD [Bob], Ph. D., RN) (Pat [MD], R. Ph., RN) Smith',
                [], 'John (MD [Bob], Ph.D., RN) (Pat [MD], R. Ph., RN) Smith',
                ['nickname' => 'Md [Bob], Ph.D., Rn Pat [Md], R. Ph., Rn'],
                ['ambiguous' => false, 'notes' => []]],
            ['John Smith «Bob (Internal Medicine), Ph. D., FACP» MPH',
                ['«' => '»', '(' => ')'], 'John Smith «Bob (Internal Medicine), Ph.D., FACP» MPH',
                ['middlename' => 'Smith Bob (Internal Medicine),', 'lastname' => 'Ph.D.,', 'suffix' => 'FACP» MPH', 'given_name' => 'John Smith Bob (Internal Medicine),', 'full_name' => 'John Smith Bob (Internal Medicine), Ph.D.,'],
                ['ambiguous' => false, 'notes' => []]],
            ['John Smith 『Bob 『Internal Medicine』, Ph. D., FACP』 MPH',
                ['『' => '』'], 'John Smith 『Bob 『Internal Medicine』, Ph.D., FACP』 MPH',
                ['middlename' => 'Smith Bob 『Internal Medicine』,', 'lastname' => 'Ph.D.,', 'suffix' => 'FACP』 MPH', 'given_name' => 'John Smith Bob 『Internal Medicine』,', 'full_name' => 'John Smith Bob 『Internal Medicine』, Ph.D.,'],
                ['ambiguous' => false, 'notes' => []]],
            ['John «Bob (MD), Ph. D., RN» Smith',
                ['«' => '»', '(' => ')'], 'John «Bob (MD), Ph. D., RN» Smith',
                ['nickname' => 'Bob (Md), Ph. D., Rn'],
                ['ambiguous' => false, 'notes' => []]],
            ['John Smith, (Bob (MD), Ph. D., RN), FACS',
                [], 'John Smith, (Bob (MD), Ph.D., RN), FACS',
                ['suffix' => 'FACS', 'nickname' => 'Bob (Md), Ph.D., Rn'],
                ['ambiguous' => false, 'notes' => []]],
            ['John Smith (MD [Internal Medicine], Ph. D., FACP MPH',
                [], 'John Smith (MD [Internal Medicine], Ph.D., FACP MPH',
                ['initials' => 'M D', 'middlename' => 'Smith [Internal', 'lastname' => 'Medicine]', 'suffix' => 'PhD FACP MPH', 'given_name' => 'John Smith M D [Internal', 'full_name' => 'John Smith M D [Internal Medicine]'],
                ['ambiguous' => false, 'notes' => []]],
            ['John Smith (MD (Bob), Ph. D., RN) MPH',
                [], 'John Smith (MD (Bob), Ph.D., RN) MPH',
                ['suffix' => 'MPH', 'nickname' => 'Md (Bob), Ph.D., Rn'],
                ['ambiguous' => false, 'notes' => []]],
            ['John Smith [[MD (Internal Medicine), Ph. D., FACP]] MPH',
                ['[[' => ']]', '(' => ')'], 'John Smith [[MD (Internal Medicine), Ph.D., FACP]] MPH',
                ['suffix' => 'MPH', 'nickname' => 'Md (Internal Medicine), Ph.D., Facp'],
                ['ambiguous' => false, 'notes' => []]],
            ['John Smith "MD (Internal Medicine), Ph. D., FACP" MPH',
                [], 'John Smith "MD (Internal Medicine), Ph.D., FACP" MPH',
                ['suffix' => 'MPH', 'nickname' => 'Md (Internal Medicine), Ph.D., Facp'],
                ['ambiguous' => false, 'notes' => []]],
            ['John Smith \'MD [Internal Medicine], Ph. D., FACP\' MPH',
                [], 'John Smith \'MD [Internal Medicine], Ph.D., FACP\' MPH',
                ['suffix' => 'MPH', 'nickname' => 'Md [Internal Medicine], Ph.D., Facp'],
                ['ambiguous' => false, 'notes' => []]],
            ['John Smith <MD [Internal Medicine], Ph. D., FACP> MPH',
                [], 'John Smith <MD [Internal Medicine], Ph.D., FACP> MPH',
                ['suffix' => 'MPH', 'nickname' => 'Md [Internal Medicine], Ph.D., Facp'],
                ['ambiguous' => false, 'notes' => []]],
        ];
        foreach ($fixtures as [$input, $delimiters, $source, $fields, $confidence]) {
            $parser = (new Parser())->setNicknameDelimiters($delimiters);
            $name = $parser->parse($input);
            $this->assertSame(array_replace($common, $fields), $name->toArray(), $input);
            $this->assertSame($source, $name->getSource(), $input);
            $this->assertSame($confidence, $name->getConfidence(), $input);
            $this->assertSame($confidence, Confidence::assess($input, nicknameDelimiters: $delimiters), $input);
        }
    }

    public function testConfiguredCloserDoesNotProtectAWordOutsideTheMatchedSpan(): void
    {
        $input = 'John ~Bob Ph. D.';
        $name = (new Parser())->setNicknameDelimiters(['~' => '.'])->parse($input);
        $this->assertSame('John ~Bob Ph.D.', $name->getSource());
        $this->assertSame([
            'salutation' => '', 'firstname' => 'John', 'initials' => '', 'middlename' => '',
            'lastname_prefix' => '', 'lastname' => '', 'suffix' => '',
            'nickname' => 'Bob Ph.D', 'given_name' => 'John', 'full_name' => 'John',
        ], $name->toArray());
    }

    public function testStandaloneConfidencePreservesCustomNicknameWords(): void
    {
        $language = new class extends English {
            #[\Override]
            public function getSuffixes(): array
            {
                return ['pema' => 'PeMa'] + parent::getSuffixes();
            }
        };
        $delimiters = ['«' => '»'];
        $parser = (new Parser([$language]))->setNicknameDelimiters($delimiters);
        $input = 'john «bob pe. ma., md» smith';
        $name = $parser->parse($input);
        $expected = [
            'ambiguous' => true,
            'notes' => [
                "'pe.' could be a name or a credential; input casing is uniform",
                "'ma.,' could be a name or a credential; input casing is uniform",
            ],
        ];
        $this->assertSame($expected, Confidence::assess($input, $parser->getSuffixes(), nicknameDelimiters: $delimiters));
        $this->assertSame($expected, $name->getConfidence());
        $this->assertSame($input, $name->getSource());
    }

    public function testUnmatchedOrUnconfiguredOpenerDoesNotBlockExistingJoin(): void
    {
        $suffixes = English::SUFFIXES;
        $this->assertSame(
            'John (Bob Ph.D., MD Smith',
            SuffixMapper::joinSpacedCredentials('John (Bob Ph. D., MD Smith', $suffixes),
        );
        $this->assertSame(
            'John (Bob Ph.D., MD) Smith',
            SuffixMapper::joinSpacedCredentialsWithDelimiters('John (Bob Ph. D., MD) Smith', $suffixes, ['«' => '»']),
        );
        $this->assertSame(
            'John (Bob Ph.D., MD) Smith',
            SuffixMapper::joinSpacedCredentialsWithDelimiters('John (Bob Ph. D., MD) Smith', $suffixes, ['' => '']),
        );
        $this->assertSame(
            'John O\'Brien Ph.D.',
            SuffixMapper::joinSpacedCredentials('John O\'Brien Ph. D.', $suffixes),
        );
    }

    public function testExistingTwoArgumentJoinSignatureRemainsOverridable(): void
    {
        $mapper = new class ([]) extends SuffixMapper {
            #[\Override]
            public static function joinSpacedCredentials(string $text, array $suffixes): string
            {
                return parent::joinSpacedCredentials($text, $suffixes);
            }
        };

        $this->assertSame('Smith Ph.D.', $mapper::joinSpacedCredentials('Smith Ph. D.', English::SUFFIXES));
    }

    /**
     * @return array<string, array{string, array<string, string>}>
     */
    public static function initials(): array
    {
        $john = ['firstname' => 'John', 'initials' => 'P H D', 'lastname' => 'Smith'];

        return [
            'before the surname' => ['John PH D Smith', $john],
            'before the surname and a credential' => ['John PH D Smith MD', $john + ['suffix' => 'MD']],
            'before the surname and a comma' => ['John PH D Smith, RN', $john + ['suffix' => 'RN']],
            'before the given name' => ['Smith, PH D John', $john],
            'before a middle name' => ['Smith, John PH D Paul', $john + ['middlename' => 'Paul']],
            'before a surname that is also a credential' => ['John PH D Do', ['lastname' => 'Do'] + $john],
        ];
    }

    /**
     * @param  array<string, string>  $expected
     */
    #[DataProvider('initials')]
    public function testInitialsBeforeANameStayInitials(string $input, array $expected): void
    {
        $name = (new Parser())->parse($input);

        $this->assertEquals($expected, $name->getAll());
        $this->assertSame($input, $name->getSource());
    }

    public function testSurnameFirstSplitsWrappedCredentialSpanBeforeMapping(): void
    {
        $parser = (new Parser())->setSurnameFirst(true);
        foreach (['(Kim Ph. D., MD) Min', 'Dr. (Kim Ph. D., MD) Min'] as $input) {
            $name = $parser->parse($input);
            $this->assertSame('Min', $name->getFirstname());
            $this->assertSame('', $name->getInitials());
            $this->assertSame('', $name->getMiddlename());
            $this->assertSame('Kim', $name->getLastname());
            $this->assertSame('PhD MD', $name->getSuffix());
            $this->assertSame('', $name->getNickname());
            $this->assertSame(str_replace('Ph. D.', 'Ph.D.', $input), $name->getSource());
            $this->assertSame(['ambiguous' => false, 'notes' => []], $name->getConfidence());
        }

        $intact = $parser->parse('Smith (Bob Ph. D., MD) John');
        $this->assertSame('Smith', $intact->getLastname());
        $this->assertSame('John', $intact->getFirstname());
        $this->assertSame('Bob Ph. D., Md', $intact->getNickname());
        $this->assertSame('Smith (Bob Ph. D., MD) John', $intact->getSource());
    }

    /**
     * @return iterable<string, array{string, array<string, string>, ?string, bool, string, array<string, string>}>
     */
    public static function surnameSplitNestedNicknames(): iterable
    {
        $common = [
            'salutation' => '', 'firstname' => 'Min', 'initials' => '', 'middlename' => '',
            'lastname_prefix' => '', 'lastname' => 'Kim', 'suffix' => 'Jr', 'nickname' => 'Bob Ph. D., Md',
            'given_name' => 'Min', 'full_name' => 'Min Kim',
        ];
        $case = static fn(string $input, array $overrides = [], ?string $source = null, array $delimiters = [], ?string $whitespace = null, bool $surnameFirst = true): array => [
            $input, $delimiters, $whitespace, $surnameFirst, $source ?? $input, array_replace($common, $overrides),
        ];

        yield 'reviewed regression' => $case('(Kim [Bob Ph. D., MD] Jr.) Min');
        yield 'title and outside credential' => $case('Dr. (Kim [Bob Ph. D., MD] Jr.) Min Ph. D.', [
            'salutation' => 'Dr.', 'suffix' => 'Jr PhD',
        ], 'Dr. (Kim [Bob Ph. D., MD] Jr.) Min Ph.D.');
        yield 'all caps' => $case('(KIM [BOB PH. D., MD] JR.) MIN');
        yield 'other credential' => $case('(Kim [Bob R. Ph., MD] Jr.) Min', ['nickname' => 'Bob R. Ph., Md']);
        yield 'exposed comma' => $case('(Kim [Bob Ph. D., MD], Jr.) Min');
        yield 'two inner nicknames' => $case('(Kim [Bob Ph. D., MD] [Pat Ph. D., MD] Jr.) Min', [
            'nickname' => 'Bob Ph. D., Md Pat Ph. D., Md',
        ]);
        yield 'duplicate inner nicknames' => $case('(Kim [Bob Ph. D., MD] [Bob Ph. D., MD] Jr.) Min', [
            'nickname' => 'Bob Ph. D., Md Bob Ph. D., Md',
        ]);
        yield 'three nested wrappers' => $case('(Kim [Bob {Pat Ph. D., MD}] Jr.) Min', ['nickname' => 'Bob {Pat Ph. D., Md}']);
        yield 'custom multi-token delimiters' => $case('«Kim [[Bob Ph. D., MD]] Jr.» Min', [
            'firstname' => 'Jr.»', 'middlename' => 'Min', 'suffix' => '',
            'given_name' => 'Jr.» Min', 'full_name' => 'Jr.» Min Kim',
        ], delimiters: ['«' => '»', '[[' => ']]']);
        yield 'surviving adjacent nickname' => $case('(Kim [Bob Ph. D., MD] Jr.) Min [Bob Ph. D., MD]', [
            'nickname' => 'Bob Ph. D., Md Bob Ph. D., Md',
        ]);
        yield 'adjacent credential-led nickname' => $case('(Kim [Bob Ph. D., MD] Jr.) Min [Do Ph. D., MD]', [
            'nickname' => 'Bob Ph. D., Md Do Ph.D., Md',
        ], '(Kim [Bob Ph. D., MD] Jr.) Min [Do Ph.D., MD]');
        yield 'uniform casing with ambiguous credential' => $case('(KIM [BOB L. AC., MD] JR.) MIN', [
            'nickname' => 'Bob L. Ac., Md',
        ]);
        yield 'configured whitespace' => $case("(Kim\t[Bob\tPh.\tD.,\tMD]\tJr.)\tMin", source: '(Kim [Bob Ph. D., MD] Jr.) Min', whitespace: " \t");
        yield 'unsplit surname-first nickname' => $case('Smith (Kim [Bob Ph. D., MD] Jr.) Min', [
            'lastname' => 'Smith', 'suffix' => '', 'nickname' => 'Kim [Bob Ph. D., Md] Jr.', 'full_name' => 'Min Smith',
        ]);
        yield 'western-order control' => $case('(Kim [Bob Ph. D., MD] Jr.) Min', [
            'firstname' => '', 'lastname' => 'Min', 'suffix' => '', 'nickname' => 'Kim [Bob Ph. D., Md] Jr.',
            'given_name' => '', 'full_name' => 'Min',
        ], surnameFirst: false);
        yield 'outside structural comma control' => $case('(Kim [Bob Ph. D., MD] Jr.) Min, RN', [
            'suffix' => 'Jr RN', 'nickname' => 'Bob Ph.D., Md',
        ], '(Kim [Bob Ph.D., MD] Jr.) Min, RN');
        yield 'credential-led outer control' => $case('(MD [Bob Ph. D., MD] Jr.) Min', [
            'lastname' => 'Md', 'nickname' => 'Bob Ph.D., Md', 'full_name' => 'Min Md',
        ], '(MD [Bob Ph.D., MD] Jr.) Min');
        yield 'credential-led inner control' => $case('(Kim [MD Ph. D., RN] Jr.) Min', [
            'suffix' => 'MD PhD RN Jr', 'nickname' => '',
        ], '(Kim [MD Ph.D., RN] Jr.) Min');
        yield 'direct credential control' => $case('(Kim Ph. D., MD) Min', [
            'suffix' => 'PhD MD', 'nickname' => '',
        ], '(Kim Ph.D., MD) Min');
        yield 'custom closer consumed by joined credential' => $case('(Kim ABBob Ph. D., MDB Jr.) Min', [
            'firstname' => 'Jr.)', 'middlename' => 'Min', 'suffix' => 'PhD', 'nickname' => 'Bob Md',
            'given_name' => 'Jr.) Min', 'full_name' => 'Jr.) Min Kim',
        ], '(Kim ABBob Ph.D., MDB Jr.) Min', ['(' => ')', 'AB' => 'B']);
        yield 'custom closer and a sibling credential outside the nickname' => $case('(Kim [Bob Ph. D., MD Ph. D., MDMD Jr.) Min', [
            'firstname' => 'Mdmd', 'middlename' => 'Jr.) Min', 'suffix' => 'PhD', 'nickname' => 'Bob Ph. D.,',
            'given_name' => 'Mdmd Jr.) Min', 'full_name' => 'Mdmd Jr.) Min Kim',
        ], '(Kim [Bob Ph. D., MD Ph.D., MDMD Jr.) Min', ['(' => ')', '[' => 'MD']);
        yield 'exposed comma and consumed custom nickname' => $case('[[Kim «BOB PH. D., MD» , Jr.]] Min', [
            'suffix' => '«BOB PhD MD» Jr', 'nickname' => '',
        ], '[[Kim «BOB PH.D., MD» , Jr.]] Min', ['«' => '»', '[[' => ']]']);
        yield 'whitespace not collapsed by configuration' => $case('(Kim  [Bob  Ph.  D.,  MD]  Jr.)  Min', whitespace: "\t");
    }

    /**
     * @param  array<string, string>  $delimiters
     * @param  array<string, string>  $expected
     */
    #[DataProvider('surnameSplitNestedNicknames')]
    public function testSurnameSplitRescansOnlySurvivingInnerNicknames(
        string $input,
        array $delimiters,
        ?string $whitespace,
        bool $surnameFirst,
        string $source,
        array $expected,
    ): void {
        $parser = (new Parser())->setSurnameFirst($surnameFirst)->setNicknameDelimiters($delimiters);
        if ($whitespace !== null) {
            $parser->setWhitespace($whitespace);
        }
        $name = $parser->parse($input);
        $this->assertSame($expected, $name->toArray());
        $this->assertSame($source, $name->getSource());

        $parts = array_filter($expected, static fn(string $part): bool => $part !== '');
        unset($parts['given_name'], $parts['full_name']);
        $this->assertEquals($parts, $name->getAll());
        if (isset($parts['nickname'])) {
            $parts['nickname'] = '(' . $parts['nickname'] . ')';
        }
        $this->assertEquals($parts, $name->getAll(true));

        $confidence = ['ambiguous' => false, 'notes' => []];
        $this->assertSame($confidence, $name->getConfidence());
        $this->assertSame($confidence, Confidence::assess($input, nicknameDelimiters: $delimiters, whitespace: $whitespace));
    }

    /**
     * Joining credentials must not hide words from the token limit.
     */
    public function testTokenLimitCountsTheWordsAsTyped(): void
    {
        $atLimit = 'John' . str_repeat(' Ph. D.', intdiv(Text::MAX_INPUT_TOKENS, 2) - 1) . ' MD';

        $this->assertSame('John', (new Parser())->parse($atLimit)->getFirstname());
        $this->assertFalse(Confidence::assess($atLimit)['ambiguous']);

        $refused = 0;
        foreach ([(new Parser())->parse(...), Confidence::assess(...)] as $entryPoint) {
            foreach ([' MD', " MD\xFF"] as $extra) {
                try {
                    $entryPoint($atLimit . $extra);
                } catch (\LengthException) {
                    $refused++;
                }
            }
        }
        $this->assertSame(4, $refused);
    }

    public function testReferenceInTheDictionaryDoesNotChangeTheCachedCredentials(): void
    {
        $rendered = 'PhD';
        $suffixes = ['phd' => &$rendered];
        $this->assertSame('Smith Ph.D.', SuffixMapper::joinSpacedCredentials('Smith Ph. D.', $suffixes));

        $rendered = 'PHD';
        $this->assertSame('Smith Ph. D.', SuffixMapper::joinSpacedCredentials('Smith Ph. D.', $suffixes));
    }

    public function testOnlySmallDictionariesAreCached(): void
    {
        $property = new \ReflectionProperty(SuffixMapper::class, 'spacedCredentials');
        $filler = array_fill_keys(array_map(static fn(int $i): string => "x$i", range(1, 4095)), 'X');
        $longKey = str_repeat('x', 64);
        $dictionaries = [
            'entries at the limit' => [['phd' => 'PhD'] + $filler, true],
            'one entry more' => [['phd' => 'PhD', 'md' => 'MD'] + $filler, false],
            'strings at the limit' => [['phd' => 'PhD', $longKey => $longKey], true],
            'longer key' => [['phd' => 'PhD', $longKey . 'x' => 'X'], false],
            'longer credential' => [['phd' => 'PhD', 'x' => $longKey . 'x'], false],
        ];

        foreach ($dictionaries as $case => [$suffixes, $isCached]) {
            SuffixMapper::joinSpacedCredentials('Smith Ph. D.', ['phd' => 'PhD']);
            $this->assertSame('Smith Ph.D.', SuffixMapper::joinSpacedCredentials('Smith Ph. D.', $suffixes), $case);
            $cache = $property->getValue();
            $this->assertIsArray($cache);
            $this->assertSame($isCached ? $suffixes : ['phd' => 'PhD'], $cache[0], $case);
        }
    }

    public function testConfiguredCredentialsFollowTheirRenderedForm(): void
    {
        $language = new class extends English {
            #[\Override]
            public function getSuffixes(): array
            {
                return ['edd' => 'EdD', 'dds' => 'DDS', 'mök' => 'MÖk', 'doctor' => 'PhD'];
            }
        };
        $sources = [
            'John Smith, Ed. D.' => 'John Smith, Ed.D.',
            // A given name and an initial.
            'Smith, Ed D' => 'Smith, Ed D',
            'John Smith, m. ök.' => 'John Smith, m.ök.',
            'John Smith, Dd. S.' => 'John Smith, Dd. S.',
            // "PhD" is only a rendered form here, not a key.
            'John Smith, Ph. D.' => 'John Smith, Ph. D.',
        ];

        foreach ($sources as $input => $source) {
            $this->assertSame($source, (new Parser([$language]))->parse($input)->getSource());
            // The built-in dictionary in between must not reuse the configured one.
            $this->assertSame('Smith, Ph.D.', (new Parser())->parse('Smith, Ph. D.')->getSource());
        }
    }

    public function testCustomMappersGetTheTextAsTyped(): void
    {
        $parser = (new Parser())->setMappers([new LastnameMapper([]), new FirstnameMapper()]);

        $this->assertSame('John Smith Ph. D.', $parser->parse('John Smith Ph. D.')->getSource());

        $parser = new Parser();
        $parser->setMappers($parser->getMappers());

        $this->assertSame('PhD', $parser->parse('John Smith Ph. D.')->getSuffix());
    }
}
