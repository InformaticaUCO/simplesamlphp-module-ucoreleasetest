<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\RulesView;

/**
 * Turns the raw configuration of one filter class into plain language. Never builds the filter.
 */
interface FilterRenderer
{
    /**
     * Null when the configuration is not one the filter would accept.
     *
     * @param array<mixed> $config The filter's authproc entry
     * @return list<\SimpleSAML\Module\ucoreleasetest\RulesView\Sentence>|null
     */
    public function render(array $config): ?array;
}
