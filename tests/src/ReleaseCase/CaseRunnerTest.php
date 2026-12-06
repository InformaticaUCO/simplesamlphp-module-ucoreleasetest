<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\ReleaseCase;

use PHPUnit\Framework\TestCase;
use SimpleSAML\Configuration;
use SimpleSAML\Metadata\MetaDataStorageHandler;
use SimpleSAML\Module\ucoreleasetest\Engine\ChainEngine;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseResult;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseRunner;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\ReleaseCase;

use function array_keys;
use function array_map;
use function array_merge;
use function implode;

final class CaseRunnerTest extends TestCase
{
    private const string INSTALLATION = __DIR__ . '/../../fixtures/installation';

    private const string CASES = __DIR__ . '/../../fixtures/cases';


    protected function tearDown(): void
    {
        Configuration::clearInternalState();
        MetaDataStorageHandler::clearInternalState();
    }


    private function runner(): CaseRunner
    {
        return CaseRunner::forInstallation(self::INSTALLATION . '/config', self::INSTALLATION . '/metadata');
    }


    private function only(string $file): CaseResult
    {
        $results = $this->runner()->runPath(self::CASES . "/failing/$file");
        $this->assertCount(1, $results);

        return $results[0];
    }


    public function testEveryCaseOfThePathRunsThroughTheChain(): void
    {
        $results = $this->runner()->runPath(self::CASES . '/passing');

        $this->assertSame(
            [
                'sp-one.yaml > student gets uid, mail and subject-id' => true,
                'sp-one.yaml > staff without mail gets no mail' => true,
                'sp-two.yaml > staff gets the staff-only attribute' => true,
            ],
            array_merge(...array_map(
                static fn (CaseResult $r): array => [$r->case->file . ' > ' . $r->case->name => $r->passed()],
                $results,
            )),
        );
    }


    public function testAnAttributeTheSpDoesNotReceiveIsMissing(): void
    {
        $result = $this->only('missing.yaml');

        $this->assertFalse($result->passed());
        $this->assertSame(['eduPersonAffiliation' => ['member']], $result->diff->missing);
        $this->assertSame([], $result->diff->extra);
        $this->assertSame([], $result->diff->different);
    }


    public function testAnAttributeTheCaseDoesNotExpectIsExtra(): void
    {
        $result = $this->only('extra.yaml');

        $this->assertFalse($result->passed());
        $this->assertSame([], $result->diff->missing);
        $this->assertSame(['chainOrder' => ['config', 'idp']], $result->diff->extra);
        $this->assertSame([], $result->diff->different);
    }


    public function testAnAttributeWithOtherValuesIsDifferent(): void
    {
        $result = $this->only('different.yaml');

        $this->assertFalse($result->passed());
        $this->assertSame([], $result->diff->missing);
        $this->assertSame([], $result->diff->extra);
        $this->assertSame(
            ['mail' => ['expected' => ['other@example.org'], 'released' => ['student01@example.org']]],
            $result->diff->different,
        );
    }


    public function testTheFailureMessageListsMissingExtraAndDifferentAttributes(): void
    {
        $result = $this->runner()->run(new ReleaseCase(
            'inline.yaml',
            'everything wrong',
            'https://sp-one.example.org/sp',
            ['uid' => ['student01'], 'mail' => ['student01@example.org']],
            [
                'uid' => ['student02'],
                'eduPersonAffiliation' => ['member'],
                'urn:oasis:names:tc:SAML:attribute:subject-id' => ['student01@example.org'],
                'chainOrder' => ['config', 'idp'],
            ],
        ));

        $this->assertSame(
            "inline.yaml > https://sp-one.example.org/sp > everything wrong\n"
            . "  missing:   eduPersonAffiliation: [\"member\"]\n"
            . '    touched by: core:AttributeAdd (50) at authproc.idp,'
            . " core:AttributeLimit (70) at https://sp-one.example.org/sp\n"
            . "  extra:     mail: [\"student01@example.org\"]\n"
            . "  different: uid: expected [\"student02\"], released [\"student01\"]",
            $result->failureMessage(),
        );
    }


