<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Fixtures;

use SimpleSAML\Auth\ProcessingFilter;

use function bin2hex;
use function random_bytes;

/**
 * An installation's own filter whose value is different on every login.
 */
final class RandomLoginToken extends ProcessingFilter
{
    /** @param array{Attributes: array<string, list<string>>} $state */
    public function process(array &$state): void
    {
        $state['Attributes']['loginToken'] = [bin2hex(random_bytes(8))];
    }
}
