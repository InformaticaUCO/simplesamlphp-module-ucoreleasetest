<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

use function array_intersect_key;
use function array_key_exists;
use function array_keys;
use function array_reverse;
use function array_values;
use function end;
use function in_array;
use function is_string;
use function ksort;
use function str_contains;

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
     * @param array<string, string> $nameIds The NameID values the chain left in the state, by format
     */
    public function __construct(
        public array $attributes,
        public array $filters,
        public array $trace = [],
        public array $errors = [],
        public bool $chainRan = true,
        public array $skipped = [],
        public array $authorizations = [],
        public array $nameIds = [],
    ) {
    }


    /**
     * The filter that last set or changed the NameID of the format, or null when none did.
     */
    public function nameIdProducer(string $format): ?FilterEntry
    {
        return $this->nameIdStep($format)?->filter;
    }


    /**
     * The trace entry of the filter that last set or changed the NameID of the format, or null when none did.
     */
    public function nameIdStep(string $format): ?TraceEntry
    {
        if (!array_key_exists($format, $this->nameIds)) {
            return null;
        }
        foreach (array_reverse($this->trace) as $entry) {
            if (array_key_exists($format, $entry->nameIds)) {
                return $entry;
            }
        }

        return null;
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


    /**
     * Why the NameID the chain left for the format is only an example, or null when a real login sends the same
     * value: a non-reproducible step set it, or the step that set it took an example attribute value.
     */
    public function nameIdExample(string $format): ?string
    {
        return array_key_exists($format, $this->nameIds) ? $this->examples()[1][$format] ?? null : null;
    }


    /**
     * Why each attribute's value is only an example: a non-reproducible step set it, or a later step changed it
     * or carried its value into another attribute (rename or copy). The same for each NameID, by format.
     *
     * @return array{array<string, string>, array<string, string|null>} By attribute, and by NameID format
     */
    private function examples(): array
    {
        $examples = [];
        $nameIds = [];
        $before = [];
        foreach ($this->trace as $entry) {
            if ($entry->status === FilterStatus::Ran) {
                $exampleValues = [];
                foreach ($examples as $name => $reason) {
                    foreach ((array) ($before[$name] ?? []) as $value) {
                        if (is_string($value) && $value !== '') {
                            $exampleValues[$value] ??= $reason;
                        }
                    }
                }
                foreach (array_keys($entry->added + $entry->changed) as $name) {
                    $name = (string) $name;
                    $reason = $entry->unreproducible ?? $examples[$name]
                        ?? self::copiedFrom((array) ($entry->attributes[$name] ?? []), $exampleValues);
                    if ($reason !== null) {
                        $examples[$name] = $reason;
                    }
                }
                foreach ($entry->nameIds as $format => $value) {
                    $nameIds[$format] = $entry->unreproducible ?? self::copiedFrom([$value], $exampleValues);
                }
            }
            $examples = array_intersect_key($examples, $entry->attributes);
            $before = $entry->attributes;
        }

        return [$examples, $nameIds];
    }


    /**
     * @param array<mixed> $values
     * @param array<string, string> $exampleValues Reason by example value
     */
    private static function copiedFrom(array $values, array $exampleValues): ?string
    {
        foreach ($values as $value) {
            if (!is_string($value)) {
                continue;
            }
            foreach ($exampleValues as $example => $reason) {
                if (str_contains($value, (string) $example)) {
                    return $reason;
                }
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
        [$examples] = $this->examples();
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
            $attributes[] = new SentAttribute(
                $name,
                $status,
                $values,
                $status === SentAttribute::CHANGED ? $previous : [],
                $status === SentAttribute::UNCHANGED || $touching === [] ? null : end($touching),
                $status === SentAttribute::UNCHANGED ? null : $examples[$name] ?? null,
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
