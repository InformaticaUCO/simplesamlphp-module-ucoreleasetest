<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

use RuntimeException;

/**
 * Thrown by SimulatedAuthorize where the real filter would redirect to its 403 page.
 */
final class AccessDenied extends RuntimeException
{
    /**
     * @param list<string> $failedAttributes
     */
    public function __construct(public readonly array $failedAttributes)
    {
        parent::__construct('Access denied by authorize:Authorize.');
    }
}
