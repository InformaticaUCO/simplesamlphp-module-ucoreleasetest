<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\ReleaseCase;

use SimpleSAML\Module\ucoreleasetest\PHPUnit\ReleaseCaseTestCase;

/**
 * The base class as an admin uses it: each passing fixture case is a test of this suite.
 */
final class FixtureReleaseCasesTest extends ReleaseCaseTestCase
{
    protected static function configDirectory(): string
    {
        return __DIR__ . '/../../fixtures/installation/config';
    }


    protected static function metadataDirectory(): string
    {
        return __DIR__ . '/../../fixtures/installation/metadata';
    }


    protected static function casesPath(): string
    {
        return __DIR__ . '/../../fixtures/cases/passing';
    }
}
