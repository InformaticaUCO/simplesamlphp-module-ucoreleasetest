<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Engine;

use PHPUnit\Framework\TestCase;
use SimpleSAML\Configuration;
use SimpleSAML\Metadata\MetaDataStorageHandler;
use SimpleSAML\Module\ucoreleasetest\Engine\ChainEngine;
use SimpleSAML\Module\ucoreleasetest\Engine\ChainResult;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterEntry;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterError;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterStatus;
use SimpleSAML\Module\ucoreleasetest\Engine\SkipList;
use SimpleSAML\Module\ucoreleasetest\Engine\SkippedFilter;
use SimpleSAML\Module\ucoreleasetest\Engine\TraceEntry;
use SimpleSAML\Module\ucoreleasetest\Engine\UnknownEntityException;
use SimpleSAML\Test\Module\ucoreleasetest\Fixtures\DisplayNameFromParts;
use SimpleSAML\Test\Module\ucoreleasetest\Fixtures\ThrowingFilter;

final class ChainEngineTest extends TestCase
{
    private const string INSTALLATION = __DIR__ . '/../../fixtures/installation';

    private const string IDP = 'https://idp.example.org/saml2/idp/metadata.php';

    private const string SP_ONE = 'https://sp-one.example.org/sp';

    private const string SP_TWO = 'https://sp-two.example.org/sp';

    private const string SP_THREE = 'https://sp-three.example.org/sp';

    private const string SP_FOUR = 'https://sp-four.example.org/sp';

    private const string SUBJECT_ID = 'urn:oasis:names:tc:SAML:attribute:subject-id';

    private const array USER = [
        'uid' => ['student01'],
        'mail' => ['student01@example.org'],
        'givenName' => ['Ana'],
        'sn' => ['Example'],
    ];


    protected function setUp(): void
    {
        putenv('SIMPLESAMLPHP_CONFIG_DIR=' . self::INSTALLATION . '/config');
        Configuration::clearInternalState();
        MetaDataStorageHandler::clearInternalState();
    }


    protected function tearDown(): void
    {
        putenv('SIMPLESAMLPHP_CONFIG_DIR');
        Configuration::clearInternalState();
        MetaDataStorageHandler::clearInternalState();
    }


    /**
     * @param array<string, mixed> $moduleConfig
     */
    private function simulate(string $spEntityId, array $moduleConfig = []): ChainResult
    {
        $engine = new ChainEngine(
            Configuration::getInstance(),
            MetaDataStorageHandler::getMetadataHandler(),
            Configuration::loadFromArray($moduleConfig),
        );

        return $engine->run($spEntityId, self::USER);
    }


    public function testReleasesWhatTheSpFiltersLeaveAfterTheConfigAndIdpFilters(): void
    {
        $result = $this->simulate(self::SP_ONE);

        $this->assertEquals(
            [
                'uid' => ['student01'],
                'mail' => ['student01@example.org'],
                self::SUBJECT_ID => ['student01@example.org'],
                'chainOrder' => ['config', 'idp'],
            ],
            $result->attributes,
        );
    }


    public function testFiltersAtEqualPriorityRunConfigThenIdpThenSp(): void
    {
        $result = $this->simulate(self::SP_TWO);

        $this->assertSame(['config', 'idp', 'sp'], $result->attributes['chainOrder']);
        $this->assertEquals(
            [
                new FilterEntry('authproc.idp', 80, 'core:AttributeAdd'),
                new FilterEntry(self::IDP, 80, 'core:AttributeAdd'),
                new FilterEntry(self::SP_TWO, 80, 'core:AttributeAdd'),
            ],
            array_values(array_filter($result->filters, static fn (FilterEntry $f): bool => $f->priority === 80)),
        );
    }


    public function testEachFilterIsIdentifiedByOriginPriorityAndClassInRunOrder(): void
    {
        $result = $this->simulate(self::SP_TWO);

        $this->assertEquals(
            [
                new FilterEntry('authproc.idp', 50, 'core:AttributeAdd'),
                new FilterEntry(self::IDP, 60, 'core:AttributeAdd'),
                new FilterEntry(self::IDP, 65, 'saml:SubjectID'),
                new FilterEntry('authproc.idp', 80, 'core:AttributeAdd'),
                new FilterEntry(self::IDP, 80, 'core:AttributeAdd'),
                new FilterEntry(self::SP_TWO, 80, 'core:AttributeAdd'),
                new FilterEntry('authproc.idp', 90, DisplayNameFromParts::class),
                new FilterEntry(self::SP_TWO, 95, 'core:AttributeAdd'),
            ],
            $result->filters,
        );
    }


    public function testRunsAFilterFromANonCoreModule(): void
    {
        $result = $this->simulate(self::SP_TWO);

        $this->assertSame(['student01@example.org'], $result->attributes[self::SUBJECT_ID]);
    }


    public function testRunsAnInstallationFilterReferencedWithClassConstant(): void
    {
        $result = $this->simulate(self::SP_TWO);

        $this->assertSame(['Ana Example'], $result->attributes['displayName']);
    }


