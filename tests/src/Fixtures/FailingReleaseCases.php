<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Fixtures;

use SimpleSAML\Module\ucoreleasetest\PHPUnit\ReleaseCaseTestCase;

/**
 * An admin's test class over cases that fail. Not named *Test, so the suite does not run it.
 */
final class FailingReleaseCases extends ReleaseCaseTestCase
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
        return __DIR__ . '/../../fixtures/cases/failing';
    }
}