    public function testTheFailureMessageNamesTheFiltersThatTouchedEachDifferingAttribute(): void
    {
        $result = $this->runner()->run(new ReleaseCase(
            'inline.yaml',
            'affiliation limited away',
            'https://sp-one.example.org/sp',
            ['uid' => ['student01']],
            [
                'uid' => ['student01'],
                'eduPersonAffiliation' => ['member'],
                'urn:oasis:names:tc:SAML:attribute:subject-id' => ['student01@example.org'],
                'chainOrder' => ['config', 'idp'],
            ],
        ));

        $this->assertSame(
            "inline.yaml > https://sp-one.example.org/sp > affiliation limited away\n"
            . "  missing:   eduPersonAffiliation: [\"member\"]\n"
            . '    touched by: core:AttributeAdd (50) at authproc.idp,'
            . ' core:AttributeLimit (70) at https://sp-one.example.org/sp',
            $result->failureMessage(),
        );
    }


    private function nameIdCase(string $sp, ?string $format, ?string $value): CaseResult
    {
        return $this->runner()->run(new ReleaseCase(
            'inline.yaml',
            'nameid',
            $sp,
            ['uid' => ['student01'], 'schacHomeOrganization' => ['example.org']],
            [],
            subset: true,
            nameIdFormat: $format,
            nameIdValue: $value,
        ));
    }


    public function testACaseWithoutNameIdDoesNotCheckIt(): void
    {
        $this->assertTrue($this->nameIdCase('https://sp-identifiers.example.org/sp', null, null)->passed());
    }


    public function testTheNameIdFormatAndValueOfTheSpPassTheCase(): void
    {
        $result = $this->nameIdCase(
            'https://sp-identifiers.example.org/sp',
            'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent',
            '5a792696aff5b8b03f7585a1ff0ba0fda9df6a36',
        );

        $this->assertSame([], $result->errors);
        $this->assertTrue($result->passed(), $result->failureMessage());
    }


    public function testATransientNameIdPassesOnItsFormatAlone(): void
    {
        $this->assertTrue($this->nameIdCase(
            'https://sp-one.example.org/sp',
            'urn:oasis:names:tc:SAML:2.0:nameid-format:transient',
            null,
        )->passed());
    }


    public function testAnotherNameIdFormatFailsTheCaseShowingBoth(): void
    {
        $result = $this->nameIdCase(
            'https://sp-identifiers.example.org/sp',
            'urn:oasis:names:tc:SAML:2.0:nameid-format:transient',
            null,
        );

        $this->assertFalse($result->passed());
        $this->assertStringContainsString(
            "  nameId:    expected format urn:oasis:names:tc:SAML:2.0:nameid-format:transient,"
            . " released format urn:oasis:names:tc:SAML:2.0:nameid-format:persistent, value 5a792696aff5b8b03f7585a1ff0ba0fda9df6a36",
            $result->failureMessage(),
        );
    }


    public function testAnotherNameIdValueFailsTheCaseShowingBoth(): void
    {
        $result = $this->nameIdCase(
            'https://sp-identifiers.example.org/sp',
            'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent',
            'other',
        );

        $this->assertFalse($result->passed());
        $this->assertStringContainsString(
            "  nameId:    expected format urn:oasis:names:tc:SAML:2.0:nameid-format:persistent, value other,"
            . " released format urn:oasis:names:tc:SAML:2.0:nameid-format:persistent, value 5a792696aff5b8b03f7585a1ff0ba0fda9df6a36",
            $result->failureMessage(),
        );
    }


    public function testANameIdExpectedFromADeniedLoginFailsTheCase(): void
    {
        $result = $this->runner()->run(new ReleaseCase(
            'inline.yaml',
            'denied',
            'https://sp-authorize.example.org/sp',
            ['uid' => ['student01']],
            [],
            nameIdFormat: 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient',
        ));

        $this->assertFalse($result->passed());
        $this->assertStringContainsString(
            'released none',
            $result->failureMessage(),
        );
    }


    public function testAChainErrorFailsTheCaseAndIsInTheMessage(): void
    {
        $result = $this->runner()->run(new ReleaseCase(
            'inline.yaml',
            'broken chain',
            'https://sp-throws.example.org/sp',
            ['uid' => ['student01']],
            [],
        ));

        $this->assertFalse($result->passed());
        $this->assertStringContainsString('  error:     run', $result->failureMessage());
    }


