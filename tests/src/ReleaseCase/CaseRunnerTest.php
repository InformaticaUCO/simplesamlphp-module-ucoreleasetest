<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\ReleaseCase;

use PHPUnit\Framework\TestCase;
use SimpleSAML\Configuration;
use SimpleSAML\Metadata\MetaDataStorageHandler;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseResult;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseRunner;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\ReleaseCase;

use function array_map;
use function array_merge;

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
}
