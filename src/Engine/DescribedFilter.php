<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

/**
 * A filter of the chain with its configuration as written, neither built nor run.
 */
final readonly class DescribedFilter
{
    /**
     * @param array<mixed> $config The filter's authproc entry, secrets included
     */
    public function __construct(
        public FilterEntry $filter,
        public array $config,
    ) {
    }
}
