<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Engine;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\Configuration;
use SimpleSAML\Metadata\MetaDataStorageHandler;
use SimpleSAML\Module\saml\Auth\Process\PairwiseID;
use SimpleSAML\Module\ucoreleasetest\Engine\ChainCheck;
use SimpleSAML\Module\ucoreleasetest\Engine\ChainEngine;
use SimpleSAML\Module\ucoreleasetest\Engine\ChainResult;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterEntry;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterError;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterStatus;
use SimpleSAML\Module\ucoreleasetest\Engine\NonReproducible;
use SimpleSAML\Module\ucoreleasetest\Engine\SkipList;
use SimpleSAML\Module\ucoreleasetest\Engine\SkippedFilter;
use SimpleSAML\Module\ucoreleasetest\Engine\TraceEntry;
use SimpleSAML\Module\ucoreleasetest\Engine\UnknownEntityException;
use SimpleSAML\Module\ucoreleasetest\Saml\NameId;
use SimpleSAML\Test\Module\ucoreleasetest\Fixtures\DisplayNameFromParts;
use SimpleSAML\Test\Module\ucoreleasetest\Fixtures\RandomLoginToken;
use SimpleSAML\Test\Module\ucoreleasetest\Fixtures\ThrowingFilter;

final class ChainEngineTest extends TestCase
{
    private const string INSTALLATION = __DIR__ . '/../../fixtures/installation';

    private const string IDP = 'https://idp.example.org/saml2/idp/metadata.php';

    private const string SP_ONE = 'https://sp-one.example.org/sp';

    private const string SP_TWO = 'https://sp-two.example.org/sp';

    private const string SP_THREE = 'https://sp-three.example.org/sp';

    private const string SP_FOUR = 'https://sp-four.example.org/sp';

    private const string SP_FIVE = 'https://sp-five.example.org/sp';

    private const string SP_CLASS_REF = 'https://sp-class-ref.example.org/sp';

    private const string SUBJECT_ID = 'urn:oasis:names:tc:SAML:attribute:subject-id';

    private const string SP_RANDOM = 'https://sp-random.example.org/sp';

    private const string RANDOM_REASON = 'A random value per login.';

    private const string SP_IDENTIFIERS = 'https://sp-identifiers.example.org/sp';

    private const string PERSISTENT = 'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent';

    private const string TRANSIENT = 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient';


    /** @return array<string, mixed> */
    private static function randomConfig(): array
    {
        return ['nonreproducible.add' => [RandomLoginToken::class => self::RANDOM_REASON]];
    }


    public function testAStepWithANonReproducibleOutputIsMarkedWithItsReason(): void
    {
        $result = $this->simulate(self::SP_RANDOM, self::randomConfig());

        $this->assertSame(self::RANDOM_REASON, $this->traceAt($result, self::SP_RANDOM, 70)->unreproducible);
        $this->assertNull($this->traceAt($result, self::SP_RANDOM, 71)->unreproducible);
        $this->assertNull($this->traceAt($result, 'authproc.idp', 50)->unreproducible);
    }


    public function testTheTransientNameIdFilterIsMarkedWithoutConfiguration(): void
    {
        $result = $this->simulate(self::SP_RANDOM);

        $this->assertSame('A random NameID per login.', $this->traceAt($result, self::SP_RANDOM, 72)->unreproducible);
        $this->assertNull($this->traceAt($result, self::SP_RANDOM, 70)->unreproducible);
    }


    public function testAFilterListedWithoutAReasonIsMarkedAsNotReproducibleByTheConfiguration(): void
    {
        $result = $this->simulate(self::SP_RANDOM, ['nonreproducible.add' => [RandomLoginToken::class]]);

        $this->assertSame(
            NonReproducible::CONFIGURED_REASON,
            $this->traceAt($result, self::SP_RANDOM, 70)->unreproducible,
        );
    }


    /**
     * @return array<string, array{0: string, 1: string, 2?: list<string>}>
     */
    public static function derivedRandomValues(): array
    {
        return [
            'renamed by AttributeMap' => ['https://sp-random-map.example.org/sp', 'token'],
            'renamed by AttributeMap along with a real one' => [
                'https://sp-random-map-many.example.org/sp',
                'token',
                ['email'],
            ],
            'altered by AttributeAlter' => ['https://sp-random-alter.example.org/sp', 'loginToken'],
            'copied by AttributeCopy' => ['https://sp-random-copy.example.org/sp', 'tokenCopy'],
        ];
    }


