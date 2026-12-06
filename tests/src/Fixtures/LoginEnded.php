<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Fixtures;

use Error;

/**
 * An Error, not an Exception: the IdP catches every Exception on the way out and sends it back to the handler.
 */
final class LoginEnded extends Error
{
    public function __construct(public readonly RealLogin $outcome)
    {
        parent::__construct('The login ended');
    }
}
