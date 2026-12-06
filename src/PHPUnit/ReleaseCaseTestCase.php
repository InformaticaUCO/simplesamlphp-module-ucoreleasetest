<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\PHPUnit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\Configuration;
use SimpleSAML\Metadata\MetaDataStorageHandler;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseFile;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseRunner;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\ReleaseCase;

use function implode;
use function trigger_error;

use const E_USER_WARNING;

/**
 * Runs an installation's release cases as PHPUnit tests, one per case. Extend it and say where things are.
 */
abstract class ReleaseCaseTestCase extends TestCase
{
    /**
     * The directory with the installation's `config.php`.
     */
    abstract protected static function configDirectory(): string;


    /**
     * The directory with the installation's flat-file metadata.
     */
    abstract protected static function metadataDirectory(): string;


    /**
     * A case file, or a directory searched for `.yaml` and `.yml` files.
     */
    abstract protected static function casesPath(): string;


    /**
     * Whether a filter without a name fails the load check. Override it to require names.
     */
    protected static function requireNames(): bool
    {
        return false;
    }


    /**
     * @return iterable<string, array{\SimpleSAML\Module\ucoreleasetest\ReleaseCase\ReleaseCase}>
     */
    public static function releaseCases(): iterable
    {
        foreach (CaseFile::casesIn(static::casesPath()) as $case) {
            yield $case->label() => [$case];
        }
    }


    #[DataProvider('releaseCases')]
    public function testReleaseCase(ReleaseCase $case): void
    {
        $result = CaseRunner::forInstallation(static::configDirectory(), static::metadataDirectory())->run($case);

        $this->assertTrue($result->passed(), $result->failureMessage());
    }


    /**
     * Builds the chain of every SP in the metadata, with or without cases. Warnings are raised as user warnings.
     */
    public function testLoadCheck(): void
    {
        $check = CaseRunner::forInstallation(static::configDirectory(), static::metadataDirectory())
            ->loadCheck(static::requireNames());

        foreach ($check->warnings as $warning) {
            trigger_error($warning, E_USER_WARNING);
        }
        $this->assertTrue($check->passed(), implode("\n", $check->errors));
    }


    protected function tearDown(): void
    {
        Configuration::clearInternalState();
        MetaDataStorageHandler::clearInternalState();
    }
}
