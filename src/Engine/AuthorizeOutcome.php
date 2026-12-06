<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

enum AuthorizeOutcome
{
    case Allowed;
    case Denied;
    case PreconditionFalse;
    /** The chain stopped before it, or it failed */
    case NotRun;
}