    /**
     * @param list<string> $real
     */
    #[DataProvider('derivedRandomValues')]
    public function testAValueALaterStepDerivesFromANonReproducibleOneIsStillAnExample(
        string $sp,
        string $name,
        array $real = [],
    ): void {
        $diff = $this->simulate($sp, self::randomConfig())->sentDiff(self::USER);

        $examples = [];
        foreach ($diff->attributes as $row) {
            $examples[$row->name] = $row->example;
        }
        $this->assertArrayHasKey($name, $examples);
        $this->assertSame(self::RANDOM_REASON, $examples[$name]);
        $this->assertNull($examples['uid']);
        foreach ($real as $other) {
            $this->assertArrayHasKey($other, $examples);
            $this->assertNull($examples[$other], $other);
        }
    }


    public function testAStepThatDropsAnExampleAndAddsAnUnrelatedAttributeDoesNotMarkIt(): void
    {
        $diff = $this->simulate('https://sp-random-php.example.org/sp', self::randomConfig())->sentDiff(self::USER);

        $examples = [];
        foreach ($diff->attributes as $row) {
            $examples[$row->name] = $row->example;
        }
        $this->assertArrayNotHasKey('loginToken', $examples);
        $this->assertArrayHasKey('greeting', $examples);
        $this->assertNull($examples['greeting']);
    }


