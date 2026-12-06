<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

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
}