    public function testADeniedLoginFailsTheCaseNamingTheFilter(): void
    {
        $result = $this->runner()->run(new ReleaseCase(
            'inline.yaml',
            'denied',
            'https://sp-authorize.example.org/sp',
            ['uid' => ['student01']],
            ['uid' => ['student01']],
        ));

        $this->assertFalse($result->passed());
        $this->assertSame(['denied by authorize:Authorize (70) at https://sp-authorize.example.org/sp'], $result->errors);
    }


    public function testAnUnknownSpFailsTheCase(): void
    {
        $result = $this->runner()->run(new ReleaseCase(
            'inline.yaml',
            'unknown sp',
            'https://nowhere.example.org/sp',
            ['uid' => ['student01']],
            ['uid' => ['student01']],
        ));

        $this->assertFalse($result->passed());
        $this->assertStringContainsString("'https://nowhere.example.org/sp' is not in", $result->failureMessage());
    }


    public function testTheMetadataDirectoryOverridesTheOneInConfigPhp(): void
    {
        $runner = CaseRunner::forInstallation(self::INSTALLATION . '/config', __DIR__ . '/../../fixtures/metadata-alt');

        $result = $runner->run(new ReleaseCase(
            'inline.yaml',
            'other metadata',
            'https://sp-alt.example.org/sp',
            ['uid' => ['student01'], 'mail' => ['student01@example.org']],
            ['uid' => ['student01'], 'eduPersonAffiliation' => ['member'], 'chainOrder' => ['config']],
        ));

        $this->assertTrue($result->passed(), $result->failureMessage());
    }


    private const string CLEAN = __DIR__ . '/../../fixtures/clean';


    public function testTheLoadCheckReportsTheErrorsOfEverySpEvenIfNoCaseCoversIt(): void
    {
        $check = $this->runner()->loadCheck();

        $this->assertFalse($check->passed());
        $this->assertStringContainsString(
            'load core:AttributeConditionalAdd (71) at https://sp-broken-load.example.org/sp: ',
            implode("\n", $check->errors),
        );
        $this->assertStringContainsString(
            'nomodule:NoSuchFilter (73) at https://sp-broken-load.example.org/sp: ',
            implode("\n", $check->errors),
        );
    }


    public function testTheLoadCheckFailsOnAPreconditionThatDoesNotParse(): void
    {
        $errors = implode("\n", $this->runner()->loadCheck()->errors);

        $this->assertStringContainsString(
            'precondition core:AttributeAdd (72) at https://sp-parse-error.example.org/sp: ',
            $errors,
        );
        $this->assertStringNotContainsString('sp-precondition-throws', $errors);
    }


    public function testTheLoadCheckPassesOnAHealthyInstallation(): void
    {
        $runner = CaseRunner::forInstallation(self::CLEAN . '/config', self::CLEAN . '/metadata');

        $check = $runner->loadCheck();

        $this->assertTrue($check->passed());
        $this->assertSame([], $check->errors);
    }


    public function testAnErrorOfASharedChainIsReportedOnce(): void
    {
        $runner = CaseRunner::forInstallation(self::CLEAN . '/config', self::CLEAN . '/metadata');

        $check = $runner->loadCheck(true);

        $this->assertCount(
            1,
            array_keys($check->errors, 'name: The filter core:AttributeAdd (50) at authproc.idp has no name.'),
        );
    }


    public function testUnnamedFiltersFailTheLoadCheckOnlyWithTheOption(): void
    {
        $runner = CaseRunner::forInstallation(self::CLEAN . '/config', self::CLEAN . '/metadata');

        $this->assertTrue($runner->loadCheck()->passed());
        $required = $runner->loadCheck(true);

        $this->assertFalse($required->passed());
        $this->assertContains(
            'name: The filter core:AttributeLimit (70) at https://sp-one.example.org/sp has no name.',
            $required->errors,
        );
    }


