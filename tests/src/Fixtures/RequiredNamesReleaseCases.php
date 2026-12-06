<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Fixtures;

use SimpleSAML\Module\ucoreleasetest\PHPUnit\ReleaseCaseTestCase;

/**
 * An admin's test class over the clean fixture. Not named *Test, so the suite does not run it.
 */
final class RequiredNamesReleaseCases extends ReleaseCaseTestCase
{
    protected static function requireNames(): bool
    {
        return true;
    }


    protected static function configDirectory(): string
    {
        return __DIR__ . '/../../fixtures/clean/config';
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
