<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

use function array_reverse;
use function in_array;

final readonly class ChainResult
{
    /**
     * @param array<string, mixed> $attributes The attributes released to the SP
     * @param list<\SimpleSAML\Module\ucoreleasetest\Engine\FilterEntry> $filters The chain, in the order it runs
     * @param list<\SimpleSAML\Module\ucoreleasetest\Engine\TraceEntry> $trace One entry per filter, same order
     * @param list<\SimpleSAML\Module\ucoreleasetest\Engine\FilterError> $errors
     * @param bool $chainRan False when load errors kept the chain from running
     */
    public function __construct(
        public array $attributes,
        public array $filters,
        public array $trace = [],
        public array $errors = [],
        public bool $chainRan = true,
    ) {
    }


    /**
     * The filter that last added or changed a released value, or null when the value is not released
     * or came with the user's attributes.
     */
    public function producedBy(string $attribute, mixed $value): ?FilterEntry
    {
        if (!in_array($value, (array) ($this->attributes[$attribute] ?? []), true)) {
            return null;
        }
        foreach (array_reverse($this->trace) as $entry) {
            if ($entry->produced($attribute, $value)) {
                return $entry->filter;
            }
        }

        return null;
    }
}