    public function testANameOptionTheInstalledSimpleSamlPhpDoesNotSupportFailsTheLoadCheck(): void
    {
        CaseRunner::forInstallation(self::INSTALLATION . '/config', self::INSTALLATION . '/metadata');
        $runner = new CaseRunner(new ChainEngine(
            Configuration::getInstance(),
            MetaDataStorageHandler::getMetadataHandler(),
            Configuration::loadFromArray([]),
            false,
        ));

        $check = $runner->loadCheck();

        $this->assertFalse($check->passed());
        $this->assertContains(
            "name: The filter https://sp-five.example.org/sp at priority 61 (core:AttributeAdd) has '%name', but "
                . 'this SimpleSAMLphp does not support it: core:AttributeAdd would release it as an attribute.',
            $check->errors,
        );
    }


    public function testDuplicateNamesAreWarningsThatDoNotFailTheLoadCheck(): void
    {
        CaseRunner::forInstallation(
            self::INSTALLATION . '/../duplicate-names/config',
            self::CLEAN . '/metadata',
        );
        $runner = new CaseRunner(new ChainEngine(
            Configuration::getInstance(),
            MetaDataStorageHandler::getMetadataHandler(),
            Configuration::loadFromArray([]),
            true,
        ));

        $check = $runner->loadCheck();

        $this->assertTrue($check->passed());
        $this->assertSame(
            ["The name 'Everyone is a member' is used by 2 filters: authproc.idp at priority 50, "
                . 'authproc.idp at priority 80.'],
            $check->warnings,
        );
    }


    /**
     * @param array<string, list<mixed>> $expected
     * @param list<string> $absent
     */
    private function sp(
        array $expected,
        array $absent = [],
        bool $subset = false,
        bool $ordered = false,
        ?string $description = null,
    ): CaseResult {
        return $this->runner()->run(new ReleaseCase(
            'inline.yaml',
            'case',
            'https://sp-one.example.org/sp',
            ['uid' => ['student01'], 'mail' => ['student01@example.org']],
            $expected,
            $absent,
            $subset,
            $ordered,
            $description,
        ));
    }


    public function testAnAbsentAttributeThatTheSpReceivesFailsTheCase(): void
    {
        $result = $this->sp(
            ['uid' => ['student01'], 'chainOrder' => ['config', 'idp']],
            absent: ['mail'],
            subset: true,
        );

        $this->assertFalse($result->passed());
        $this->assertSame(['mail' => ['student01@example.org']], $result->diff->extra);
    }


    public function testAnAbsentAttributeThatTheSpDoesNotReceivePasses(): void
    {
        $result = $this->sp([], absent: ['eduPersonAffiliation'], subset: true);

        $this->assertTrue($result->passed(), $result->failureMessage());
    }


    public function testSubsetModeIgnoresAttributesTheCaseDoesNotList(): void
    {
        $this->assertTrue($this->sp(['uid' => ['student01']], subset: true)->passed());
        $this->assertFalse($this->sp(['uid' => ['student01']])->passed());
    }


    public function testSubsetModeStillFailsOnMissingAndDifferentAttributes(): void
    {
        $result = $this->sp(['uid' => ['other'], 'eduPersonAffiliation' => ['member']], subset: true);

        $this->assertSame(['eduPersonAffiliation' => ['member']], $result->diff->missing);
        $this->assertSame(['uid'], array_keys($result->diff->different));
        $this->assertSame([], $result->diff->extra);
    }


    public function testValueOrderIsIgnoredUnlessTheCaseAsksForIt(): void
    {
        $expected = ['uid' => ['student01'], 'chainOrder' => ['idp', 'config']];

        $this->assertTrue($this->sp($expected, subset: true)->passed());
        $this->assertFalse($this->sp($expected, subset: true, ordered: true)->passed());
    }


    public function testTheDescriptionIsShownOnFailure(): void
    {
        $result = $this->sp(['uid' => ['other']], subset: true, description: 'Students keep their uid');

        $this->assertSame(
            "inline.yaml > https://sp-one.example.org/sp > case\n"
            . "  description: Students keep their uid\n"
            . '  different: uid: expected ["other"], released ["student01"]',
            $result->failureMessage(),
        );
    }


    public function testAnAbsentAttributeAlsoInExpectedFailsTheCaseWhenReleased(): void
    {
        $result = $this->sp(['mail' => ['student01@example.org']], absent: ['mail'], subset: true);

        $this->assertFalse($result->passed());
        $this->assertSame(['mail' => ['student01@example.org']], $result->diff->extra);
    }
}
