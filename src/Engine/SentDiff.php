<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

use function array_filter;
use function array_map;
use function array_sum;
use function count;

/**
 * What the SP receives compared with what the user entered.
 */
final readonly class SentDiff
{
    /**
     * @param list<\SimpleSAML\Module\ucoreleasetest\Engine\SentAttribute> $attributes The released attributes
     * @param list<\SimpleSAML\Module\ucoreleasetest\Engine\RemovedAttributes> $removed Attributes that existed at
     *     some point and are not released, grouped by the filter that removed them, in run order
     */
    public function __construct(
        public array $attributes,
        public array $removed,
    ) {
    }


    /**
     * The number of released attributes with the status.
     */
    public function count(string $status): int
    {
        return count(array_filter(
            $this->attributes,
            static fn (SentAttribute $attribute): bool => $attribute->status === $status,
        ));
    }


    public function removedCount(): int
    {
        return array_sum(array_map(
            static fn (RemovedAttributes $group): int => count($group->attributes),
            $this->removed,
        ));
    }
}
