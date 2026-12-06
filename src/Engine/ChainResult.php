<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

final readonly class ChainResult
{
    /**
     * @param array<string, mixed> $attributes The attributes released to the SP
     * @param list<\SimpleSAML\Module\ucoreleasetest\Engine\FilterEntry> $filters The chain, in the order it runs
     */
    public function __construct(
        public array $attributes,
        public array $filters,
    ) {
    }
}
