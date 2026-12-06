<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Fixtures;

use SimpleSAML\Module\ucoreleasetest\PHPUnit\ReleaseCaseTestCase;

/**
 * An admin's test class over the duplicate-names fixture. Not named *Test, so the suite does not run it.
 */
final class DuplicateNamesReleaseCases extends ReleaseCaseTestCase
{
    protected static function configDirectory(): string
    {
        return __DIR__ . '/../../fixtures/duplicate-names/config';
    }


    protected static function metadataDirectory(): string
    {
        return __DIR__ . '/../../fixtures/clean/metadata';
    }


    protected static function casesPath(): string
    {
        return __DIR__ . '/../../fixtures/cases/passing';
    }
}
