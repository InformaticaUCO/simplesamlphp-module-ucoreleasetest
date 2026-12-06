<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

use function sprintf;

/**
 * One filter of the chain, identified as an admin finds it in the configuration.
 */
final readonly class FilterEntry
{
    /**
     * @param string $origin 'authproc.idp', the hosted IdP entity ID or the SP entity ID
     * @param string $class The class as configured: 'module:Name' or a class name
     * @param string|null $name The human name, null when the filter is unnamed
     */
    public function __construct(
        public string $origin,
        public int $priority,
        public string $class,
        public ?string $name = null,
    ) {
    }


    /**
     * The name, or class plus priority for an unnamed filter.
     */
    public function label(): string
    {
        return $this->name ?? sprintf('%s (%d)', $this->class, $this->priority);
    }


    /**
     * What links a filter's card, its trace step and its test: the priority alone is not unique across origins.
     */
    public function id(): string
    {
        return $this->priority . '@' . $this->origin;
    }
}