    public function testTheSentDiffMarksAnAttributeFromANonReproducibleStepAsAnExample(): void
    {
        $diff = $this->simulate(self::SP_RANDOM, self::randomConfig())->sentDiff(self::USER);

        $byName = [];
        foreach ($diff->attributes as $row) {
            $byName[$row->name] = $row;
        }
        $this->assertSame(self::RANDOM_REASON, $byName['loginToken']->example);
        $this->assertNull($byName['fixed']->example);
        $this->assertNull($byName['uid']->example);
    }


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
        $this->assertNotNull($result->errors[0]->attributes);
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
        $this->assertNotNull($error->attributes);
        $this->assertSame(['yes'], $error->attributes['before']);
        $this->assertArrayNotHasKey('after', $result->attributes);
        $this->assertTrue($result->chainRan);
    }


    public function testTheFilterThatFailsIsInTheTraceWithTheAttributesItReceived(): void
    {
        $sp = 'https://sp-throws.example.org/sp';
        $result = $this->simulate($sp);

        $failed = $this->traceAt($result, $sp, 72);
        $this->assertSame(FilterStatus::Failed, $failed->status);
        $this->assertSame(['yes'], $failed->attributes['before']);
        $this->assertSame([], $failed->added);
        $this->assertSame($failed, $result->trace[count($result->trace) - 1]);
    }


    public function testAPreconditionErrorMarksItsFilterAsFailedInTheTrace(): void
    {
        $sp = 'https://sp-parse-error.example.org/sp';

        $this->assertSame(FilterStatus::Failed, $this->traceAt($this->simulate($sp), $sp, 72)->status);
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
            [self::SP_FOUR . '/88', self::SP_FOUR . '/89'],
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
        $result = $this->simulate(self::SP_FOUR, ['skip.add' => ['core:AttributeCopy' => 'Copies a made-up value']]);

        $this->assertArrayNotHasKey('copiedUid', $result->attributes);
        $reasons = array_map(static fn (SkippedFilter $s): string => $s->reason, $result->skipped);
        $this->assertContains('Copies a made-up value', $reasons);
        $this->assertContains(
            'Interactive: it redirects the user, so it cannot run in a simulation.',
            $reasons,
        );
    }


    public function testTheConfigurationCanReplaceTheDefaultList(): void
    {
        $result = $this->simulate(self::SP_FOUR, ['skip' => ['consent:Consent', 'core:Log', 'core:AttributeCopy']]);

        $this->assertSame(
            [SkipList::CONFIGURED_REASON],
            array_values(array_unique(array_map(static fn (SkippedFilter $s): string => $s->reason, $result->skipped))),
        );
        $this->assertArrayNotHasKey('copiedUid', $result->attributes);
        $this->assertSame(['added'], $result->attributes['marker']);
    }


    public function testAFilterReferencedWithClassConstantIsSkippedByItsModuleName(): void
    {
        $result = $this->simulate(self::SP_CLASS_REF, ['skip.add' => ['core:AttributeCopy' => 'Copies a value']]);

        $this->assertArrayNotHasKey('copiedUid', $result->attributes);
        $this->assertContains(
            'Copies a value',
            array_map(static fn (SkippedFilter $s): string => $s->reason, $result->skipped),
        );
    }


    public function testTheDefaultListSkipsAFilterReferencedWithClassConstant(): void
    {
        $result = $this->simulate(self::SP_CLASS_REF);

        $this->assertSame(
            [\SimpleSAML\Module\core\Auth\Process\AttributeDump::class],
            array_map(static fn (SkippedFilter $s): string => $s->filter->class, $result->skipped),
        );
    }


    public function testAModuleNameInTheSkipListAlsoMatchesItsClassName(): void
    {
        $result = $this->simulate(self::SP_FOUR, [
            'skip.add' => ['\\SimpleSAML\\Module\\core\\Auth\\Process\\AttributeCopy' => 'Copies a value'],
        ]);

        $this->assertArrayNotHasKey('copiedUid', $result->attributes);
    }


    public function testASkipAddReasonOverridesTheDefaultReasonWrittenWithTheOtherSpelling(): void
    {
        $result = $this->simulate(self::SP_FOUR, [
            'skip.add' => ['\\SimpleSAML\\Module\\core\\Auth\\Process\\Log' => 'Custom reason for Log'],
        ]);

        $log = array_values(array_filter(
            $result->skipped,
            static fn (SkippedFilter $s): bool => $s->filter->class === 'core:Log',
        ));
        $this->assertCount(1, $log);
        $this->assertSame('Custom reason for Log', $log[0]->reason);
    }


    public function testSkippedFiltersAreInTheTraceAtTheirPositionWithTheReason(): void
    {
        $result = $this->simulate(self::SP_FOUR);

        $this->assertSame(
            [
                [50, 'core:AttributeAdd', FilterStatus::Ran],
                [60, 'core:AttributeAdd', FilterStatus::Ran],
                [65, 'saml:SubjectID', FilterStatus::Ran],
                [80, 'core:AttributeAdd', FilterStatus::Ran],
                [80, 'core:AttributeAdd', FilterStatus::Ran],
                [85, 'consent:Consent', FilterStatus::Skipped],
                [87, 'core:Log', FilterStatus::Skipped],
                [88, 'core:AttributeAdd', FilterStatus::Ran],
                [89, 'core:AttributeCopy', FilterStatus::Ran],
                [90, DisplayNameFromParts::class, FilterStatus::Ran],
            ],
            array_map(
                static fn (TraceEntry $t): array => [$t->filter->priority, $t->filter->class, $t->status],
                $result->trace,
            ),
        );
        $consent = $this->traceAt($result, self::SP_FOUR, 85);
        $this->assertSame(FilterStatus::Skipped, $consent->status);
        $this->assertSame('Interactive: it redirects the user, so it cannot run in a simulation.', $consent->reason);
        $this->assertSame([], $consent->added);
        $this->assertSame([], $consent->changed);
        $this->assertSame([], $consent->removed);
        $this->assertSame($this->traceAt($result, self::IDP, 80)->attributes, $consent->attributes);
        $this->assertNull($this->traceAt($result, self::SP_FOUR, 88)->reason);
    }


    /**
     * @param array<string, mixed> $moduleConfig
     */
    private function simulateNamed(
        string $spEntityId,
        array $moduleConfig = [],
        ?bool $supportsName = null,
    ): ChainResult {
        $engine = new ChainEngine(
            Configuration::getInstance(),
            MetaDataStorageHandler::getMetadataHandler(),
            Configuration::loadFromArray($moduleConfig),
            $supportsName,
        );

        return $engine->run($spEntityId, self::USER);
    }


    /**
     * @return list<string>
     */
    private function nameMessages(ChainResult $result): array
    {
        return array_values(array_map(
            static fn (FilterError $e): string => $e->message,
            array_filter($result->errors, static fn (FilterError $e): bool => $e->stage === FilterError::NAME),
        ));
    }


    private function filterAt(ChainResult $result, string $origin, int $priority): FilterEntry
    {
        foreach ($result->filters as $filter) {
            if ($filter->origin === $origin && $filter->priority === $priority) {
                return $filter;
            }
        }

        $this->fail("No filter at $origin / $priority");
    }


    public function testFiltersWithoutNameOptionAreUnnamedAndShownAsClassPlusPriority(): void
    {
        $filter = $this->filterAt($this->simulateNamed(self::SP_TWO), 'authproc.idp', 50);

        $this->assertNull($filter->name);
        $this->assertSame('core:AttributeAdd (50)', $filter->label());
    }


    public function testANamesKeyLeftInTheModuleConfigIsIgnored(): void
    {
        $result = $this->simulateNamed(self::SP_TWO, ['names' => [
            'authproc.idp' => [50 => 'Everyone is a member', 51 => 'Ghost'],
            self::SP_ONE => [70 => 'Limit'],
            'https://typo.example.org/sp' => [70 => 'Gone'],
        ]]);

        $this->assertNull($this->filterAt($result, 'authproc.idp', 50)->name);
        $this->assertSame([], $this->nameMessages($result));
    }


    public function testWhenSupportedTheNameComesFromTheFiltersOwnConfig(): void
    {
        $result = $this->simulateNamed(self::SP_FIVE, [], true);

        $this->assertSame('Mark as reviewed', $this->filterAt($result, self::SP_FIVE, 61)->name);
        $this->assertNull($this->filterAt($result, 'authproc.idp', 50)->name);
        $this->assertSame([], $this->nameMessages($result));
    }


    public function testANameOptionWithoutSimpleSamlPhpSupportIsAnError(): void
    {
        $result = $this->simulateNamed(self::SP_FIVE, [], false);

        $filter = $this->filterAt($result, self::SP_FIVE, 61);
        $this->assertNull($filter->name);
        $this->assertSame(
            ["The filter " . self::SP_FIVE . " at priority 61 (core:AttributeAdd) has '%name', but this "
                . "SimpleSAMLphp does not support it: core:AttributeAdd would release it as an attribute."],
            $this->nameMessages($result),
        );
    }


    public function testSupportIsDetectedFromTheInstalledFilterClassByDefault(): void
    {
        $supported = method_exists(\SimpleSAML\Auth\ProcessingFilter::class, 'getFilterName');

        $result = $this->simulateNamed(self::SP_FIVE);

        $this->assertCount($supported ? 0 : 1, $this->nameMessages($result));
        $this->assertSame(
            $supported ? 'Mark as reviewed' : null,
            $this->filterAt($result, self::SP_FIVE, 61)->name,
        );
    }


    private function check(
        string $spEntityId,
        ?bool $supportsName = null,
        bool $require = false,
        ?Configuration $config = null,
    ): ChainCheck {
        $engine = new ChainEngine(
            $config ?? Configuration::getInstance(),
            MetaDataStorageHandler::getMetadataHandler(),
            Configuration::loadFromArray([]),
            $supportsName,
        );

        return $engine->check($spEntityId, $require);
    }


    public function testTheCheckReportsEveryLoadErrorOfAChainWithoutRunningIt(): void
    {
        $sp = 'https://sp-broken-load.example.org/sp';
        $check = $this->check($sp);

        $this->assertSame($sp, $check->spEntityId);
        $this->assertSame(
            [[71, FilterError::LOAD], [73, FilterError::LOAD]],
            array_map(static fn (FilterError $e): array => [$e->filter->priority, $e->stage], $check->errors),
        );
    }


    public function testTheCheckOfAHealthyChainHasNoErrorsOrWarnings(): void
    {
        $check = $this->check(self::SP_TWO, true);

        $this->assertSame([], $check->errors);
        $this->assertSame([], $check->warnings);
    }


    public function testTheCheckReportsAPreconditionThatDoesNotParseEvenIfNothingRunsIt(): void
    {
        $sp = 'https://sp-parse-error.example.org/sp';
        $check = $this->check($sp);

        $this->assertCount(1, $check->errors);
        $this->assertEquals(new FilterEntry($sp, 72, 'core:AttributeAdd'), $check->errors[0]->filter);
        $this->assertSame(FilterError::PRECONDITION, $check->errors[0]->stage);
    }


    public function testTheCheckNeverRunsAPrecondition(): void
    {
        $check = $this->check('https://sp-precondition-throws.example.org/sp');

        $this->assertSame([], $check->errors);
    }


    public function testTheCheckReportsANameTheInstalledSimpleSamlPhpDoesNotSupport(): void
    {
        $unsupported = $this->check(self::SP_FIVE, false);
        $this->assertCount(1, $unsupported->errors);
        $this->assertSame(FilterError::NAME, $unsupported->errors[0]->stage);
        $this->assertStringContainsString("has '%name'", $unsupported->errors[0]->message);
    }


    public function testUnnamedFiltersAreAnErrorOnlyWhenNamesAreRequired(): void
    {
        $this->assertSame([], $this->check(self::SP_ONE)->errors);

        $required = $this->check(self::SP_ONE, null, true);

        $this->assertSame(
            [
                ['authproc.idp', 50],
                [self::IDP, 60],
                [self::IDP, 65],
                [self::SP_ONE, 70],
                ['authproc.idp', 80],
                [self::IDP, 80],
                ['authproc.idp', 90],
            ],
            array_map(
                static fn (FilterError $e): array => [$e->filter->origin, $e->filter->priority],
                $required->errors,
            ),
        );
        $this->assertSame(FilterError::NAME, $required->errors[0]->stage);
        $this->assertSame(
            'The filter core:AttributeAdd (50) at authproc.idp has no name.',
            $required->errors[0]->message,
        );
    }


    public function testTwoFiltersWithTheSameNameInOneChainAreAWarning(): void
    {
        $check = $this->check(
            self::SP_FIVE,
            true,
            config: $this->namedIdpChain('Mark as reviewed', 'Mark as reviewed'),
        );

        $this->assertSame([], $check->errors);
        $this->assertSame(
            ["The name 'Mark as reviewed' is used by 3 filters: authproc.idp at priority 50, "
                . self::SP_FIVE . ' at priority 61, authproc.idp at priority 80.'],
            $check->warnings,
        );
    }


    public function testTheSameNameInDifferentChainsIsNotAWarning(): void
    {
        $check = $this->check(self::SP_TWO, true, config: $this->namedIdpChain('Mark as reviewed', 'Other'));

        $this->assertSame([], $check->warnings);
    }


    private function namedIdpChain(string $first, string $second): Configuration
    {
        return Configuration::loadFromArray([
            'authproc.idp' => [
                50 => ['class' => 'core:AttributeAdd', '%name' => $first, 'a' => ['b']],
                80 => ['class' => 'core:AttributeAdd', '%name' => $second, 'c' => ['d']],
            ],
        ]);
    }


    public function testTheCheckOfAnSpMissingFromTheMetadataIsAnError(): void
    {
        $this->expectException(UnknownEntityException::class);

        $this->check('https://typo.example.org/sp');
    }


    public function testCheckAllCoversEverySpInTheMetadata(): void
    {
        $engine = new ChainEngine(
            Configuration::getInstance(),
            MetaDataStorageHandler::getMetadataHandler(),
            Configuration::loadFromArray([]),
            true,
        );

        $checks = $engine->checkAll();

        $this->assertContains(
            'https://sp-broken-load.example.org/sp',
            array_map(static fn (ChainCheck $c): string => $c->spEntityId, $checks),
        );
        $this->assertCount(
            count(MetaDataStorageHandler::getMetadataHandler()->getList('saml20-sp-remote')),
            $checks,
        );
    }


    public function testTheCheckParsesThePreconditionOfASkipListedFilter(): void
    {
        $engine = new ChainEngine(
            Configuration::getInstance(),
            MetaDataStorageHandler::getMetadataHandler(),
            Configuration::loadFromArray(['skip.add' => ['core:AttributeAdd']]),
            true,
        );

        $check = $engine->check('https://sp-parse-error.example.org/sp');

        $this->assertSame(
            [[72, FilterError::PRECONDITION]],
            array_map(static fn (FilterError $e): array => [$e->filter->priority, $e->stage], $check->errors),
        );
    }


    /**
     * @param array<mixed> $filterConfig
     * @param array<string, mixed> $moduleConfig
     */
    private function runFilter(array $filterConfig, array $moduleConfig = []): ChainResult
    {
        $engine = new ChainEngine(
            Configuration::getInstance(),
            MetaDataStorageHandler::getMetadataHandler(),
            Configuration::loadFromArray($moduleConfig),
        );

        return $engine->runFilter(self::SP_ONE, $filterConfig, self::USER);
    }


    public function testASingleFilterRunsAloneOnTheGivenAttributes(): void
    {
        $result = $this->runFilter(['class' => 'core:AttributeAdd', 'marker' => ['added']]);

        $this->assertTrue($result->chainRan);
        $this->assertSame(['added'], $result->attributes['marker']);
        $this->assertSame(['student01'], $result->attributes['uid']);
        $this->assertCount(1, $result->trace);
        $this->assertSame(FilterStatus::Ran, $result->trace[0]->status);
        $this->assertSame('core:AttributeAdd', $result->trace[0]->filter->class);
        $this->assertSame(['marker' => ['added']], $result->trace[0]->added);
    }


    public function testFiltersSeeTheSpAndIdpAsInARealLogin(): void
    {
        $config = ['class' => 'saml:PairwiseID', 'identifyingAttribute' => 'uid', 'scopeAttribute' => 'scope'];
        $attributes = ['uid' => ['student01'], 'scope' => ['example.org']];
        $engine = new ChainEngine(
            Configuration::getInstance(),
            MetaDataStorageHandler::getMetadataHandler(),
            Configuration::loadFromArray([]),
        );

        $state = ['Attributes' => $attributes, 'core:SP' => self::SP_ONE, 'core:IdP' => 'saml2:' . self::IDP];
        (new PairwiseID($config, null))->process($state);

        $this->assertSame(
            $state['Attributes'],
            $engine->runFilter(self::SP_ONE, $config, $attributes)->attributes,
        );
    }


    public function testASingleFilterOfTheChainIsNotRunWithTheRestOfTheChain(): void
    {
        $result = $this->runFilter(['class' => 'core:AttributeAdd', 'marker' => ['added']]);

        $this->assertArrayNotHasKey('chainOrder', $result->attributes);
    }


    public function testASingleFilterHonoursThePrecondition(): void
    {
        $result = $this->runFilter([
            'class' => 'core:AttributeAdd',
            'marker' => ['added'],
            '%precondition' => 'return in_array("nobody", $attributes["uid"] ?? [], true);',
        ]);

        $this->assertSame(FilterStatus::PreconditionFalse, $result->trace[0]->status);
        $this->assertArrayNotHasKey('marker', $result->attributes);
    }


    public function testASingleFilterOnTheSkipListIsNotRun(): void
    {
        $result = $this->runFilter(['class' => 'consent:Consent', 'store' => 'consent:Cookie']);

        $this->assertSame(FilterStatus::Skipped, $result->trace[0]->status);
        $this->assertStringContainsString('Interactive', (string) $result->trace[0]->reason);
        $this->assertSame(self::USER, $result->attributes);
    }


    public function testASingleFilterThatCannotBeBuiltIsALoadError(): void
    {
        $result = $this->runFilter(['class' => 'nomodule:NoSuchFilter']);

        $this->assertFalse($result->chainRan);
        $this->assertCount(1, $result->errors);
        $this->assertSame(FilterError::LOAD, $result->errors[0]->stage);
        $this->assertStringContainsString('nomodule', $result->errors[0]->message);
    }


    public function testASingleFilterThatThrowsIsReportedWithTheAttributesItReceived(): void
    {
        $result = $this->runFilter(['class' => ThrowingFilter::class]);

        $this->assertSame(FilterStatus::Failed, $result->trace[0]->status);
        $this->assertSame(FilterError::RUN, $result->errors[0]->stage);
        $this->assertSame('The filter failed', $result->errors[0]->message);
        $this->assertSame(self::USER, $result->errors[0]->attributes);
    }


    public function testASingleFilterWithoutAClassIsALoadError(): void
    {
        $result = $this->runFilter(['marker' => ['added']]);

        $this->assertFalse($result->chainRan);
        $this->assertSame(FilterError::LOAD, $result->errors[0]->stage);
    }


    public function testASingleFilterOfAnUnknownSpIsAnError(): void
    {
        $engine = new ChainEngine(
            Configuration::getInstance(),
            MetaDataStorageHandler::getMetadataHandler(),
            Configuration::loadFromArray([]),
        );

        $this->expectException(UnknownEntityException::class);

        $engine->runFilter('https://typo.example.org/sp', ['class' => 'core:AttributeAdd'], self::USER);
    }


    public function testTheSentDiffTellsAddedChangedUnchangedAndRemovedAttributes(): void
    {
        $result = $this->simulate(self::SP_THREE);

        $diff = $result->sentDiff(self::USER);

        $byName = [];
        foreach ($diff->attributes as $row) {
            $byName[$row->name] = $row;
        }
        $this->assertSame('unchanged', $byName['uid']->status);
        $this->assertNull($byName['uid']->by);
        $this->assertSame('changed', $byName['mail']->status);
        $this->assertSame(['student01@example.org'], $byName['mail']->previous);
        $this->assertSame(['student01@alumni.example.org'], $byName['mail']->values);
        $this->assertSame(55, $byName['mail']->by?->priority);
        $this->assertSame('added', $byName['tag']->status);
        $this->assertSame(86, $byName['tag']->by?->priority);
        $this->assertArrayNotHasKey('givenName', $byName);

        $this->assertCount(1, $diff->removed);
        $this->assertSame(99, $diff->removed[0]->filter->priority);
        $names = array_keys($diff->removed[0]->attributes);
        sort($names);
        $this->assertSame(
            ['displayName', 'eduPersonAffiliation', 'givenName', 'schacHomeOrganization', 'sn', self::SUBJECT_ID],
            $names,
        );
        $this->assertSame(['Ana'], $diff->removed[0]->attributes['givenName']);
    }


    public function testAStepThatSetsANameIdRecordsItAndTheResultKeepsItsProducer(): void
    {
        $result = $this->simulate(self::SP_IDENTIFIERS);

        $set = $this->traceAt($result, self::SP_IDENTIFIERS, 72)->nameIds;
        $this->assertSame([self::PERSISTENT], array_keys($set));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $set[self::PERSISTENT]);
        $this->assertSame([], $this->traceAt($result, self::SP_IDENTIFIERS, 73)->nameIds);
        $this->assertSame([], $this->traceAt($result, self::SP_IDENTIFIERS, 70)->nameIds);
        $this->assertSame($set, $result->nameIds);
        $this->assertSame(72, $result->nameIdProducer(self::PERSISTENT)?->priority);
        $this->assertNull($result->nameIdProducer(self::TRANSIENT));
    }


    public function testANameIdAReproducibleStepTakesFromAnExampleValueIsAnExample(): void
    {
        $sp = 'https://sp-random-nameid.example.org/sp';
        $result = $this->simulate($sp, self::randomConfig());

        $this->assertSame((array) $result->attributes['loginToken'], [$result->nameIds[self::PERSISTENT]]);
        $this->assertNull($this->traceAt($result, $sp, 71)->unreproducible);
        $this->assertFalse(NameId::reproducible($result, self::PERSISTENT));
        $this->assertSame(self::RANDOM_REASON, $result->nameIdExample(self::PERSISTENT));
        $this->assertNull($this->simulate(self::SP_IDENTIFIERS)->nameIdExample(self::PERSISTENT));
    }


    public function testAChainThatSetsNoNameIdLeavesTheResultWithout(): void
    {
        $result = $this->simulate(self::SP_ONE);

        $this->assertSame([], $result->nameIds);
        foreach ($result->trace as $entry) {
            $this->assertSame([], $entry->nameIds);
        }
    }
}
