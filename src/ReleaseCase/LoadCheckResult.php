<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\ReleaseCase;

/**
 * The outcome of building the chain of every SP in the metadata, before any case runs.
 */
final readonly class LoadCheckResult
{
    /**
     * @param list<string> $errors One line each, a problem shared by several SPs listed once
     */
    public function __construct(
        public array $errors = [],
    ) {
    }


    public function passed(): bool
    {
        return $this->errors === [];
    }
}
