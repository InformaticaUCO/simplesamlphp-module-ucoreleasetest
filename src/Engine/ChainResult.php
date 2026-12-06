<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

use function array_key_exists;
use function array_reverse;
use function array_values;
use function end;
use function in_array;
use function ksort;

final readonly class ChainResult
{
    /**
     * @param array<string, mixed> $attributes The attributes released to the SP
     * @param list<\SimpleSAML\Module\ucoreleasetest\Engine\FilterEntry> $filters The chain, in the order it runs
     * @param list<\SimpleSAML\Module\ucoreleasetest\Engine\TraceEntry> $trace One entry per filter, skipped
     *     ones included, in run order up to the filter that failed
     * @param list<\SimpleSAML\Module\ucoreleasetest\Engine\FilterError> $errors Failures and filter name problems
     * @param bool $chainRan False when load errors kept the chain from running
     * @param list<\SimpleSAML\Module\ucoreleasetest\Engine\SkippedFilter> $skipped Filters left out, with the reason
     * @param list<\SimpleSAML\Module\ucoreleasetest\Engine\AuthorizeCheck> $authorizations The chain's
     *     authorize:Authorize filters, in run order
     */
    public function __construct(
        public array $attributes,
        public array $filters,
        public array $trace = [],
        public array $errors = [],
        public bool $chainRan = true,
        public array $skipped = [],
        public array $authorizations = [],
    ) {
    }


    /**
     * Whether an authorize:Authorize filter denied access, so the login would stop there.
     */
    public function denied(): bool
    {
        foreach ($this->trace as $entry) {
            if ($entry->status === FilterStatus::Denied) {
                return true;
            }
        }

        return false;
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


    /**
     * The filters that added, changed or removed a value of the attribute, in run order.
     *
     * @return list<\SimpleSAML\Module\ucoreleasetest\Engine\FilterEntry>
     */
    public function touching(string $attribute): array
    {
        $filters = [];
        foreach ($this->trace as $entry) {
            if ($entry->touched($attribute)) {
                $filters[] = $entry->filter;
            }
        }

        return $filters;
    }


    private function lastTouch(string $attribute): ?TraceEntry
    {
        foreach (array_reverse($this->trace) as $entry) {
            if ($entry->touched($attribute)) {
                return $entry;
            }
        }

        return null;
    }


    /**
     * The released attributes against the entered ones, and what each filter took out, read from the trace.
     *
     * @param array<string, mixed> $entered The attributes the simulation started from
     */
    public function sentDiff(array $entered): SentDiff
    {
        $attributes = [];
        foreach ($this->attributes as $name => $values) {
            $name = (string) $name;
            $values = array_values((array) $values);
            $previous = array_values((array) ($entered[$name] ?? []));
            $status = match (true) {
                !array_key_exists($name, $entered) => SentAttribute::ADDED,
                $previous === $values => SentAttribute::UNCHANGED,
                default => SentAttribute::CHANGED,
            };
            $touching = $this->touching($name);
            $last = $status === SentAttribute::UNCHANGED ? null : $this->lastTouch($name);
            $attributes[] = new SentAttribute(
                $name,
                $status,
                $values,
                $status === SentAttribute::CHANGED ? $previous : [],
                $status === SentAttribute::UNCHANGED || $touching === [] ? null : end($touching),
                $last?->unreproducible,
            );
        }

        // The last filter that emptied each attribute, unless a later one put it back and it is released
        $lastRemoval = [];
        foreach ($this->trace as $index => $entry) {
            foreach ($entry->removed as $name => $values) {
                if (($entry->attributes[$name] ?? []) === []) {
                    $lastRemoval[$name] = [$index, $values];
                }
            }
        }
        $groups = [];
        foreach ($lastRemoval as $name => [$index, $values]) {
            if (!array_key_exists($name, $this->attributes)) {
                $groups[$index][$name] = $values;
            }
        }
        ksort($groups);
        $removed = [];
        foreach ($groups as $index => $gone) {
            $removed[] = new RemovedAttributes($this->trace[$index]->filter, $gone);
        }

        return new SentDiff($attributes, $removed);
    }
}
