<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Fixtures;

use RuntimeException;
use SimpleSAML\Auth\ProcessingFilter;

final class ThrowingFilter extends ProcessingFilter
{
    /** @param array<string, mixed> $state */
    public function process(array &$state): void
    {
        throw new RuntimeException('The filter failed');
    }
}
