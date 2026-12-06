<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Engine;

use PHPUnit\Framework\TestCase;
use SimpleSAML\Configuration;
use SimpleSAML\Metadata\MetaDataStorageHandler;
use SimpleSAML\Module\ucoreleasetest\Engine\ChainEngine;
use SimpleSAML\Module\ucoreleasetest\Engine\DescribedFilter;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterEntry;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterError;
use SimpleSAML\Module\ucoreleasetest\Engine\NameSource;
use SimpleSAML\Module\ucoreleasetest\Engine\SkipList;
use SimpleSAML\Module\ucoreleasetest\Engine\UnknownEntityException;
use SimpleSAML\Test\Module\ucoreleasetest\Fixtures\DisplayNameFromParts;
use SimpleSAML\Test\Module\ucoreleasetest\Fixtures\ThrowingFilter;

final class ChainDescribeTest extends TestCase
{
    private const string INSTALLATION = __DIR__ . '/../../fixtures/installation';

    private const string IDP = 'https://idp.example.org/saml2/idp/metadata.php';

    private const string SP_TWO = 'https://sp-two.example.org/sp';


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
    private function engine(array $moduleConfig = []): ChainEngine
    {
        return new ChainEngine(
            Configuration::getInstance(),
            MetaDataStorageHandler::getMetadataHandler(),
            Configuration::loadFromArray($moduleConfig),
            false,
        );
    }


    public function testWithoutAnSpItDescribesTheConfigAndIdpFiltersInRunOrder(): void
    {
        $description = $this->engine()->describe(null);

        $this->assertSame(self::IDP, $description->idpEntityId);
        $this->assertEquals(
            [
                new FilterEntry('authproc.idp', 50, 'core:AttributeAdd'),
                new FilterEntry(self::IDP, 60, 'core:AttributeAdd'),
                new FilterEntry(self::IDP, 65, 'saml:SubjectID'),
                new FilterEntry('authproc.idp', 80, 'core:AttributeAdd'),
                new FilterEntry(self::IDP, 80, 'core:AttributeAdd'),
                new FilterEntry('authproc.idp', 90, DisplayNameFromParts::class),
            ],
            array_map(static fn (DescribedFilter $f): FilterEntry => $f->filter, $description->filters),
        );
    }


    public function testWithAnSpItAddsThatSpsFiltersWithTheirRawConfiguration(): void
    {
        $description = $this->engine()->describe(self::SP_TWO);

        $this->assertCount(8, $description->filters);
        $this->assertEquals(
            new DescribedFilter(
                new FilterEntry(self::SP_TWO, 95, 'core:AttributeAdd'),
                [
                    'class' => 'core:AttributeAdd',
                    '%precondition' => 'return in_array("staff", $attributes["eduPersonAffiliation"] ?? [], true);',
                    'staffOnly' => ['yes'],
                ],
            ),
            $description->filters[7],
        );
    }


    public function testFiltersAreNotBuiltSoOnesThatWouldFailAreStillDescribed(): void
    {
        $sp = 'https://sp-throws.example.org/sp';

        $description = $this->engine()->describe('https://sp-broken-load.example.org/sp');
        $throwing = $this->engine()->describe($sp);

        $this->assertCount(9, $description->filters);
        $this->assertEquals(
            new DescribedFilter(new FilterEntry($sp, 72, ThrowingFilter::class), ['class' => ThrowingFilter::class]),
            $throwing->filters[4],
        );
    }


    public function testNamesAndNameErrorsComeFromTheModuleConfig(): void
    {
        $description = $this->engine([
            'names' => [
                'authproc.idp' => [50 => 'Everyone is a member', 51 => 'Gone'],
            ],
        ])->describe(null);

        $this->assertEquals(
            new FilterEntry('authproc.idp', 50, 'core:AttributeAdd', 'Everyone is a member', NameSource::Config),
            $description->filters[0]->filter,
        );
        $this->assertCount(1, $description->errors);
        $this->assertSame(FilterError::NAME, $description->errors[0]->stage);
    }


    public function testAnSpMissingFromTheMetadataIsAnError(): void
    {
        $this->expectException(UnknownEntityException::class);

        $this->engine()->describe('https://typo.example.org/sp');
    }


    public function testDescribeReportsFiltersThatFailToLoadWithTheirError(): void
    {
        $description = $this->engine()->describe('https://sp-broken-load.example.org/sp');

        $byPriority = [];
        foreach ($description->filters as $described) {
            $byPriority[$described->filter->priority] = $described;
        }
        $this->assertNotNull($byPriority[71]->loadError);
        $this->assertNull($byPriority[72]->loadError);
        $this->assertNotNull($byPriority[73]->loadError);
        $this->assertStringContainsString('nomodule', $byPriority[73]->loadError);
    }


    public function testDescribeMarksSkippedFiltersWithTheReasonAndDoesNotLoadThem(): void
    {
        $description = $this->engine()->describe('https://sp-four.example.org/sp');

        $reasons = [];
        foreach ($description->filters as $described) {
            $reasons[$described->filter->priority] = $described->skipReason;
            $this->assertNull($described->loadError);
        }
        $this->assertSame(SkipList::DEFAULTS['consent:Consent'], $reasons[85]);
        $this->assertSame(SkipList::DEFAULTS['core:Log'], $reasons[87]);
        $this->assertNull($reasons[88]);
    }


    public function testListsTheServiceProvidersToPickFrom(): void
    {
        $sps = $this->engine()->serviceProviders();

        $this->assertContains(self::SP_TWO, $sps);
        $this->assertContains('https://sp-five.example.org/sp', $sps);
        $this->assertNotContains(self::IDP, $sps);
    }
}
