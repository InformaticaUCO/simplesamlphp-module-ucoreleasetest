<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

/**
 * A failure attributed to the filter that caused it.
 */
final readonly class FilterError
{
    public const string LOAD = 'load';

    public const string PRECONDITION = 'precondition';

    public const string RUN = 'run';

    public const string NAME = 'name';


    /**
     * @param string $stage One of the stage constants
     * @param array<string, mixed>|null $attributes The attributes the filter received, for precondition and run errors
     */
    public function __construct(
        public FilterEntry $filter,
        public string $stage,
        public string $message,
        public ?array $attributes = null,
    ) {
    }
}
