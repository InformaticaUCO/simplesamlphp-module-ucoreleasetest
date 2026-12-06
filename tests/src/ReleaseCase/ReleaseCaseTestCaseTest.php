<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\ReleaseCase;

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;
use SimpleSAML\Auth\ProcessingFilter;
use SimpleSAML\Configuration;
use SimpleSAML\Metadata\MetaDataStorageHandler;
use SimpleSAML\Test\Module\ucoreleasetest\Fixtures\DuplicateNamesReleaseCases;
use SimpleSAML\Test\Module\ucoreleasetest\Fixtures\FailingReleaseCases;
use SimpleSAML\Test\Module\ucoreleasetest\Fixtures\RequiredNamesReleaseCases;

use function array_keys;
use function iterator_to_array;
use function method_exists;
use function restore_error_handler;
use function set_error_handler;

use const E_USER_WARNING;

final class ReleaseCaseTestCaseTest extends TestCase
{
    private const string SP_ONE = 'https://sp-one.example.org/sp';


    protected function tearDown(): void
    {
        Configuration::clearInternalState();
        MetaDataStorageHandler::clearInternalState();
    }


    public function testTheDataProviderGivesOneTestPerCaseNamedAfterFileSpAndCase(): void
    {
        $this->assertSame(
            [
                'different.yaml > ' . self::SP_ONE . ' > expects another mail',
                'extra.yaml > ' . self::SP_ONE . ' > does not expect chainOrder',
                'missing.yaml > ' . self::SP_ONE . ' > expects an attribute the SP does not get',
            ],
            array_keys(iterator_to_array(FailingReleaseCases::releaseCases())),
        );
    }


    public function testAFailingCaseFailsWithTheAttributeDiff(): void
    {
        $cases = iterator_to_array(FailingReleaseCases::releaseCases());
        $case = $cases['different.yaml > ' . self::SP_ONE . ' > expects another mail'][0];

        try {
            (new FailingReleaseCases('testReleaseCase'))->testReleaseCase($case);
        } catch (AssertionFailedError $e) {
            $this->assertStringContainsString(
                "different.yaml > " . self::SP_ONE . " > expects another mail\n"
                . '  different: mail: expected ["other@example.org"], released ["student01@example.org"]',
                $e->getMessage(),
            );

            return;
        }
        $this->fail('The case passed');
    }


    public function testTheLoadCheckFailsWhenAnSpWithoutCasesHasABrokenChain(): void
    {
        try {
            (new FailingReleaseCases('testLoadCheck'))->testLoadCheck();
        } catch (AssertionFailedError $e) {
            $this->assertStringContainsString(
                'load core:AttributeConditionalAdd (71) at https://sp-broken-load.example.org/sp: ',
                $e->getMessage(),
            );

            return;
        }
        $this->fail('The load check passed');
    }


    public function testTheLoadCheckPassesOnAHealthyInstallation(): void
    {
        (new FixtureReleaseCasesTest('testLoadCheck'))->testLoadCheck();

        $this->addToAssertionCount(1);
    }


    public function testTheLoadCheckFailsOnUnnamedFiltersOnlyWhenTheClassRequiresNames(): void
    {
        try {
            (new RequiredNamesReleaseCases('testLoadCheck'))->testLoadCheck();
        } catch (AssertionFailedError $e) {
            $this->assertStringContainsString('has no name.', $e->getMessage());

            return;
        }
        $this->fail('The load check passed');
    }


    public function testDuplicateNamesAreRaisedAsWarningsWithoutFailing(): void
    {
        if (!method_exists(ProcessingFilter::class, 'getFilterName')) {
            $this->markTestSkipped('This SimpleSAMLphp does not support %name.');
        }

        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        }, E_USER_WARNING);
        try {
            (new DuplicateNamesReleaseCases('testLoadCheck'))->testLoadCheck();
        } finally {
            restore_error_handler();
        }

        $this->assertSame(
            ["The name 'Everyone is a member' is used by 2 filters: authproc.idp at priority 50, "
                . 'authproc.idp at priority 80.'],
            $warnings,
        );
    }
}
