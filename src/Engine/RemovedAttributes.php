<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

/**
 * The attributes one filter took out of the chain.
 */
final readonly class RemovedAttributes
{
    /**
     * @param array<string, list<mixed>> $attributes Each attribute with the values it had when removed
     */
    public function __construct(
        public FilterEntry $filter,
        public array $attributes,
    ) {
    }
}
