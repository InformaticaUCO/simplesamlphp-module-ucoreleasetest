<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

/**
 * One released attribute compared with what the user entered.
 */
final readonly class SentAttribute
{
    public const string ADDED = 'added';

    public const string CHANGED = 'changed';

    public const string UNCHANGED = 'unchanged';


    /**
     * @param string $status One of the status constants
     * @param list<mixed> $values The released values
     * @param list<mixed> $previous The entered values, for a changed attribute
     * @param \SimpleSAML\Module\ucoreleasetest\Engine\FilterEntry|null $by The last filter that touched it
     * @param string|null $example Why the value is only an example, when its last step cannot be reproduced
     */
    public function __construct(
        public string $name,
        public string $status,
        public array $values,
        public array $previous = [],
        public ?FilterEntry $by = null,
        public ?string $example = null,
    ) {
    }
}
