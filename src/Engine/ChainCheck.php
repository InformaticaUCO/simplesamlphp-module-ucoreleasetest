<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

/**
 * What loading the chain of one SP found, without running it.
 */
final readonly class ChainCheck
{
    /**
     * @param list<\SimpleSAML\Module\ucoreleasetest\Engine\FilterError> $errors Load and precondition errors
     */
    public function __construct(
        public string $spEntityId,
        public array $errors = [],
    ) {
    }
}
