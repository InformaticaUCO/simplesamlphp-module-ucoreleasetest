<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

/**
 * What loading the chain of one SP found, without running it.
 */
final readonly class ChainCheck
{
    /**
     * @param list<\SimpleSAML\Module\ucoreleasetest\Engine\FilterError> $errors Load, precondition and name errors
     * @param list<string> $warnings Problems that do not fail the check
     */
    public function __construct(
        public string $spEntityId,
        public array $errors = [],
        public array $warnings = [],
    ) {
    }
}
