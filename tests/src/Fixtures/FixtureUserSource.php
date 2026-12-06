<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Fixtures;

use SimpleSAML\Auth\Source;

/**
 * Logs in whoever the test sets, with no form: the IdP of a differential test authenticates through it.
 */
final class FixtureUserSource extends Source
{
    /** @var array<string, mixed> */
    public static array $attributes = [];


    /** @param array<string, mixed> $state */
    public function authenticate(array &$state): void
    {
        $state['Attributes'] = self::$attributes;
    }
}
