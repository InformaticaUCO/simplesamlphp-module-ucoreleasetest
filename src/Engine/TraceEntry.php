<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

use function in_array;

/**
 * What one filter did to the attributes.
 */
final readonly class TraceEntry
{
    /**
     * @param array<string, mixed> $attributes The attributes after this filter
     * @param array<string, list<mixed>> $added Values the filter added, per attribute
     * @param array<string, list<array{from: mixed, to: mixed}>> $changed Values it replaced, per attribute
     * @param array<string, list<mixed>> $removed Values it removed, per attribute
     * @param string|null $reason Why the filter was skipped
     * @param string|null $unreproducible Why a real login would not give the same output, when it would not
     * @param array<string, string> $nameIds The NameID values the filter set or changed, by format
     */
    public function __construct(
        public FilterEntry $filter,
        public FilterStatus $status,
        public array $attributes,
        public array $added = [],
        public array $changed = [],
        public array $removed = [],
        public ?string $reason = null,
        public ?LimitSource $limit = null,
        public ?string $unreproducible = null,
        public array $nameIds = [],
    ) {
    }


    /**
     * Whether this filter's output holds the value: added it, or changed another value into it.
     */
    public function produced(string $attribute, mixed $value): bool
    {
        if (in_array($value, $this->added[$attribute] ?? [], true)) {
            return true;
        }
        foreach ($this->changed[$attribute] ?? [] as $change) {
            if ($change['to'] === $value) {
                return true;
            }
        }

        return false;
    }


    /**
     * Whether this filter added, changed or removed a value of the attribute.
     */
    public function touched(string $attribute): bool
    {
        return ($this->added[$attribute] ?? []) !== []
            || ($this->changed[$attribute] ?? []) !== []
            || ($this->removed[$attribute] ?? []) !== [];
    }
}
