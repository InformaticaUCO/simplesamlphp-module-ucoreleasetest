<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

/**
 * A filter of the chain with its configuration as written, not run.
 */
final readonly class DescribedFilter
{
    /**
     * @param array<mixed> $config The filter's authproc entry, secrets included
     * @param string|null $skipReason Why a simulation leaves the filter out; such a filter is not loaded
     * @param string|null $loadError The error SimpleSAMLphp gives when it builds the filter
     */
    public function __construct(
        public FilterEntry $filter,
        public array $config,
        public ?string $skipReason = null,
        public ?string $loadError = null,
        public ?LimitSource $limit = null,
    ) {
    }
}
