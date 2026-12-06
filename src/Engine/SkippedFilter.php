<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

/**
 * A filter left out of the simulated chain, with the reason.
 */
final readonly class SkippedFilter
{
    public function __construct(
        public FilterEntry $filter,
        public string $reason,
    ) {
    }
}