    public function testAFalsePreconditionSkipsItsFilter(): void
    {
        $result = $this->simulate(self::SP_TWO);

        $this->assertSame(['member'], $result->attributes['eduPersonAffiliation']);
        $this->assertArrayNotHasKey('staffOnly', $result->attributes);
    }


    public function testAnSpMissingFromTheMetadataIsAnError(): void
    {
        $this->expectException(UnknownEntityException::class);
        $this->expectExceptionMessage("The SP 'https://typo.example.org/sp' is not in the saml20-sp-remote metadata.");

        $this->simulate('https://typo.example.org/sp');
    }


    public function testEveryLoadErrorIsReportedAgainstItsFilter(): void
    {
        $sp = 'https://sp-broken-load.example.org/sp';
        $result = $this->simulate($sp);

        $this->assertCount(2, $result->errors);
        $this->assertEquals(new FilterEntry($sp, 71, 'core:AttributeConditionalAdd'), $result->errors[0]->filter);
        $this->assertSame(FilterError::LOAD, $result->errors[0]->stage);
        $this->assertNotSame('', $result->errors[0]->message);
        $this->assertEquals(new FilterEntry($sp, 73, 'nomodule:NoSuchFilter'), $result->errors[1]->filter);
        $this->assertSame(FilterError::LOAD, $result->errors[1]->stage);
    }


    public function testTheChainIsNotRunWhenThereAreLoadErrors(): void
    {
        $result = $this->simulate('https://sp-broken-load.example.org/sp');

        $this->assertFalse($result->chainRan);
        $this->assertSame(self::USER, $result->attributes);
    }


    public function testAChainWithoutErrorsReportsItRan(): void
    {
        $result = $this->simulate(self::SP_ONE);

        $this->assertTrue($result->chainRan);
        $this->assertSame([], $result->errors);
    }


    public function testAPreconditionSyntaxErrorIsReportedAgainstItsFilter(): void
    {
        $sp = 'https://sp-parse-error.example.org/sp';
        $result = $this->simulate($sp);

        $this->assertCount(1, $result->errors);
        $this->assertEquals(new FilterEntry($sp, 72, 'core:AttributeAdd'), $result->errors[0]->filter);
        $this->assertSame(FilterError::PRECONDITION, $result->errors[0]->stage);
        $this->assertSame(['yes'], $result->errors[0]->attributes['before']);
    }


    public function testAPreconditionThatThrowsIsReportedAgainstItsFilter(): void
    {
        $result = $this->simulate('https://sp-precondition-throws.example.org/sp');

        $this->assertCount(1, $result->errors);
        $this->assertSame(FilterError::PRECONDITION, $result->errors[0]->stage);
        $this->assertSame('boom', $result->errors[0]->message);
    }


    public function testAFilterThatThrowsWhileRunningStopsTheRun(): void
    {
        $sp = 'https://sp-throws.example.org/sp';
        $result = $this->simulate($sp);

        $this->assertCount(1, $result->errors);
        $error = $result->errors[0];
        $this->assertEquals(new FilterEntry($sp, 72, ThrowingFilter::class), $error->filter);
        $this->assertSame(FilterError::RUN, $error->stage);
        $this->assertSame('The filter failed', $error->message);
        $this->assertSame(['yes'], $error->attributes['before']);
        $this->assertArrayNotHasKey('after', $result->attributes);
        $this->assertTrue($result->chainRan);
    }


    private function traceAt(ChainResult $result, string $origin, int $priority): TraceEntry
    {
        foreach ($result->trace as $entry) {
            if ($entry->filter->origin === $origin && $entry->filter->priority === $priority) {
                return $entry;
            }
        }
        $this->fail("No trace entry for $origin at $priority");
    }


    public function testTraceHasOneEntryPerFilterInRunOrder(): void
    {
        $result = $this->simulate(self::SP_TWO);

        $this->assertSame(
            array_map(static fn (TraceEntry $t): FilterEntry => $t->filter, $result->trace),
            $result->filters,
        );
    }


    public function testAFilterThatAddsValuesListsThemAndHasTheAttributesAfterIt(): void
    {
        $entry = $this->traceAt($this->simulate(self::SP_THREE), 'authproc.idp', 50);

        $this->assertSame(FilterStatus::Ran, $entry->status);
        $this->assertSame(['eduPersonAffiliation' => ['member']], $entry->added);
        $this->assertSame([], $entry->changed);
        $this->assertSame([], $entry->removed);
        $this->assertEquals(self::USER + ['eduPersonAffiliation' => ['member']], $entry->attributes);
    }


    public function testAFilterThatAltersAValueListsItAsChanged(): void
    {
        $entry = $this->traceAt($this->simulate(self::SP_THREE), self::SP_THREE, 55);

        $this->assertSame(
            ['mail' => [['from' => 'student01@example.org', 'to' => 'student01@alumni.example.org']]],
            $entry->changed,
        );
        $this->assertSame([], $entry->added);
        $this->assertSame([], $entry->removed);
    }


