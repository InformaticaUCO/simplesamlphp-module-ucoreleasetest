<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Fixtures;

use SimpleSAML\Auth\ProcessingFilter;

/**
 * An installation's own filter, referenced with ::class from the fixture config.php.
 */
final class DisplayNameFromParts extends ProcessingFilter
{
    /** @param array{Attributes: array<string, list<string>>} $state */
    public function process(array &$state): void
    {
        $attributes = $state['Attributes'];
        if (isset($attributes['givenName'][0], $attributes['sn'][0])) {
            $state['Attributes']['displayName'] = [$attributes['givenName'][0] . ' ' . $attributes['sn'][0]];
        }
    }
}
