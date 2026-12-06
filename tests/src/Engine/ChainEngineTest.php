<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Engine;

use PHPUnit\Framework\TestCase;
use SimpleSAML\Configuration;
use SimpleSAML\Metadata\MetaDataStorageHandler;
use SimpleSAML\Module\ucoreleasetest\Engine\ChainEngine;
use SimpleSAML\Module\ucoreleasetest\Engine\ChainResult;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterEntry;
use SimpleSAML\Module\ucoreleasetest\Engine\SkipList;
use SimpleSAML\Module\ucoreleasetest\Engine\SkippedFilter;
use SimpleSAML\Module\ucoreleasetest\Engine\UnknownEntityException;
use SimpleSAML\Test\Module\ucoreleasetest\Fixtures\DisplayNameFromParts;

final class ChainEngineTest extends TestCase
{
    private const string INSTALLATION = __DIR__ . '/../../fixtures/installation';

    private const string IDP = 'https://idp.example.org/saml2/idp/metadata.php';

    private const string SP_ONE = 'https://sp-one.example.org/sp';

    private const string SP_TWO = 'https://sp-two.example.org/sp';

    private const string SP_THREE = 'https://sp-three.example.org/sp';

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


    public function testAConsentFilterInTheChainIsSkippedAndTheSimulationCompletes(): void
    {
        $result = $this->simulate(self::SP_THREE);

        $this->assertSame(['added'], $result->attributes['marker']);
        $this->assertEquals(
            [new SkippedFilter(
                new FilterEntry(self::SP_THREE, 85, 'consent:Consent'),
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
        $result = $this->simulate(self::SP_THREE);

        $this->assertSame(
            [self::SP_THREE . '/88'],
            array_values(array_map(
                static fn (FilterEntry $f): string => $f->origin . '/' . $f->priority,
                array_filter($result->filters, static fn (FilterEntry $f): bool => $f->origin === self::SP_THREE),
            )),
        );
        $this->assertContains('core:Log', array_map(static fn (SkippedFilter $s): string => $s->filter->class, $result->skipped));
    }


    public function testTheConfigurationCanAddSkippedClassesWithAReason(): void
    {
        $result = $this->simulate(self::SP_THREE, ['skip.add' => ['core:AttributeAdd' => 'Adds a made-up marker']]);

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
        $result = $this->simulate(self::SP_THREE, ['skip' => ['consent:Consent', 'core:Log', 'core:AttributeAdd']]);

        $this->assertSame(
            [SkipList::CONFIGURED_REASON],
            array_values(array_unique(array_map(static fn (SkippedFilter $s): string => $s->reason, $result->skipped))),
        );
        $this->assertArrayNotHasKey('marker', $result->attributes);
    }
}