    public function testAFilterThatLimitsAttributesListsTheRemovedValues(): void
    {
        $entry = $this->traceAt($this->simulate(self::SP_THREE), self::SP_THREE, 99);

        $this->assertSame(
            [
                'givenName' => ['Ana'],
                'sn' => ['Example'],
                'eduPersonAffiliation' => ['member'],
                'schacHomeOrganization' => ['example.org'],
                self::SUBJECT_ID => ['student01@example.org'],
                'displayName' => ['Ana Example'],
            ],
            $entry->removed,
        );
        $this->assertSame([], $entry->added);
    }


    public function testAFilterThatChangesNothingHasEmptyDiffs(): void
    {
        $entry = $this->traceAt($this->simulate(self::SP_THREE), self::SP_THREE, 85);

        $this->assertSame(FilterStatus::Ran, $entry->status);
        $this->assertSame([], $entry->added);
        $this->assertSame([], $entry->changed);
        $this->assertSame([], $entry->removed);
    }


    public function testPreconditionTrueRunsAndFalseIsReportedWithAttributesUnchanged(): void
    {
        $result = $this->simulate(self::SP_THREE);

        $ran = $this->traceAt($result, self::SP_THREE, 86);
        $this->assertSame(FilterStatus::Ran, $ran->status);
        $this->assertSame(['tag' => ['t']], $ran->added);

        $notRun = $this->traceAt($result, self::SP_THREE, 87);
        $this->assertSame(FilterStatus::PreconditionFalse, $notRun->status);
        $this->assertSame([], $notRun->added);
        $this->assertSame($ran->attributes, $notRun->attributes);
    }


    public function testEachReleasedValueIsAttributedToTheFilterThatLastProducedIt(): void
    {
        $result = $this->simulate(self::SP_THREE);

        $this->assertEquals(
            new FilterEntry(self::SP_THREE, 55, 'core:AttributeAlter'),
            $result->producedBy('mail', 'student01@alumni.example.org'),
        );
        $this->assertEquals(
            new FilterEntry(self::SP_THREE, 82, 'core:AttributeAlter'),
            $result->producedBy('chainOrder', 'config-altered'),
        );
        $this->assertEquals(
            new FilterEntry(self::IDP, 80, 'core:AttributeAdd'),
            $result->producedBy('chainOrder', 'idp'),
        );
        $this->assertEquals(
            new FilterEntry(self::SP_THREE, 86, 'core:AttributeAdd'),
            $result->producedBy('tag', 't'),
        );
    }


    public function testValuesTheUserBroughtOrThatWereRemovedHaveNoProducer(): void
    {
        $result = $this->simulate(self::SP_THREE);

        $this->assertNull($result->producedBy('uid', 'student01'));
        $this->assertNull($result->producedBy('givenName', 'Ana'));
    }


    public function testAConsentFilterInTheChainIsSkippedAndTheSimulationCompletes(): void
    {
        $result = $this->simulate(self::SP_FOUR);

        $this->assertSame(['added'], $result->attributes['marker']);
        $this->assertEquals(
            [new SkippedFilter(
                new FilterEntry(self::SP_FOUR, 85, 'consent:Consent'),
                'Interactive: it redirects the user, so it cannot run in a simulation.',
            )],
            array_values(array_filter(
                $result->skipped,
                static fn (SkippedFilter $s): bool => $s->filter->class === 'consent:Consent',
            )),
        );
    }


    public function testSkippedFiltersAreNotPartOfTheRunChain(): void
    {
        $result = $this->simulate(self::SP_FOUR);

        $this->assertSame(
            [self::SP_FOUR . '/88'],
            array_values(array_map(
                static fn (FilterEntry $f): string => $f->origin . '/' . $f->priority,
                array_filter($result->filters, static fn (FilterEntry $f): bool => $f->origin === self::SP_FOUR),
            )),
        );
        $this->assertContains(
            'core:Log',
            array_map(static fn (SkippedFilter $s): string => $s->filter->class, $result->skipped),
        );
    }


    public function testTheConfigurationCanAddSkippedClassesWithAReason(): void
    {
        $result = $this->simulate(self::SP_FOUR, ['skip.add' => ['core:AttributeAdd' => 'Adds a made-up marker']]);

        $this->assertArrayNotHasKey('marker', $result->attributes);
        $reasons = array_map(static fn (SkippedFilter $s): string => $s->reason, $result->skipped);
        $this->assertContains('Adds a made-up marker', $reasons);
        $this->assertContains(
            'Interactive: it redirects the user, so it cannot run in a simulation.',
            $reasons,
        );
    }


    public function testTheConfigurationCanReplaceTheDefaultList(): void
    {
        $result = $this->simulate(self::SP_FOUR, ['skip' => ['consent:Consent', 'core:Log', 'core:AttributeAdd']]);

        $this->assertSame(
            [SkipList::CONFIGURED_REASON],
            array_values(array_unique(array_map(static fn (SkippedFilter $s): string => $s->reason, $result->skipped))),
        );
        $this->assertArrayNotHasKey('marker', $result->attributes);
    }
}
