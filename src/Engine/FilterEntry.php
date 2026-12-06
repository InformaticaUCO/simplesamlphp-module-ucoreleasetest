<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

use function sha1;
use function sprintf;
use function substr;

/**
 * One filter of the chain, identified as an admin finds it in the configuration.
 */
final readonly class FilterEntry
{
    /**
     * @param string $origin 'authproc.idp', the hosted IdP entity ID or the SP entity ID
     * @param string $class The class as configured: 'module:Name' or a class name
     */
    public function __construct(
        public string $origin,
        public int $priority,
        public string $class,
    ) {
    }


    /**
     * Class plus priority.
     */
    public function label(): string
    {
        return sprintf('%s (%d)', $this->class, $this->priority);
    }


    /**
     * What links a filter's card, its trace step and its test: the priority alone is not unique across origins.
     */
    public function id(): string
    {
        return $this->priority . '@' . $this->origin;
    }


    /**
     * The id of the filter's card in the rules view.
     */
    public function anchor(): string
    {
        return 'urt-f' . substr(sha1($this->id()), 0, 10);
    }
}
